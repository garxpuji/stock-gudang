<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockOutTransaction;
use App\Models\Unit;
use App\Models\User;
use App\Services\FieldAudit;
use App\Services\FieldLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FieldAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $auditor;

    private User $supervisor;

    private Product $product;

    private int $holder;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->auditor = User::factory()->create(['role' => 'auditor']);
        $this->supervisor = User::factory()->create(['role' => 'supervisor']);
        $this->holder = DB::table('field_technicians')->insertGetId(['name' => 'Andi', 'code' => 'T-01']);
        $this->account = DB::table('field_accounts')->insertGetId([
            'technician_id' => $this->holder, 'source' => 'PSB', 'instance' => 'cabang',
            'external_id' => 'account-01', 'valid_from' => now()->subDays(10),
        ]);
        $this->product = Product::create([
            'name' => 'Kabel', 'sku' => 'KBL', 'stock' => 100,
            'unit_id' => Unit::create(['name' => 'Meter', 'abbreviation' => 'm'])->id,
            'category_id' => Category::create(['name' => 'Material', 'code' => 'MAT'])->id,
        ]);
    }

    private function issue(float $qty, ?string $serial = null): int
    {
        $out = StockOutTransaction::create([
            'transaction_code' => 'OUT-'.(StockOutTransaction::count() + 1), 'recipient_type' => 'TEKNISI',
            'picked_up_by' => 'Andi', 'recipient_department_or_team' => 'Tim 1', 'purpose' => 'PSB',
            'dispatched_by_user_id' => $this->supervisor->id, 'transaction_date' => now()->subDays(2), 'status' => 'COMPLETED',
        ]);
        $item = $out->items()->create(['product_id' => $this->product->id, 'qty' => $qty]);
        if ($serial) {
            $this->product->update(['has_serial_number' => true]);
            $sn = ProductSerial::create(['product_id' => $this->product->id, 'serial_number' => $serial, 'status' => 'ISSUED']);
            $item->serials()->attach($sn->id);
        }
        DB::transaction(fn () => app(FieldLedger::class)->issue($this->holder, $out));

        return $item->id;
    }

    private function inspect(float $qty, ?string $serials = null): int
    {
        $this->post(route('field-audits.store'), [
            'technician_id' => $this->holder, 'product_id' => $this->product->id,
            'physical_qty' => $qty, 'serials' => $serials, 'evidence' => 'Bukti hitung 02',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        return DB::table('field_audits')->max('id');
    }

    private function proposal(): array
    {
        return ['proposal' => 'adjust', 'reason' => 'Sesuai hasil hitung ulang', 'evidence' => 'Berita acara'];
    }

    public function test_item_count_is_immutable_and_only_an_independent_decision_posts_once_across_out_sources(): void
    {
        $first = $this->issue(2.25);
        $second = $this->issue(57.75);
        $super = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($super)->get(route('field-audits.index'))->assertOk()->assertSee('Catat hitung fisik');
        $id = $this->inspect(55);
        $this->get(route('field-audits.show', $id))->assertOk()->assertSee('Kurang')->assertSee('Bukti hitung 02');
        $this->post(route('field-audits.propose', $id), $this->proposal())->assertSessionHasNoErrors();
        $action = route('field-audits.decide', $id);
        $decision = ['decision' => 'approve', 'reason' => 'Sudah diperiksa'];
        $this->post($action, $decision)->assertForbidden();
        $this->assertDatabaseMissing('field_entries', ['kind' => 'ADJUST']);
        $this->actingAs($this->supervisor)->get(route('field-audits.show', $id))->assertOk()->assertSee('Setujui koreksi saldo');
        $this->post($action, $decision)->assertSessionHasNoErrors();
        $this->post($action, $decision)->assertSessionHasErrors('audit');
        $this->assertDatabaseHas('field_entries', ['stock_out_item_id' => $first, 'kind' => 'ADJUST', 'qty' => -2.25]);
        $this->assertDatabaseHas('field_entries', ['stock_out_item_id' => $second, 'kind' => 'ADJUST', 'qty' => -2.75]);
        $this->assertDatabaseHas('field_audits', ['id' => $id, 'book_qty' => 60, 'physical_qty' => 55, 'status' => 'ADJUSTED']);
        $this->assertDatabaseCount('field_audit_events', 2);
        $this->assertSame('100.00', $this->product->fresh()->stock);
        $this->assertEquals(55, DB::table('field_entries')->sum('qty'));
    }

    public function test_equal_quantity_different_serial_requires_a_finding_and_only_the_target_account_can_reply(): void
    {
        $this->issue(1, 'ONT-A');
        $this->actingAs($this->auditor);
        $id = $this->inspect(1, 'ONT-B');
        $this->assertDatabaseHas('field_audits', ['id' => $id, 'finding' => 'SERIAL']);
        $this->post(route('field-audits.propose', $id), $this->proposal())->assertSessionHasErrors('serials');
        $this->post(route('field-audits.question', $id), ['field_account_id' => $this->account, 'question' => 'Periksa label seri.'])
            ->assertSessionHas('success');
        $this->assertCount(0, FieldAudit::questions($this->account + 1));
        $this->assertSame($id, FieldAudit::questions($this->account)->sole()->id);
        FieldAudit::reply($this->account, $id, 'Salah baca', 'Foto perangkat');
        FieldAudit::reply($this->account, $id, 'Salah baca', 'Foto perangkat');
        $this->assertDatabaseCount('field_audit_events', 2);
        $this->assertCount(0, FieldAudit::questions($this->account));
        $this->get(route('field-audits.show', $id))->assertOk()->assertSee('Salah baca')->assertSee('Foto perangkat');
        $this->post(route('field-audits.propose', $id), ['proposal' => 'resolve'] + $this->proposal())->assertSessionHas('success');
        $this->actingAs($this->supervisor)->post(route('field-audits.decide', $id), ['decision' => 'approve', 'reason' => 'Seri terkonfirmasi'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('field_audits', ['id' => $id, 'status' => 'RESOLVED']);
        $this->assertDatabaseMissing('field_entries', ['kind' => 'ADJUST']);
    }

    public function test_unfinished_findings_and_jobs_block_close_then_closed_period_rejects_backdating(): void
    {
        $this->issue(5);
        $this->actingAs($this->auditor);
        $id = $this->inspect(0);
        $this->travel(1)->days();
        $data = ['technician_id' => $this->holder, 'closed_through' => today()->subDay()->toDateString(), 'note' => 'Diperiksa'];
        $this->actingAs($this->supervisor)->post(route('field-audits.close'), $data)->assertSessionHasErrors('closed_through');
        $this->actingAs($this->auditor)->post(route('field-audits.propose', $id), $this->proposal())->assertSessionHas('success');
        $this->actingAs($this->supervisor)->post(route('field-audits.decide', $id), ['decision' => 'reject', 'reason' => 'Barang ditemukan'])
            ->assertSessionHas('success');
        $job = ['technician_id' => $this->holder, 'field_account_id' => $this->account, 'reference' => 'MTC-02', 'action_id' => '02', 'occurred_at' => today()->subDay()];
        DB::table('field_jobs')->insert($job);
        $this->post(route('field-audits.close'), $data)->assertSessionHasErrors('closed_through');
        DB::table('field_reports')->insert($job + ['kind' => 'MTC', 'status' => 'NONE', 'payload' => '{}', 'evidence' => 'Konfirmasi']);
        $this->post(route('field-audits.close'), $data)->assertSessionHas('success');
        $this->assertDatabaseCount('field_periods', 1);
        $this->actingAs($this->auditor);
        $new = $this->inspect(4);
        $this->post(route('field-audits.propose', $new), $this->proposal())->assertSessionHasErrors('origin_period_id');
        $this->post(route('field-audits.propose', $new), $this->proposal() + ['origin_period_id' => DB::table('field_periods')->value('id')])->assertSessionHas('success');
        $this->expectException(ValidationException::class);
        DB::transaction(fn () => FieldAudit::assertOpen($this->holder, today()->subDay()));
    }

    public function test_period_cannot_close_when_report_total_matches_but_its_out_source_does_not(): void
    {
        $first = $this->issue(5);
        $second = $this->issue(5);
        $report = DB::table('field_reports')->insertGetId([
            'technician_id' => $this->holder, 'field_account_id' => $this->account,
            'reference' => 'PSB-03', 'action_id' => '03', 'occurred_at' => today()->subDay(),
            'kind' => 'PSB', 'status' => 'POSTED', 'payload' => '{}', 'evidence' => 'Bukti pemasangan',
        ]);
        $line = ['report_id' => $report, 'product_id' => $this->product->id];
        DB::table('field_allocations')->insert($line + ['stock_out_item_id' => $first, 'qty' => 2]);
        DB::table('field_entries')->insert($line + [
            'technician_id' => $this->holder, 'stock_out_item_id' => $second, 'kind' => 'USE', 'qty' => -2,
            'reference' => 'PSB-03', 'created_at' => today()->subDay(),
        ]);
        $this->actingAs($this->supervisor)->post(route('field-audits.close'), [
            'technician_id' => $this->holder, 'closed_through' => today()->subDay()->toDateString(), 'note' => 'Periksa alokasi',
        ])->assertSessionHasErrors('closed_through');
        $this->assertDatabaseCount('field_periods', 0);
    }

    public function test_excess_cannot_invent_inventory_or_reverse_more_than_a_prior_adjustment(): void
    {
        $this->issue(10);
        $this->actingAs($this->auditor);
        $id = $this->inspect(8);
        $this->post(route('field-audits.propose', $id), $this->proposal())->assertSessionHas('success');
        $this->actingAs($this->supervisor)->post(route('field-audits.decide', $id), ['decision' => 'approve', 'reason' => 'Kurang dua meter'])
            ->assertSessionHas('success');
        $this->actingAs($this->auditor);
        $id = $this->inspect(11);
        $this->post(route('field-audits.propose', $id), $this->proposal())->assertSessionHasErrors('proposal');
        $this->assertDatabaseHas('field_audits', ['id' => $id, 'finding' => 'EXCESS', 'status' => 'OPEN']);
        $this->assertEquals(8, DB::table('field_entries')->sum('qty'));
    }

    public function test_roles_and_stale_proposals_cannot_modify_a_balance(): void
    {
        $this->issue(10);
        $this->actingAs(User::factory()->create(['role' => 'staff_gudang']))->get(route('field-audits.index'))->assertForbidden();
        foreach (['admin_gudang', 'manajemen'] as $role) {
            $this->actingAs(User::factory()->create(compact('role')))->get(route('field-audits.index'))->assertOk()->assertDontSee('Catat hitung fisik');
            $this->post(route('field-audits.store'))->assertForbidden();
            $this->post(route('field-audits.close'))->assertForbidden();
        }
        $this->actingAs($this->auditor)->post(route('field-audits.store'), ['physical_qty' => null])->assertSessionHasErrors('physical_qty');
        $this->flushSession();
        $id = $this->inspect(1);
        $this->post(route('field-audits.propose', $id), $this->proposal())->assertSessionHas('success');
        $this->issue(1);
        $this->actingAs($this->supervisor)->post(route('field-audits.decide', $id), ['decision' => 'approve', 'reason' => 'Verifikasi'])
            ->assertSessionHasErrors('audit');
        $this->assertDatabaseMissing('field_entries', ['kind' => 'ADJUST']);
    }
}
