<?php

namespace Tests\Feature;

use App\Actions\ProcessReturnAction;
use App\Enums\SerialStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockOutTransaction;
use App\Models\Unit;
use App\Models\User;
use App\Services\FieldLedger;
use App\Services\FieldReconciliation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FieldLedgerTest extends TestCase
{
    use RefreshDatabase;

    private FieldLedger $ledger;

    private User $staff;

    private User $auditor;

    private Product $cable;

    private int $holder;

    private int $psb;

    private int $mtc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->ledger = app(FieldLedger::class);
        $this->staff = User::factory()->create(['role' => 'staff_gudang']);
        $this->auditor = User::factory()->create(['role' => 'auditor']);
        $this->holder = DB::table('field_technicians')->insertGetId(['name' => 'Budi', 'code' => 'T01']);
        $this->psb = $this->account($this->holder, 'PSB');
        $this->mtc = $this->account($this->holder, 'MTC');
        $this->cable = Product::create([
            'name' => 'Kabel', 'sku' => 'FO', 'stock' => 50, 'has_serial_number' => false,
            'unit_id' => Unit::create(['name' => 'Meter', 'abbreviation' => 'm'])->id,
            'category_id' => Category::create(['name' => 'Material', 'code' => 'MAT'])->id,
        ]);
    }

    private function account(int $holder, string $source): int
    {
        return DB::table('field_accounts')->insertGetId([
            'technician_id' => $holder, 'source' => $source, 'instance' => 'gudang',
            'external_id' => 'ext-'.$holder, 'valid_from' => now()->subDay(),
        ]);
    }

    private function issue(float $qty, ?ProductSerial $serial = null): StockOutTransaction
    {
        $out = StockOutTransaction::create([
            'transaction_code' => 'OUT-'.(StockOutTransaction::count() + 1), 'recipient_type' => 'TEKNISI',
            'picked_up_by' => 'Budi', 'recipient_department_or_team' => 'Tim 1', 'purpose' => 'PSB',
            'dispatched_by_user_id' => $this->staff->id, 'transaction_date' => now()->subHour(), 'status' => 'COMPLETED',
        ]);
        $line = $out->items()->create(['product_id' => $serial?->product_id ?? $this->cable->id, 'qty' => $qty]);
        if ($serial) {
            $line->serials()->attach($serial->id);
        }
        DB::transaction(fn () => $this->ledger->issue($this->holder, $out));

        return $out;
    }

    private function report(string $id, float $qty, string $kind = 'PSB'): array
    {
        return [
            'kind' => $kind, 'action_id' => $id, 'reference' => 'REF-'.$id, 'evidence' => 'file:'.$id,
            'occurred_at' => now()->toDateTimeString(), 'physical_confirmed' => true,
            'location' => 'ODP-07', 'description' => 'Perluasan jaringan', 'category' => 'Distribusi',
            'items' => [['product_id' => $this->cable->id, 'qty' => $qty, 'unit_id' => $this->cable->unit_id]],
        ];
    }

    private function returned(StockOutTransaction $out, float $qty): array
    {
        return [
            'original_stock_out_id' => $out->id, 'technician_code' => 'T01', 'returned_by' => 'Budi',
            'recipient_type' => 'TEKNISI', 'return_category' => 'Sisa Material Proyek', 'transaction_date' => now()->toDateTimeString(),
            'items' => [['product_id' => $this->cable->id, 'qty' => $qty, 'qc_status' => 'GOOD']],
        ];
    }

    private function invalid(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected input to be rejected');
        } catch (ValidationException $error) {
            $this->assertNotEmpty($error->errors());
        }
    }

    public function test_personal_300_metre_cycle_and_partial_return(): void
    {
        $out = $this->issue(300);
        $this->ledger->report($this->psb, $this->report('101', 80));
        $this->ledger->report($this->mtc, $this->report('501', 40, 'MTC'));
        $other = $this->report('601', 100, 'OTHER');
        unset($other['reference']);
        $pending = $this->ledger->report($this->psb, $other);
        $this->assertStringStartsWith('LAIN-', $pending->reference);
        $this->assertSame('PENDING', $pending->status);
        $this->assertEquals(180, DB::table('field_entries')->sum('qty'));
        $this->invalid(fn () => $this->ledger->report($this->psb, $this->report('102', 81)));
        $this->invalid(fn () => app(ProcessReturnAction::class)->execute($this->returned($out, 81), $this->staff->id));
        $this->ledger->review($pending->id, $this->auditor, true, 'Bukti cocok');
        $this->invalid(fn () => $this->ledger->review($pending->id, $this->auditor, true, 'Ulang'));
        $this->assertDatabaseCount('stock_mutations', 0);
        $this->assertEquals(50, $this->cable->fresh()->stock);
        $this->actingAs($this->staff)->get(route('returns.create', ['outbound_id' => $out->id]))
            ->assertOk()->assertSee($out->transaction_code)->assertSee('Kode teknisi pemegang');
        $this->post(route('returns.store'), $this->returned($out, 20))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseCount('stock_mutations', 1);
        $this->assertEquals(70, $this->cable->fresh()->stock);
        $this->assertEquals(60, DB::table('field_entries')->sum('qty'));
        $this->assertEquals(-220, DB::table('field_entries')->where('kind', 'USE')->sum('qty'));
    }

    public function test_fifo_explicit_origin_duplicate_lines_and_rollback(): void
    {
        $first = $this->issue(3.21)->items->sole();
        $second = $this->issue(4.55)->items->sole();
        $request = $this->report('a', 2);
        $request['items'][0]['stock_out_item_id'] = $second->id;
        $this->ledger->report($this->psb, $request);
        $this->assertDatabaseHas('field_allocations', ['stock_out_item_id' => $second->id, 'qty' => 2]);
        $request = $this->report('b', 4.32);
        $this->ledger->report($this->psb, $request);
        $this->ledger->report($this->psb, $request);
        $this->assertDatabaseHas('field_allocations', ['stock_out_item_id' => $first->id, 'qty' => 3.21]);
        $this->assertDatabaseHas('field_allocations', ['stock_out_item_id' => $second->id, 'qty' => 1.11]);
        $this->invalid(fn () => $this->ledger->report($this->psb, $this->report('b', 1)));
        $over = $this->report('c', 1);
        $over['items'][] = $over['items'][0];
        $this->invalid(fn () => $this->ledger->report($this->psb, $over));
        $this->assertDatabaseCount('field_reports', 2);
        $this->assertDatabaseCount('field_allocations', 3);
        $this->assertEqualsWithDelta(1.44, DB::table('field_entries')->sum('qty'), 0.0001);
    }

    public function test_rejection_releases_hold_but_self_review_does_not(): void
    {
        $this->issue(5);
        $pending = $this->ledger->report($this->mtc, $this->report('a', 5, 'OTHER'));
        $self = User::factory()->create(['role' => 'superadmin']);
        DB::table('field_technicians')->where('id', $this->holder)->update(['user_id' => $self->id]);
        try {
            $this->ledger->review($pending->id, $self, true, 'Verifikasi sendiri');
            $this->fail('Self review must fail');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->invalid(fn () => $this->ledger->report($this->psb, $this->report('b', 1)));
        $this->ledger->review($pending->id, $this->auditor, false, 'Bukti tidak sesuai');
        $this->ledger->report($this->psb, $this->report('b', 5));
        $this->assertEquals(0, DB::table('field_entries')->sum('qty'));
        $this->assertDatabaseHas('field_reports', ['id' => $pending->id, 'status' => 'REJECTED']);
    }

    public function test_account_origin_unit_evidence_and_confirmation_checks(): void
    {
        $this->issue(1);
        $request = $this->report('a', 1);
        foreach ([['physical_confirmed' => false], ['evidence' => null], ['kind' => 'MTC'], ['occurred_at' => now()->subHours(2)->toDateTimeString()]] as $changes) {
            $this->invalid(fn () => $this->ledger->report($this->psb, $changes + $request));
        }
        $bad = $request;
        $bad['items'][0]['unit_id']++;
        $this->invalid(fn () => $this->ledger->report($this->psb, $bad));
        $bad = $request;
        $bad['items'][0]['qty'] = 0.001;
        $this->invalid(fn () => $this->ledger->report($this->psb, $bad));
        $this->account($this->holder, 'PSB');
        $this->invalid(fn () => $this->ledger->report($this->psb, $request));
        $this->assertDatabaseCount('field_reports', 0);
        $none = $this->ledger->report($this->mtc, ['kind' => 'MTC', 'without_material' => true, 'items' => []] + $request);
        $this->assertSame('NONE', $none->status);
        $this->assertDatabaseCount('field_entries', 1);
    }

    private function serial(): ProductSerial
    {
        $this->cable->update(['has_serial_number' => true]);

        return $this->cable->serials()->create(['serial_number' => 'SN-NEW', 'status' => SerialStatus::ISSUED]);
    }

    public function test_replacement_is_personal_and_cannot_be_spent_again_or_returned_as_surplus(): void
    {
        $serial = $this->serial();
        $out = $this->issue(1, $serial);
        $other = $this->account(DB::table('field_technicians')->insertGetId(['name' => 'Budi', 'code' => 'T02']), 'MTC');
        $request = $this->report('replace', 1, 'MTC') + ['old_serial' => 'SN-OLD'];
        $request['items'][0]['product_serial_id'] = $serial->id;
        $this->invalid(fn () => $this->ledger->report($other, $request));
        $report = $this->ledger->report($this->mtc, $request);
        $mirror = $this->ledger->report($this->psb, ['reference' => 'PSB-REPLACE', 'kind' => 'PSB', 'evidence' => 'psb-file'] + $request);
        $this->assertSame($report->id, $mirror->id);
        $this->assertDatabaseHas('field_recoveries', ['serial_number' => 'SN-OLD', 'status' => 'PENDING']);
        $this->assertDatabaseCount('field_recoveries', 1);
        $this->assertDatabaseCount('field_entries', 2);
        $this->invalid(fn () => $this->ledger->report($this->mtc, ['action_id' => 'again'] + $request));
        $return = $this->returned($out, 1);
        $return['items'][0]['serial_number'] = $serial->serial_number;
        $this->invalid(fn () => app(ProcessReturnAction::class)->execute($return, $this->staff->id));
        $this->assertDatabaseCount('return_transactions', 0);
    }

    public function test_multiline_return_rolls_back_and_prior_stock_ownership_stays_intact(): void
    {
        $out = $this->issue(6);
        $return = $this->returned($out, 4);
        $return['items'][] = $return['items'][0];
        $this->invalid(fn () => app(ProcessReturnAction::class)->execute($return, $this->staff->id));
        $this->assertEquals(50, $this->cable->fresh()->stock);
        $this->assertDatabaseCount('return_transactions', 0);
        $this->assertDatabaseCount('stock_mutations', 0);
        $this->assertDatabaseCount('field_entries', 1);
    }

    public function test_psb_arriving_before_the_ticket_does_not_drop_the_old_device(): void
    {
        $serial = $this->serial();
        $this->issue(1, $serial);
        $request = $this->report('install', 1);
        $request['items'][0]['product_serial_id'] = $serial->id;
        $this->ledger->report($this->psb, $request);
        $mirror = ['kind' => 'MTC', 'reference' => 'TKT-1', 'old_serial' => 'SN-OLD'] + $request;
        $this->ledger->report($this->mtc, $mirror);
        $this->ledger->report($this->mtc, $mirror);
        $this->assertDatabaseCount('field_entries', 2);
        $this->assertDatabaseCount('field_recoveries', 1);
        $this->assertDatabaseCount('field_logs', 1);
        $this->actingAs($this->auditor)->get(route('field.journal', ['q' => 'TKT-1']))->assertOk()->assertSee('REF-install');
        $this->get(route('field.reports'))->assertOk()->assertSee('TKT-1');
        $device = DB::table('field_recoveries')->sole();
        $url = route('field.receive', $device->id);
        $payload = ['serial_number' => 'SN-OLD', 'receipt' => 'REC-1'];
        $this->post($url, $payload)->assertForbidden();
        $this->actingAs($this->staff)->post($url, ['serial_number' => 'wrong'] + $payload)->assertSessionHasErrors('serial_number');
        $this->post($url, $payload)->assertSessionHas('success');
        $this->post($url, $payload)->assertSessionHasErrors('serial_number');
        $this->assertDatabaseHas('field_recoveries', ['id' => $device->id, 'status' => 'RECEIVED', 'receipt' => 'REC-1']);
        $this->assertDatabaseCount('field_entries', 2);
    }

    public function test_personal_damaged_return_matches_notice_without_restocking(): void
    {
        $serial = $this->serial();
        $out = $this->issue(1, $serial);
        $notice = app(FieldReconciliation::class)->proposeReturn(DB::table('field_accounts')->find($this->psb), [
            'event_id' => 'event-1', 'stock_out_item_id' => $out->items->sole()->id,
            'product_serial_id' => $serial->id, 'qty' => 1, 'condition' => 'DAMAGED',
        ]);
        $return = $this->returned($out, 1);
        $return['items'][0]['serial_number'] = $serial->serial_number;
        $return['items'][0]['qc_status'] = 'DAMAGED';
        $action = app(ProcessReturnAction::class);
        $this->invalid(fn () => $action->execute(['technician_code' => 'T02'] + $return, $this->staff->id));
        $this->invalid(fn () => $action->execute(['technician_code' => null, 'original_stock_out_id' => null, 'returned_by' => 'Lain'] + $return, $this->staff->id));
        $this->assertEquals(1, DB::table('field_entries')->sum('qty'));
        $tx = $action->execute($return, $this->staff->id);
        $entry = DB::table('field_entries')->where('kind', 'RETURN')->sole();
        $this->assertSame($tx->items->sole()->id, $entry->return_item_id);
        $this->assertDatabaseHas('field_return_notices', ['id' => $notice, 'entry_id' => $entry->id]);
        $this->assertEquals(0, DB::table('field_entries')->sum('qty'));
        $this->assertEquals(50, $this->cable->fresh()->stock);
        $this->assertEquals(1, $this->cable->fresh()->damaged_stock);
        $this->assertSame(SerialStatus::DAMAGED, $serial->fresh()->status);
    }
}
