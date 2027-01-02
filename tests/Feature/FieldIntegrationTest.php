<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FieldIntegrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $holder;

    private Product $product;

    private User $staff;

    private array $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        Http::preventStrayRequests();
        $this->holder = DB::table('field_technicians')->insertGetId(['code' => 'TEK-01', 'name' => 'Budi']);
        $this->staff = User::factory()->create(['role' => 'staff_gudang']);
        $this->product = Product::create(['sku' => 'FO-01', 'name' => 'Dropcore', 'stock' => 400,
            'category_id' => Category::create(['name' => 'Kabel', 'code' => 'KBL'])->id,
            'unit_id' => Unit::create(['name' => 'Meter', 'abbreviation' => 'm'])->id]);
        $group = DB::table('field_groups')->insertGetId(['code' => 'KBL', 'unit_id' => $this->product->unit_id, 'limit_qty' => 300]);
        DB::table('field_group_products')->insert(['group_id' => $group, 'product_id' => $this->product->id]);
        foreach (['PSB', 'MTC'] as $source) {
            $this->tokens[$source] = bin2hex(random_bytes(24));
            config(["services.field.$source" => ['instance' => 'test', 'token' => $this->tokens[$source]]]);
            DB::table('field_accounts')->insert(['source' => $source, 'instance' => 'test', 'external_id' => 'Account-1',
                'technician_id' => $this->holder, 'valid_from' => now()->subDay()]);
        }
    }

    private function api(string $source, string $path): string
    {
        return 'https://localhost/api/v1/field/'.$source.'/'.$path;
    }

    private function headers(string $source): array
    {
        return ['Authorization' => 'Bearer '.$this->tokens[$source], 'X-Field-Account' => 'Account-1'];
    }

    private function items(int $qty): array
    {
        return [['product_id' => $this->product->id, 'unit_id' => $this->product->unit_id, 'qty' => $qty]];
    }

    public function test_api_rejects_invalid_source_identity_unsecured_transport_and_impersonation(): void
    {
        $url = $this->api('PSB', 'inventory');
        $this->getJson($url)->assertUnauthorized();
        $this->getJson($url, $this->headers('MTC'))->assertUnauthorized();
        $this->getJson('http://localhost/api/v1/field/PSB/inventory', $this->headers('PSB'))->assertForbidden();
        $this->getJson($url, ['X-Field-Account' => 'account-1'] + $this->headers('PSB'))->assertForbidden();
        $this->postJson($this->api('PSB', 'requests'), ['technician_id' => 8], $this->headers('PSB'))->assertUnprocessable()->assertJsonValidationErrors('technician_id');
        DB::table('field_accounts')->where('source', 'PSB')->update(['valid_until' => now()]);
        $this->getJson($url, $this->headers('PSB'))->assertForbidden();
        $this->assertDatabaseCount('stock_requests', 0);
    }

    public function test_job_reconciliation_distinguishes_missing_and_without_material_and_keeps_references_private(): void
    {
        $job = ['action_id' => 'job-1', 'reference' => 'MT-501', 'occurred_at' => now()->toDateTimeString()];
        $mtc = $this->headers('MTC');
        $this->postJson($this->api('MTC', 'jobs'), $job, $mtc)->assertOk()->assertJsonPath('matched', false);
        $this->postJson($this->api('MTC', 'reports'), $job + ['kind' => 'MTC', 'without_material' => true, 'evidence' => 'file:mtc'], $mtc)
            ->assertOk()->assertJsonPath('status', 'NONE');
        $this->postJson($this->api('MTC', 'jobs'), $job, $mtc)->assertOk()->assertJsonPath('matched', true);
        $this->assertDatabaseCount('field_jobs', 1);
        $this->postJson($this->api('PSB', 'jobs'), ['reference' => 'PSB-01'] + $job, $this->headers('PSB'))
            ->assertOk()->assertJsonPath('matched', false);
        $this->artisan('field:reconcile')->assertSuccessful();
        $this->assertDatabaseHas('field_jobs', ['reference' => 'PSB-01', 'report_id' => null]);
        $this->assertDatabaseCount('field_entries', 0);
        $this->getJson($this->api('PSB', 'inventory'), $this->headers('PSB'))->assertOk()->assertDontSee('MT-501');
        $this->getJson($this->api('MTC', 'inventory'), $mtc)->assertOk()->assertJsonPath('reports.0.reference', 'MT-501');
    }

    public function test_integration_operator_can_reconcile_but_cannot_read_evidence_or_export_inventory(): void
    {
        $job = ['action_id' => 'job-pending', 'reference' => 'private-ticket', 'occurred_at' => now()->toDateTimeString()];
        $this->postJson($this->api('MTC', 'jobs'), $job, $this->headers('MTC'))->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'admin_integrasi']));
        $this->get(route('field-master.index', ['tab' => 'connections']))->assertOk()->assertSee('job-pending')
            ->assertDontSee('private-ticket')->assertDontSee($this->tokens['MTC']);
        $this->post(route('field-master.reconcile'))->assertSessionHas('success');
        $this->get(route('field.export'))->assertForbidden();
        $this->get(route('field.reports'))->assertForbidden();
        $this->actingAs($this->staff)->post(route('field-master.reconcile'))->assertForbidden();
    }

    public function test_end_to_end_field_request_to_count_and_scoped_export(): void
    {
        $payload = ['event_id' => 'req-1', 'purpose' => 'PSB', 'items' => $this->items(300)];
        $psb = $this->headers('PSB');
        $this->postJson($this->api('PSB', 'requests'), $payload, $psb)->assertOk()->assertJsonPath('status', 'PENDING');
        $this->postJson($this->api('PSB', 'requests'), $payload, $psb)->assertOk();
        $order = StockRequest::sole();
        $this->getJson($this->api('MTC', 'inventory'), $this->headers('MTC'))->assertOk()->assertJsonPath('quota.0.available_qty', 0);
        $this->actingAs(User::factory()->create(['role' => 'admin_gudang']))->post(route('stock-requests.approve', $order))->assertSessionHas('success');
        $this->actingAs($this->staff)->post(route('stock-requests.dispatch', $order), ['technician_code' => 'TEK-01'])->assertSessionHas('success');
        $out = $order->stockOut;
        foreach ([['PSB', 'PSB-101', 80], ['MTC', 'MT-501', 40], ['OTHER', 'LAIN-001', 100]] as [$kind, $reference, $qty]) {
            $source = $kind === 'MTC' ? 'MTC' : 'PSB';
            $data = ['kind' => $kind, 'action_id' => $reference, 'reference' => $reference, 'physical_confirmed' => true,
                'category' => 'Jaringan', 'location' => 'ODP-07', 'description' => 'Perluasan', 'occurred_at' => now()->toDateTimeString(),
                'items' => $this->items($qty), 'evidence' => 'file:'.$reference];
            $this->postJson($this->api($source, 'reports'), $data, $this->headers($source))->assertOk();
            $this->postJson($this->api($source, 'reports'), $data, $this->headers($source))->assertOk();
        }
        $auditor = User::factory()->create(['role' => 'auditor']);
        $id = DB::table('field_reports')->where('kind', 'OTHER')->value('id');
        $this->actingAs($auditor)->get(route('field.reports'))->assertOk()->assertSee('LAIN-001');
        $this->post(route('field.review', $id), ['decision' => 'approve', 'reason' => 'Bukti sesuai'])->assertSessionHas('success');
        $notice = ['event_id' => 'ret-1', 'stock_out_item_id' => $out->items->sole()->id, 'qty' => 20, 'condition' => 'GOOD'];
        $this->postJson($this->api('PSB', 'returns'), $notice, $psb)->assertOk();
        $this->postJson($this->api('PSB', 'returns'), $notice, $psb)->assertOk();
        $this->assertDatabaseCount('field_return_notices', 1);
        $cancel = ['event_id' => 'ret-1', 'reason' => 'Perbaiki pengajuan'];
        $this->postJson($this->api('MTC', 'returns/cancel'), $cancel, $this->headers('MTC'))->assertNotFound();
        $this->postJson($this->api('PSB', 'reports'), ['kind' => 'PSB', 'action_id' => 'over', 'reference' => 'extra', 'items' => $this->items(61)] + $data, $psb)->assertUnprocessable();
        $this->postJson($this->api('PSB', 'returns/cancel'), $cancel, $psb)->assertOk();
        $this->postJson($this->api('PSB', 'returns/cancel'), $cancel, $psb)->assertOk();
        $this->postJson($this->api('PSB', 'returns'), ['event_id' => 'ret-2'] + $notice, $psb)->assertOk();
        $this->assertEquals(80, DB::table('field_entries')->sum('qty'));
        $this->actingAs($this->staff)->get(route('field.recoveries'))->assertOk()->assertSee($out->transaction_code);
        $this->post(route('returns.store'), ['original_stock_out_id' => $out->id, 'technician_code' => 'TEK-01', 'returned_by' => 'Budi',
            'recipient_type' => 'TEKNISI', 'return_category' => 'Sisa Material Proyek', 'transaction_date' => now()->toDateTimeString(),
            'items' => [['product_id' => $this->product->id, 'qty' => 20, 'qc_status' => 'GOOD']]])->assertSessionHas('success');
        $this->assertNotNull(DB::table('field_return_notices')->where('event_id', 'ret-2')->value('entry_id'));
        $this->postJson($this->api('PSB', 'returns/cancel'), ['event_id' => 'ret-2'] + $cancel, $psb)->assertConflict();
        $this->assertEquals(120, $this->product->fresh()->stock);
        $this->assertEquals(60, DB::table('field_entries')->sum('qty'));
        $this->get(route('field.export'))->assertForbidden();
        $this->actingAs($auditor)->get(route('field.index'))->assertOk()->assertSee('Belum diperiksa')->assertSee('60,00 m');
        $this->get(route('field.journal', ['q' => $out->transaction_code]))->assertOk()->assertSee('PSB-101')->assertSee('MT-501')->assertSee('LAIN-001')
            ->assertSee('220.00')->assertSee('60.00 m')->assertSee($this->staff->name);
        $csv = $this->get(route('field.export', ['kind' => 'MTC']))->assertOk()->streamedContent();
        $this->assertStringContainsString('MT-501', $csv);
        $this->assertStringNotContainsString('PSB-101', $csv);
        $this->assertDatabaseHas('field_logs', ['action' => 'journal.export', 'actor_id' => $auditor->id]);
        $this->post(route('field-audits.store'), ['technician_id' => $this->holder, 'product_id' => $this->product->id, 'physical_qty' => 55, 'evidence' => 'file:count'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('field_audits', ['book_qty' => 60, 'physical_qty' => 55, 'finding' => 'SHORT']);
    }
}
