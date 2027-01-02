<?php

namespace Tests\Feature;

use App\Enums\SerialStatus;
use App\Enums\StockRequestStatus as Status;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockRequest;
use App\Models\TechnicianTeam;
use App\Models\Unit;
use App\Models\User;
use App\Services\FieldLedger;
use App\Services\PersonalRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PersonalRequestsTest extends TestCase
{
    use RefreshDatabase;

    private PersonalRequests $requests;

    private int $holder;

    private int $psb;

    private int $mtc;

    private int $group;

    private Product $product;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requests = app(PersonalRequests::class);
        $this->admin = User::factory()->create(['role' => 'admin_gudang']);
        $this->staff = User::factory()->create(['role' => 'staff_gudang']);
        $this->holder = DB::table('field_technicians')->insertGetId(['name' => 'Budi', 'code' => 'TEC-01']);
        $this->psb = $this->account('PSB');
        $this->mtc = $this->account('MTC');
        $this->product = Product::create([
            'name' => 'Kabel FO', 'sku' => 'FO-TEST', 'stock' => 20,
            'unit_id' => Unit::create(['name' => 'Meter', 'abbreviation' => 'm'])->id,
            'category_id' => Category::create(['name' => 'Kabel', 'code' => 'CBL'])->id,
        ]);
        $this->group = DB::table('field_groups')->insertGetId([
            'code' => 'FO', 'unit_id' => $this->product->unit_id, 'limit_qty' => 5,
        ]);
        DB::table('field_group_products')->insert(['group_id' => $this->group, 'product_id' => $this->product->id]);
    }

    private function account(string $source): int
    {
        return DB::table('field_accounts')->insertGetId([
            'technician_id' => $this->holder, 'source' => $source, 'instance' => 'gudang',
            'external_id' => 'ACC-01', 'valid_from' => now()->subDay(),
        ]);
    }

    private function payload(float $qty = 2): array
    {
        return [
            'purpose' => 'Pemasangan baru',
            'items' => [['product_id' => $this->product->id, 'unit_id' => $this->product->unit_id, 'qty' => $qty]],
        ];
    }

    private function submit(): StockRequest
    {
        return $this->requests->submit($this->psb, 'req-1', $this->payload());
    }

    public function test_retries_create_one_request_and_one_external_actor_log_and_reject_changed_content(): void
    {
        $request = $this->submit();
        $this->assertTrue($request->is($this->submit()));
        $this->assertStringStartsWith('REQ-', $request->code);
        $this->assertNull($request->created_by);
        $this->assertDatabaseCount('stock_requests', 1);
        $this->assertDatabaseCount('stock_request_logs', 1);
        $this->assertDatabaseHas('stock_request_logs', ['field_account_id' => $this->psb, 'user_id' => null, 'status' => 'PENDING']);
        $this->assertDatabaseHas('stock_request_items', ['unit_id' => $this->product->unit_id, 'qty' => 2]);
        try {
            $this->requests->submit($this->psb, 'req-1', $this->payload(1));
            $this->fail('An event cannot be reused with a new quantity.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_group_quota_counts_both_sources_and_multiple_products_and_is_released_on_cancel(): void
    {
        $second = $this->product->replicate();
        $second->sku = 'FO-2';
        $second->save();
        DB::table('field_group_products')->insert(['product_id' => $second->id, 'group_id' => $this->group]);
        $request = $this->submit();
        $this->actingAs($this->admin)->get(route('stock-requests.index'))->assertOk()->assertSee($request->code);
        $this->get(route('stock-requests.show', $request))->assertOk()->assertSee('Jatah pribadi');
        $this->post(route('stock-requests.approve', $request))->assertSessionHas('success');
        $this->assertEquals(2, $this->product->fresh()->reserved_stock);
        $this->assertDatabaseCount('field_entries', 0);
        $payload = $this->payload(1.25);
        $payload['items'][] = ['product_id' => $second->id, 'unit_id' => $second->unit_id, 'qty' => 1.76];
        try {
            $this->requests->submit($this->mtc, 'req-1', $payload);
            $this->fail('The other SKU counts against the same limit.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }
        $payload['items'][1]['qty'] = 1.75;
        $other = $this->requests->submit($this->mtc, 'req-1', $payload);
        $this->assertEquals(0, $this->requests->quota($this->holder)[0]['available_qty']);
        $this->post(route('stock-requests.cancel', $request), ['reason' => 'Jadwal berubah'])->assertSessionHas('success');
        $this->assertSame(Status::CANCELLED, $this->submit()->status);
        $this->assertEquals(0, $this->product->fresh()->reserved_stock);
        $this->assertEquals(2, $this->requests->quota($this->holder)[0]['available_qty']);
        $this->post(route('stock-requests.reject', $other), ['reason' => 'Salah jumlah'])->assertSessionHas('success');
        $this->assertEquals(5, $this->requests->quota($this->holder)[0]['available_qty']);
        $this->assertDatabaseCount('stock_out_transactions', 0);
    }

    public function test_self_approval_and_proxy_handover_are_forbidden_and_issue_replaces_quota_hold(): void
    {
        $super = User::factory()->create(['role' => 'superadmin']);
        DB::table('field_technicians')->where('id', $this->holder)->update(['user_id' => $super->id]);
        $request = $this->requests->submit($this->psb, 'full', $this->payload(5));
        $this->actingAs($super)->post(route('stock-requests.approve', $request))->assertForbidden();
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $request))->assertSessionHas('success');
        $this->actingAs($this->staff)->get(route('stock-requests.show', $request))->assertOk()->assertSee('technician_code')->assertDontSee('TEC-01');
        $dispatch = route('stock-requests.dispatch', $request);
        $this->post($dispatch)->assertSessionHasErrors('technician_code');
        $this->post($dispatch, ['technician_code' => 'TEC-02'])->assertSessionHasErrors('technician_code');
        $this->post($dispatch, ['technician_code' => 'TEC-01', 'technician_id' => 2])->assertSessionHasErrors('technician_id');
        $this->assertDatabaseCount('stock_out_transactions', 0);
        $this->assertDatabaseCount('field_entries', 0);
        $this->assertEquals(5, $this->product->fresh()->reserved_stock);
        $this->post($dispatch, ['technician_code' => 'TEC-01'])->assertSessionHas('success');
        $this->post($dispatch, ['technician_code' => 'TEC-01'])->assertSessionHas('error');
        $this->assertDatabaseCount('stock_out_transactions', 1);
        $this->assertDatabaseCount('field_entries', 1);
        $this->assertDatabaseHas('field_entries', [
            'technician_id' => $this->holder, 'qty' => 5, 'kind' => 'ISSUE',
            'stock_out_item_id' => $request->stockOut->items->sole()->id,
        ]);
        $quota = $this->requests->quota($this->holder)[0];
        $this->assertEquals(5, $quota['balance_qty']);
        $this->assertEquals(0, $quota['active_qty']);
        $this->assertEquals(0, $quota['available_qty']);
        $this->get(route('stock-out.show', $request->stockOut))->assertOk()->assertSee('TEC-01');
        $this->get(route('stock-out.print', $request->stockOut))->assertOk()->assertSee('TEC-01');
    }

    public function test_approval_and_handover_recheck_limits_and_expired_or_ambiguous_account(): void
    {
        $request = $this->submit();
        $limit = DB::table('field_groups')->where('id', $this->group);
        $limit->update(['limit_qty' => 1]);
        $approve = route('stock-requests.approve', $request);
        $this->actingAs($this->admin)->post($approve)->assertSessionHasErrors('items');
        $limit->update(['limit_qty' => 2]);
        $duplicate = $this->account('PSB');
        $this->post($approve)->assertForbidden();
        DB::table('field_accounts')->where('id', $duplicate)->update(['valid_until' => now()]);
        $this->post($approve)->assertSessionHas('success');
        $limit->update(['limit_qty' => 1]);
        $dispatch = route('stock-requests.dispatch', $request);
        $this->actingAs($this->staff)->post($dispatch, ['technician_code' => 'TEC-01'])->assertSessionHasErrors('items');
        $limit->update(['limit_qty' => 2]);
        DB::table('field_accounts')->where('id', $this->psb)->update(['valid_until' => now()]);
        $this->post($dispatch, ['technician_code' => 'TEC-01'])->assertForbidden();
        $this->assertSame(Status::APPROVED, $request->fresh()->status);
        $this->assertEquals(2, $this->product->fresh()->reserved_stock);
        $this->assertDatabaseCount('stock_mutations', 0);
    }

    public function test_failed_ledger_issue_rolls_back_serial_stock_and_approval_before_retry(): void
    {
        $this->product->update(['has_serial_number' => true]);
        $serial = ProductSerial::create(['product_id' => $this->product->id, 'serial_number' => 'SN-01', 'status' => SerialStatus::AVAILABLE]);
        $request = $this->requests->submit($this->psb, 'serial', $this->payload(1));
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $request))->assertSessionHas('success');
        $this->mock(FieldLedger::class)->shouldReceive('issue')->once()->andThrow(new \DomainException('Jurnal gagal'));
        $payload = ['technician_code' => 'TEC-01', 'serials' => [$this->product->id => [$serial->id]]];
        $dispatch = route('stock-requests.dispatch', $request);
        $this->actingAs($this->staff)->post($dispatch, $payload)->assertSessionHas('error', 'Jurnal gagal');
        $this->assertDatabaseCount('stock_out_transactions', 0);
        $this->assertDatabaseCount('stock_mutations', 0);
        $this->assertDatabaseCount('stock_out_item_serials', 0);
        $this->assertSame(Status::APPROVED, $request->fresh()->status);
        $this->assertSame(SerialStatus::AVAILABLE, $serial->fresh()->status);
        $this->assertEquals(20, $this->product->fresh()->stock);
        $this->assertEquals(1, $this->product->fresh()->reserved_stock);
        $this->app->forgetInstance(FieldLedger::class);
        $this->post($dispatch, $payload)->assertSessionHas('success');
        $this->assertSame(SerialStatus::ISSUED, $serial->fresh()->status);
        $this->assertDatabaseHas('field_entries', ['product_serial_id' => $serial->id, 'qty' => 1]);
    }

    public function test_enrolled_products_cannot_be_requested_by_team_name_or_with_a_different_unit(): void
    {
        $team = TechnicianTeam::factory()->create(['leader_name' => 'Budi']);
        $this->actingAs($this->staff)->post(route('stock-requests.store'), [
            'intent' => 'submit', 'recipient_type' => 'TEKNISI', 'picked_up_by' => 'Budi',
            'technician_team_id' => $team->id, 'purpose' => 'Pemasangan',
            'items' => [['product_id' => $this->product->id, 'qty' => 1]],
        ])->assertSessionHasErrors('items');
        $this->assertDatabaseCount('stock_requests', 0);
        $data = $this->payload();
        $data['items'][0]['unit_id'] = $this->product->unit_id + 1;
        $this->expectException(ValidationException::class);
        $this->requests->submit($this->psb, 'invalid', $data);
    }
}
