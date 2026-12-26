<?php

namespace Tests\Feature;

use App\Enums\ToolCondition;
use App\Jobs\SyncProductsToGoogleSheet;
use App\Models\Category;
use App\Models\GoogleSheetSetting;
use App\Models\Product;
use App\Models\TechnicianTeam;
use App\Models\Tool;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GoogleSheetSyncTest extends TestCase
{
    private const SHEET = '1AbcDEFghiJKLmnoPQRstuVWXyz0123456789_-abcd';

    private const API = 'sheets.googleapis.com/v4/spreadsheets/'.self::SHEET;

    private string $directory;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--database' => 'mariadb']);
        Http::preventStrayRequests();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('gsheets', true);
        mkdir($this->directory);
        $this->installKey();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->directory);
        parent::tearDown();
    }

    private function installKey(): void
    {
        $config = $this->directory.DIRECTORY_SEPARATOR.'openssl.cnf';
        file_put_contents($config, "[req]\ndistinguished_name = dn\n[dn]\n");
        $options = ['private_key_bits' => 2048, 'config' => $config];
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $privateKey, null, $options);
        $this->publicKey = openssl_pkey_get_details($key)['key'];
        $path = $this->directory.DIRECTORY_SEPARATOR.'key.json';
        file_put_contents($path, json_encode(['client_email' => 'gudang@example.iam.gserviceaccount.com', 'private_key' => $privateKey]));
        config(['services.google_sheets.credentials' => $path]);
    }

    private function product(string $name = 'Kabel FO'): Product
    {
        return Product::create([
            'name' => $name, 'sku' => 'FO-TEST', 'stock' => 10.5, 'min_stock' => 2, 'cost_price' => 987654,
            'unit_id' => Unit::create(['name' => 'Meter', 'abbreviation' => 'm'])->id,
            'category_id' => Category::create(['name' => 'Kabel', 'code' => 'CBL'])->id,
        ]);
    }

    private function enableSync(): void
    {
        $setting = new GoogleSheetSetting(['spreadsheet_id' => self::SHEET, 'enabled' => true]);
        $setting->id = 1;
        $setting->save();
    }

    /**
     * @param  list<array<string, mixed>>  $tabs
     */
    private function fakeGoogle(array $tabs = []): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-uji']),
            self::API.':batchUpdate' => Http::response([]),
            self::API.'?*' => Http::response(['sheets' => array_map(fn (array $tab) => ['properties' => $tab], $tabs)]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function writtenRequests(int $sheetId = 731001): array
    {
        $update = Http::recorded(fn (Request $request) => str_ends_with($request->url(), ':batchUpdate'))->sole()[0];

        return collect($update['requests'])->filter(function (array $request) use ($sheetId): bool {
            $target = current($request);

            return $sheetId === ($target['properties']['sheetId'] ?? $target['range']['sheetId']);
        })->mapWithKeys(fn (array $request) => $request)->all();
    }

    public function test_saving_a_link_sends_products_as_typed_values_to_a_new_tab(): void
    {
        $this->product('=IMPORTDATA("https://example.com")');
        $this->fakeGoogle([['sheetId' => 0, 'title' => 'Sheet1']]);

        $this->actingAs(User::factory()->create(['role' => 'superadmin']))->put(route('google-sheets.update'), [
            'spreadsheet' => 'https://docs.google.com/spreadsheets/d/'.self::SHEET.'/edit?gid=0#gid=0',
            'enabled' => '1', 'current_password' => 'password',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $written = $this->writtenRequests();
        $this->assertSame('Stok Barang', $written['addSheet']['properties']['title']);
        [$header, $row] = $written['updateCells']['rows'];
        $this->assertSame('SKU', $header['values'][0]['userEnteredValue']['stringValue']);
        $this->assertSame('=IMPORTDATA("https://example.com")', $row['values'][1]['userEnteredValue']['stringValue']);
        $this->assertSame(10.5, $row['values'][5]['userEnteredValue']['numberValue']);
        $this->assertStringNotContainsString('987654', json_encode($written));

        $setting = GoogleSheetSetting::current();
        $this->assertSame([self::SHEET, 'synced', 1], [$setting->spreadsheet_id, $setting->status, $setting->synced_rows]);
        $this->get(route('google-sheets.edit'))->assertOk()->assertSee('Berhasil')
            ->assertSee('gudang@example.iam.gserviceaccount.com');
    }

    public function test_technician_tools_are_sent_to_their_own_tab_with_the_holding_team(): void
    {
        $team = TechnicianTeam::factory()->create(['name' => 'Tim PSB A']);
        Tool::create([
            'asset_code' => 'ALT-001', 'name' => 'Splicer 88S', 'category' => 'SPLICER', 'brand' => 'Fujikura', 'model' => '88S',
            'serial_number' => '=1+1', 'status' => 'ASSIGNED', 'condition' => ToolCondition::GOOD, 'current_team_id' => $team->id,
            'purchase_price' => 87654321, 'calibration_due_at' => '2027-03-15',
        ]);
        $this->enableSync();
        $this->fakeGoogle([['sheetId' => 731001, 'title' => 'Stok Barang']]);

        SyncProductsToGoogleSheet::dispatchSync();

        $written = $this->writtenRequests(731002);
        $this->assertSame('Peralatan Teknisi', $written['addSheet']['properties']['title']);
        $row = array_column(array_column($written['updateCells']['rows'][1]['values'], 'userEnteredValue'), 'stringValue');
        $this->assertSame(
            ['ALT-001', 'Splicer 88S', 'Fusion Splicer', 'Fujikura 88S', '=1+1', 'Dipegang Tim', 'Baik / Layak Pakai', 'Tim PSB A', '15/03/2027', ''],
            array_slice($row, 0, 10),
        );
        $this->assertStringNotContainsString('87654321', json_encode($written));
    }

    public function test_handing_over_a_tool_queues_a_sync(): void
    {
        $tool = Tool::create([
            'asset_code' => 'ALT-001', 'name' => 'OPM', 'category' => 'MEASUREMENT',
            'status' => 'IN_WAREHOUSE', 'condition' => ToolCondition::GOOD,
        ]);
        $team = TechnicianTeam::factory()->create();
        $this->enableSync();
        Queue::fake([SyncProductsToGoogleSheet::class]);

        $this->actingAs(User::factory()->create(['role' => 'staff_gudang']))->post(route('tools.assign', $tool), [
            'technician_team_id' => $team->id, 'condition_at_handover' => ToolCondition::GOOD->value,
        ])->assertSessionHasNoErrors();

        $this->assertSame($team->id, $tool->fresh()->current_team_id);
        Queue::assertPushed(SyncProductsToGoogleSheet::class, 1);
    }

    public function test_google_receives_a_signed_request_limited_to_spreadsheets(): void
    {
        $this->enableSync();
        $this->fakeGoogle();

        SyncProductsToGoogleSheet::dispatchSync();

        $token = Http::recorded(fn (Request $request) => str_contains($request->url(), 'oauth2'))->sole()[0];
        [$header, $claims, $signature] = explode('.', $token['assertion']);
        $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
        $this->assertSame(1, openssl_verify("{$header}.{$claims}", $decode($signature), $this->publicKey, OPENSSL_ALGO_SHA256));
        $this->assertSame('https://www.googleapis.com/auth/spreadsheets', json_decode($decode($claims), true)['scope']);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), ':batchUpdate')
            && $request->hasHeader('Authorization', 'Bearer token-uji'));
    }

    public function test_renamed_tab_is_reused_and_leftover_rows_are_cleared(): void
    {
        $this->product();
        $this->enableSync();
        $this->fakeGoogle([
            ['sheetId' => 5, 'title' => 'Catatan', 'gridProperties' => ['rowCount' => 10, 'columnCount' => 3]],
            ['sheetId' => 731001, 'title' => 'Stok Pusat', 'gridProperties' => ['rowCount' => 900, 'columnCount' => 20]],
        ]);

        SyncProductsToGoogleSheet::dispatchSync();

        $written = $this->writtenRequests();
        $this->assertArrayNotHasKey('addSheet', $written);
        $this->assertSame(
            ['sheetId' => 731001, 'gridProperties' => ['rowCount' => 900, 'columnCount' => 20]],
            $written['updateSheetProperties']['properties'],
        );
        // No endRowIndex: Google clears every cell below the last product within these columns.
        $this->assertSame(
            ['sheetId' => 731001, 'startRowIndex' => 0, 'startColumnIndex' => 0, 'endColumnIndex' => 12],
            $written['updateCells']['range'],
        );
    }

    public function test_changes_made_together_queue_one_delayed_sync_after_commit(): void
    {
        $product = $this->product();
        $this->enableSync();
        Queue::fake([SyncProductsToGoogleSheet::class]);

        DB::beginTransaction();
        $product->update(['stock' => 3]);
        Queue::assertNothingPushed();
        DB::rollBack();
        Queue::assertNothingPushed();

        DB::transaction(function () use ($product) {
            $product->update(['stock' => 4]);
            $product->category->update(['name' => 'Kabel Optik']);
        });
        $product->update(['stock' => 5]);

        Queue::assertPushed(SyncProductsToGoogleSheet::class, 1);
        Queue::assertPushed(fn (SyncProductsToGoogleSheet $job) => $job->delay === 60);
    }

    public function test_stock_changes_do_not_queue_anything_while_sync_is_off(): void
    {
        Queue::fake([SyncProductsToGoogleSheet::class]);

        $this->product()->update(['stock' => 3]);

        Queue::assertNothingPushed();
    }

    public function test_missing_access_is_reported_without_failing_the_stock_change(): void
    {
        $product = $this->product();
        $this->enableSync();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-uji']),
            self::API.'?*' => Http::response(['error' => ['status' => 'PERMISSION_DENIED']], 403),
        ]);

        $product->update(['stock' => 3]);

        $this->assertSame(3.0, (float) $product->fresh()->stock);
        $setting = GoogleSheetSetting::current();
        $this->assertSame('failed', $setting->status);
        $this->assertSame('Service account belum punya akses Editor ke spreadsheet ini.', $setting->error);
    }

    public function test_worker_retries_when_google_is_temporarily_unavailable(): void
    {
        config(['queue.default' => 'database']);
        $this->enableSync();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-uji']),
            self::API.':batchUpdate' => Http::sequence()->pushStatus(503)->push([]),
            self::API.'?*' => Http::response(['sheets' => []]),
        ]);
        GoogleSheetSetting::requestSync(immediately: true);
        $worker = app('queue.worker');
        $options = new WorkerOptions(sleep: 0);

        $worker->runNextJob('database', 'default', $options);
        $this->assertSame('retrying', GoogleSheetSetting::current()->status);

        $this->travel(31)->seconds();
        $worker->runNextJob('database', 'default', $options);
        $this->assertSame('synced', GoogleSheetSetting::current()->status);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_missing_key_is_reported_before_contacting_google(): void
    {
        config(['services.google_sheets.credentials' => null]);
        $this->enableSync();

        GoogleSheetSetting::requestSync();

        $this->assertStringContainsString('belum terpasang', GoogleSheetSetting::current()->error);
        Http::assertNothingSent();
    }

    public function test_unrecognized_link_and_wrong_password_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']))->put(route('google-sheets.update'), [
            'spreadsheet' => 'https://evil.example/spreadsheets/d/'.self::SHEET, 'enabled' => '1', 'current_password' => 'salah',
        ])->assertSessionHasErrors([
            'spreadsheet' => 'Link Google Sheets tidak dikenali. Salin link lengkap dari browser.',
            'current_password' => 'Kata sandi Superadmin yang Anda masukkan tidak sesuai.',
        ]);

        $this->assertDatabaseCount('google_sheet_settings', 0);
    }

    #[TestWith(['admin_gudang'])]
    #[TestWith(['staff_gudang'])]
    public function test_only_superadmin_can_manage_the_integration(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('google-sheets.edit'))->assertForbidden();
        $this->put(route('google-sheets.update'))->assertForbidden();
        $this->post(route('google-sheets.sync'))->assertForbidden();
    }
}
