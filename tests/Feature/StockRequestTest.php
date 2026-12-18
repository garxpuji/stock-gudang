<?php

namespace Tests\Feature;

use App\Actions\StockOpnameAction;
use App\Enums\DamageCategory;
use App\Enums\StockRequestStatus as Status;
use App\Jobs\SendTelegramNotification;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\TechnicianTeam;
use App\Models\TelegramNotificationLog;
use App\Models\TelegramSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\TelegramBot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StockRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $admin;

    private User $super;

    private Product $product;

    private TechnicianTeam $team;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->staff = User::factory()->create(['role' => 'staff_gudang']);
        $this->admin = User::factory()->create(['role' => 'admin_gudang']);
        $this->super = User::factory()->create(['role' => 'superadmin']);
        $this->team = TechnicianTeam::factory()->create([
            'name' => 'PSB', 'leader_name' => 'Budi', 'members' => 'Putri, Johan', 'phone' => '081200000000',
        ]);
        $this->product = Product::create([
            'name' => 'Kabel FO', 'sku' => 'FO-TEST', 'stock' => 10,
            'unit_id' => Unit::create(['name' => 'Meter', 'abbreviation' => 'm'])->id,
            'category_id' => Category::create(['name' => 'Kabel', 'code' => 'CBL'])->id,
        ]);
    }

    private function payload(float $qty = 2.25): array
    {
        return [
            'intent' => 'submit',
            'recipient_type' => 'TEKNISI',
            'picked_up_by' => 'Budi',
            'technician_team_id' => $this->team->id,
            'purpose' => 'Pemasangan baru',
            'reference_ticket_no' => 'SPK-123',
            'items' => [['product_id' => $this->product->id, 'qty' => $qty, 'notes' => 'Hitam']],
        ];
    }

    private function submit(float $qty = 2.25): StockRequest
    {
        $this->actingAs($this->staff)->post(route('stock-requests.store'), $this->payload($qty))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        return StockRequest::latest('id')->firstOrFail();
    }

    private function enableBot(): void
    {
        config(['app.url' => 'https://gudang.example.com']);
        $this->actingAs($this->super)->put(route('telegram.update'), [
            'enabled' => '1', 'bot_token' => '123:token_test', 'chat_id' => '-100456',
            'current_password' => 'password',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_picker_includes_only_active_teams_and_maps_duplicate_names_to_the_selected_team(): void
    {
        $other = TechnicianTeam::factory()->create([
            'code' => 'TIM-2', 'name' => 'Tim Timur', 'leader_name' => 'Rina',
            'members' => "  Rina, Budi; Sutrisno \r\n  Dwi  Putra , budi ", 'phone' => '085555',
        ]);
        TechnicianTeam::factory()->create(['leader_name' => 'Koordinator Nonaktif', 'is_active' => false]);
        $this->assertSame(['Rina', 'Budi', 'Sutrisno', 'Dwi Putra'], $other->pickupNames());
        $this->actingAs($this->staff)->get(route('stock-requests.create'))->assertOk()
            ->assertSee('Budi · TIM-2')->assertSee('Dwi Putra')->assertSee('Rina · TIM-2')
            ->assertDontSee('Koordinator Nonaktif')->assertSee('Cari nama, kode, atau tim teknisi');
        $this->get(route('technician-teams.index'))->assertForbidden();
        $this->post(route('stock-requests.store'), [
            'intent' => 'draft', 'technician_team_id' => $other->id,
            'recipient_department_or_team' => 'Tim lain', 'recipient_phone' => '1234',
        ] + $this->payload())->assertSessionHas('success');
        $order = StockRequest::sole();
        $this->assertTrue($order->technicianTeam->is($other));
        $this->assertSame('Tim Timur', $order->recipient_department_or_team);
        $this->assertSame('085555', $order->recipient_phone);
        $this->get(route('stock-requests.edit', $order))->assertOk()
            ->assertSeeInOrder(['data-team-id="'.$other->id.'"', 'selected>', 'Budi · TIM-2'], false);
        $this->actingAs($this->admin)->get(route('technician-teams.index'))->assertOk()
            ->assertDontSee(route('technician-teams.destroy', $other).'"', false);
        $this->delete(route('technician-teams.destroy', $other))->assertSessionHas('error');
    }

    public function test_missing_inactive_and_unregistered_technicians_are_rejected_even_with_manual_fields(): void
    {
        $this->actingAs($this->staff);
        $this->post(route('stock-requests.store'), ['technician_team_id' => null, 'recipient_department_or_team' => 'PSB'] + $this->payload())
            ->assertSessionHasErrors('technician_team_id');
        $this->post(route('stock-requests.store'), ['picked_up_by' => 'Nama lain'] + $this->payload())
            ->assertSessionHasErrors('picked_up_by');
        $this->team->update(['is_active' => false]);
        $this->post(route('stock-requests.store'), $this->payload())->assertSessionHasErrors('picked_up_by');
        $this->get(route('stock-requests.create'))->assertOk()->assertSee('Belum ada tim teknisi aktif')->assertDontSee('Tambah tim teknisi');
        $this->assertDatabaseCount('stock_requests', 0);
        $this->post(route('stock-requests.store'), [
            'recipient_type' => 'KARYAWAN', 'picked_up_by' => 'Nina',
            'recipient_department_or_team' => 'NOC', 'recipient_phone' => '0812',
        ] + $this->payload())->assertSessionHas('success');
        $this->assertDatabaseHas('stock_requests', [
            'technician_team_id' => null, 'recipient_department_or_team' => 'NOC',
            'picked_up_by' => 'Nina', 'recipient_phone' => '0812',
        ]);
    }

    public function test_legacy_unlinked_technician_request_can_be_cancelled_and_resubmitted(): void
    {
        $order = $this->submit();
        $order->update(['technician_team_id' => null]);
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $order))->assertSessionHasErrors('picked_up_by');
        $this->actingAs($this->staff)->post(route('stock-requests.cancel', $order), ['reason' => 'Pilih tim aktif'])
            ->assertSessionHas('success');
        $this->assertSame(Status::CANCELLED, $order->fresh()->status);
        $this->assertSame(Status::PENDING, $this->submit()->status);
    }

    public function test_changing_draft_to_internal_employee_clears_team_and_phone(): void
    {
        $this->actingAs($this->staff)->post(route('stock-requests.store'), ['intent' => 'draft'] + $this->payload())
            ->assertSessionHas('success');
        $order = StockRequest::sole();
        $this->assertSame($this->team->phone, $order->recipient_phone);

        $this->put(route('stock-requests.update', $order), [
            'recipient_type' => 'KARYAWAN', 'picked_up_by' => 'Nina', 'recipient_department_or_team' => 'NOC',
        ] + $this->payload())->assertSessionHas('success');
        $order->refresh();
        $this->assertNull($order->technician_team_id);
        $this->assertNull($order->recipient_phone);
        $this->assertSame('NOC', $order->recipient_department_or_team);
    }

    public function test_staff_must_reselect_outdated_draft_and_invalid_team_cannot_approve_or_dispatch(): void
    {
        $this->actingAs($this->staff)->post(route('stock-requests.store'), [
            'intent' => 'draft', 'picked_up_by' => 'Putri',
        ] + $this->payload())->assertSessionHas('success');
        $order = StockRequest::sole();
        $this->team->update(['members' => 'Johan']);
        $this->post(route('stock-requests.submit', $order))->assertSessionHasErrors('picked_up_by');
        $this->assertSame(Status::DRAFT, $order->fresh()->status);
        $this->put(route('stock-requests.update', $order), $this->payload())->assertSessionHas('success');
        $this->team->update(['is_active' => false]);
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $order))->assertSessionHasErrors('picked_up_by');
        $this->assertSame(10.0, $this->product->fresh()->available_stock);
        $this->team->update(['is_active' => true]);
        $this->post(route('stock-requests.approve', $order))->assertSessionHas('success');
        $this->team->update(['leader_name' => 'Pengganti']);
        $this->actingAs($this->staff)->post(route('stock-requests.dispatch', $order))->assertSessionHasErrors('picked_up_by');
        $this->assertDatabaseCount('stock_out_transactions', 0);
        $this->post(route('stock-requests.cancel', $order), ['reason' => 'Tim berubah'])->assertSessionHas('success');
        $this->assertSame(10.0, $this->product->fresh()->available_stock);
    }

    public function test_draft_can_be_edited_only_by_owner_then_submitted_once(): void
    {
        $draft = ['intent' => 'draft'] + $this->payload();
        $this->actingAs($this->staff)->post(route('stock-requests.store'), $draft)->assertSessionHas('success');
        $order = StockRequest::sole();
        $this->assertSame(Status::DRAFT, $order->status);
        $this->get(route('stock-requests.edit', $order))->assertOk()->assertSee('Budi');
        $this->actingAs($this->super)->put(route('stock-requests.update', $order), $draft)->assertForbidden();
        $this->actingAs($this->staff)->put(route('stock-requests.update', $order), ['picked_up_by' => 'Putri'] + $draft)
            ->assertSessionHas('success');
        $this->assertDatabaseCount('telegram_notification_logs', 0);
        $this->post(route('stock-requests.submit', $order))->assertSessionHas('success');
        $this->post(route('stock-requests.submit', $order))->assertForbidden();
        $this->put(route('stock-requests.update', $order), $draft)->assertForbidden();
        $this->assertSame('Putri', $order->fresh()->picked_up_by);
        $this->assertSame(Status::PENDING, $order->fresh()->status);
        $this->assertDatabaseCount('stock_request_logs', 3);
        $this->assertDatabaseHas('telegram_notification_logs', ['status' => 'skipped']);
        $this->actingAs($this->admin)->get(route('stock-requests.index', ['status' => 'PENDING', 'search' => 'FO-TEST']))
            ->assertOk()->assertSee($order->code);
        $this->get(route('stock-requests.show', $order))->assertOk()->assertSee('Setujui permintaan');
        $this->get(route('dashboard'))->assertOk()->assertSee('menunggu persetujuan');
    }

    public function test_no_direct_dispatch_self_approval_or_role_bypass(): void
    {
        $this->actingAs($this->admin)->post('/stock-out', $this->payload())->assertStatus(405);
        $this->get('/stock-out/create')->assertRedirect('/stock-requests');
        $this->post(route('stock-requests.store'), $this->payload())->assertForbidden();
        $this->actingAs($this->super)->post(route('stock-requests.store'), $this->payload())->assertSessionHas('success');
        $order = StockRequest::sole();
        $this->post(route('stock-requests.approve', $order))->assertForbidden();
        $this->actingAs($this->staff)->post(route('stock-requests.approve', $order))->assertForbidden();
        $this->post(route('stock-requests.dispatch', $order))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $order))->assertSessionHas('success');
        $this->post(route('stock-requests.approve', $order))->assertForbidden();
        $this->post(route('stock-requests.dispatch', $order))->assertForbidden();
        $this->actingAs($this->staff)->post(route('stock-requests.dispatch', $order), $this->payload(8))->assertSessionHasErrors(['items']);
        $this->assertDatabaseCount('stock_out_transactions', 0);
        $this->assertSame(7.75, $this->product->fresh()->available_stock);
        $this->post(route('stock-requests.dispatch', $order))->assertSessionHas('success');
        $this->post(route('stock-requests.dispatch', $order))->assertSessionHas('error');
        $this->post(route('stock-requests.cancel', $order), ['reason' => 'Batal'])->assertForbidden();
        $this->assertDatabaseCount('stock_out_transactions', 1);
        $this->assertDatabaseCount('stock_mutations', 1);
        $this->assertEquals(7.75, $this->product->fresh()->stock);
        $this->assertEquals(0, $this->product->fresh()->reserved_stock);
        $this->assertDatabaseHas('stock_out_items', ['qty' => 2.25, 'notes' => 'Hitam']);
        $this->get(route('stock-requests.show', $order))->assertOk()->assertSee('Cetak surat jalan');
        $this->get(route('stock-out.show', $order->stockOut))->assertOk()->assertSee($order->code);
        $this->get(route('stock-out.index', ['search' => $order->code]))->assertOk()->assertSee($order->stockOut->transaction_code);
        $this->get(route('stock-out.print', $order->stockOut))->assertOk()->assertSee('2.25');
        $this->get(route('export.stock-out', ['type' => 'pdf', 'search' => $order->code]))->assertOk();
    }

    public function test_reservations_do_not_overlap_and_are_released_by_cancellation(): void
    {
        $one = $this->submit(8);
        $two = $this->submit(5);
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $one))->assertSessionHas('success');
        $this->post(route('stock-requests.approve', $two))->assertSessionHas('error');
        $this->assertSame(Status::PENDING, $two->fresh()->status);
        $this->assertEquals(10, $this->product->fresh()->stock);
        $this->assertEquals(8, $this->product->fresh()->reserved_stock);
        $this->actingAs($this->staff)->post(route('damaged-goods.store'), [
            'product_id' => $this->product->id,
            'qty' => 3,
            'deduct_from_active_stock' => 1,
            'reported_by' => 'Petugas',
            'reporter_type' => 'KARYAWAN',
            'damage_category' => DamageCategory::PHYSICAL_DEFECT->value,
            'damage_description' => 'Selubung terkelupas',
        ])->assertSessionHas('error', fn ($message) => str_contains($message, 'dicadangkan'));
        $this->assertDatabaseCount('damaged_goods', 0);
        try {
            (new StockOpnameAction)->execute(['product_id' => $this->product->id, 'actual_stock' => 7], $this->admin->id);
            $this->fail('Opname must respect reservations.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('dicadangkan', $e->getMessage());
        }
        $this->actingAs($this->staff)->post(route('stock-requests.cancel', $one), ['reason' => 'Batal diambil'])
            ->assertSessionHas('success');
        $this->assertSame(10.0, $this->product->fresh()->available_stock);
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $two))->assertSessionHas('success');
        $this->assertSame(5.0, $this->product->fresh()->available_stock);
        $this->assertDatabaseCount('stock_mutations', 0);
    }

    public function test_rejection_requires_reason_and_duplicate_skus_are_invalid(): void
    {
        $data = $this->payload();
        $data['items'][] = $data['items'][0];
        $this->actingAs($this->staff)->post(route('stock-requests.store'), $data)->assertSessionHasErrors('items.0.product_id');
        $order = $this->submit();
        $this->actingAs($this->admin)->post(route('stock-requests.reject', $order))->assertSessionHasErrors('reason');
        $this->post(route('stock-requests.reject', $order), ['reason' => 'SPK belum valid'])->assertSessionHas('success');
        $this->assertSame(Status::REJECTED, $order->fresh()->status);
        $this->assertDatabaseHas('stock_request_logs', ['note' => 'SPK belum valid', 'user_id' => $this->admin->id]);
        $this->actingAs($this->staff)->post(route('stock-requests.dispatch', $order))->assertSessionHas('error');
        $this->assertSame(10.0, $this->product->fresh()->available_stock);
    }

    public function test_telegram_settings_are_private_and_only_superadmin_can_manage_them(): void
    {
        $this->actingAs($this->staff)->get(route('telegram.edit'))->assertForbidden();
        $this->actingAs($this->admin)->put(route('telegram.update'))->assertForbidden();
        $this->post(route('telegram.test'))->assertForbidden();
        $this->actingAs($this->super)->get(route('telegram.edit'))->assertOk();
        $this->put(route('telegram.update'), ['chat_id' => '123', 'bot_token' => '123:token_test'])
            ->assertSessionHasErrors('chat_id');
        $this->assertNull(session()->getOldInput('bot_token'));
        $this->enableBot();
        $this->assertNotSame('123:token_test', DB::table('telegram_settings')->value('bot_token'));
        $this->get(route('telegram.edit'))->assertOk()->assertDontSee('token_test');
        $this->put(route('telegram.update'), ['chat_id' => '-100456', 'enabled' => '1', 'current_password' => 'password'])->assertSessionHas('success');
        $this->assertSame('123:token_test', TelegramSetting::current()->bot_token);
    }

    public function test_telegram_group_receives_all_events_with_an_app_link_and_no_phone_number(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->enableBot();
        $this->post(route('telegram.test'))->assertSessionHas('success');
        $order = $this->submit();
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $order))->assertSessionHas('success');
        $this->actingAs($this->staff)->post(route('stock-requests.dispatch', $order))->assertSessionHas('success');
        $rejected = $this->submit();
        $this->actingAs($this->admin)->post(route('stock-requests.reject', $rejected), ['reason' => 'Tiket salah']);
        $cancelled = $this->submit();
        $this->post(route('stock-requests.cancel', $cancelled), ['reason' => 'Jadwal berubah']);
        Http::assertSentCount(8);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.telegram.org/bot123:token_test/sendMessage'
            && $r['chat_id'] === '-100456' && str_contains($r['text'], $order->code)
            && str_contains($r['text'], 'Kabel FO × 2.25 m')
            && $r['reply_markup']['inline_keyboard'][0][0]['url'] === 'https://gudang.example.com/stock-requests/'.$order->id);
        Http::assertNotSent(fn (Request $r) => str_contains($r['text'], '081200000000'));
        foreach (['Tiket salah', 'Jadwal berubah', 'Disetujui', $order->stockOut->transaction_code] as $value) {
            Http::assertSent(fn (Request $r) => str_contains($r['text'], $value));
        }
        $this->assertSame(8, TelegramNotificationLog::where('status', 'sent')->count());
        $this->actingAs($this->super)->get(route('telegram.edit'))->assertSee('Terkirim');
    }

    public function test_failed_telegram_delivery_does_not_undo_approval_and_can_be_retried_once(): void
    {
        $order = $this->submit();
        $this->enableBot();
        Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => false], 403)->push(['ok' => true])]);
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $order))->assertSessionHas('success');
        $this->assertSame(Status::APPROVED, $order->fresh()->status);
        $failed = TelegramNotificationLog::where('status', 'failed')->sole();
        $this->assertStringNotContainsString('token_test', $failed->error);
        $this->actingAs($this->super)->post(route('telegram.retry', $failed))->assertSessionHas('success');
        $this->assertSame('sent', $failed->fresh()->status);
        (new SendTelegramNotification($failed->id))->handle(new TelegramBot);
        Http::assertSentCount(2);
    }

    public function test_database_worker_retries_transient_failure_without_replaying_warehouse_changes(): void
    {
        config(['queue.default' => 'database']);
        Http::fake(['api.telegram.org/*' => Http::sequence()->pushStatus(503)->push(['ok' => true])]);
        $this->enableBot();
        $this->submit();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertStringNotContainsString('token_test', DB::table('jobs')->value('payload'));
        $worker = app('queue.worker');
        $options = new WorkerOptions(sleep: 0);
        $worker->runNextJob('database', 'default', $options);
        $this->assertDatabaseHas('telegram_notification_logs', ['status' => 'retrying', 'attempts' => 1]);
        $this->travel(16)->seconds();
        $worker->runNextJob('database', 'default', $options);
        $this->assertDatabaseHas('telegram_notification_logs', ['status' => 'sent', 'attempts' => 2]);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('stock_requests', 1);
        $this->assertDatabaseCount('stock_mutations', 0);
    }

    public function test_queued_messages_cannot_be_redirected_to_a_different_group(): void
    {
        Queue::fake();
        Http::fake();
        $this->enableBot();
        $this->submit();
        $this->actingAs($this->super)->put(route('telegram.update'), ['chat_id' => '-100999', 'enabled' => '1', 'current_password' => 'password']);
        $log = TelegramNotificationLog::sole();
        (new SendTelegramNotification($log->id))->handle(new TelegramBot);
        $this->assertSame('skipped', $log->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_rollback_does_not_queue_a_notification(): void
    {
        Queue::fake();
        $this->enableBot();
        DB::beginTransaction();
        TelegramNotificationLog::enqueue();
        DB::rollBack();
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('telegram_notification_logs', 0);
        $this->submit();
        Queue::assertPushed(SendTelegramNotification::class, 1);
    }
}
