<?php

namespace App\Services;

use App\Models\Product;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FieldAudit
{
    public const UNDECIDED = ['OPEN', 'ASKED', 'REPLIED', 'PROPOSED'];

    public const LABELS = [
        'SHORT' => 'Kurang', 'EXCESS' => 'Lebih', 'SERIAL' => 'Seri berbeda', 'MATCH' => 'Cocok',
        'OPEN' => 'Perlu tindak lanjut', 'ASKED' => 'Menunggu klarifikasi', 'REPLIED' => 'Klarifikasi diterima',
        'PROPOSED' => 'Menunggu keputusan', 'REJECTED' => 'Usulan ditolak',
        'ADJUSTED' => 'Saldo dikoreksi', 'RESOLVED' => 'Selesai tanpa koreksi',
    ];

    /** Caller holds this lock through the movement or closing transaction. */
    public static function assertOpen(int $technicianId, string|DateTimeInterface $occurredAt): void
    {
        DB::table('field_technicians')->where('id', $technicianId)->lockForUpdate()->firstOrFail();
        $date = Carbon::parse($occurredAt)->setTimezone(config('app.timezone'))->toDateString();
        $period = DB::table('field_periods')->where('technician_id', $technicianId)
            ->where('closed_through', '>=', $date)->orderByDesc('closed_through')->lockForUpdate()->first();
        if ($period) {
            throw ValidationException::withMessages([
                'occurred_at' => "Periode teknisi sudah ditutup sampai {$period->closed_through}. Catat koreksi di periode terbuka.",
            ]);
        }
    }

    public function count(array $data, int $actor): int
    {
        return DB::transaction(function () use ($data, $actor) {
            $technician = (int) $data['technician_id'];
            self::assertOpen($technician, now());
            $product = Product::lockForUpdate()->findOrFail($data['product_id']);
            $scope = ['technician_id' => $technician, 'product_id' => $product->id];
            if (DB::table('field_audits')->where($scope)->whereIn('status', self::UNDECIDED)->exists()) {
                throw ValidationException::withMessages(['product_id' => 'Selesaikan temuan sebelumnya untuk barang ini.']);
            }

            $entries = DB::table('field_entries as e')->leftJoin('product_serials as s', 's.id', 'e.product_serial_id')
                ->where('e.technician_id', $technician)->where('e.product_id', $product->id)->lockForUpdate()
                ->get(['e.id', 'e.qty', 'e.product_serial_id', 's.serial_number']);
            $book = (int) round($entries->sum('qty') * 100);
            $actual = (int) round($data['physical_qty'] * 100);
            $physical = preg_split('/[\r\n,]+/', $data['serials'] ?? '', flags: PREG_SPLIT_NO_EMPTY);
            $physical = array_values(array_filter(array_map('trim', $physical), fn ($sn) => $sn !== ''));
            sort($physical, SORT_STRING);
            if (count($physical) !== count(array_unique($physical)) ||
                ($product->has_serial_number ? count($physical) * 100 !== $actual : $physical !== [])) {
                throw ValidationException::withMessages(['serials' => 'Isi satu nomor seri unik per unit perangkat. Kosongkan untuk barang tanpa seri.']);
            }
            $expected = $entries->whereNotNull('product_serial_id')->groupBy('product_serial_id')
                ->filter(fn ($lot) => round($lot->sum('qty'), 2) > 0)
                ->map(fn ($lot) => $lot->first()->serial_number)->sort(SORT_STRING)->values()->all();
            $finding = match (true) {
                $actual < $book => 'SHORT',
                $actual > $book => 'EXCESS',
                $physical !== $expected => 'SERIAL',
                default => null,
            };

            return DB::table('field_audits')->insertGetId($scope + [
                'unit' => $product->unit->abbreviation, 'book_qty' => $book / 100, 'physical_qty' => $actual / 100,
                'book_serials' => json_encode($expected, JSON_THROW_ON_ERROR),
                'physical_serials' => json_encode($physical, JSON_THROW_ON_ERROR), 'last_entry_id' => $entries->max('id'),
                'checked_by' => $actor, 'checked_at' => now(), 'evidence' => $data['evidence'],
                'finding' => $finding, 'status' => $finding ? 'OPEN' : 'MATCH',
            ]);
        }, 3);
    }

    public static function activeAccounts(): Builder
    {
        return DB::table('field_accounts')->where('valid_from', '<=', now())
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', now()));
    }

    public function ask(int $auditId, int $actor, int $accountId, string $question): void
    {
        DB::transaction(function () use ($auditId, $actor, $accountId, $question) {
            $audit = self::locked($auditId, ['OPEN', 'REPLIED', 'ASKED']);
            self::activeAccounts()->where('technician_id', $audit->technician_id)->where('id', $accountId)->lockForUpdate()->firstOrFail();
            self::record($auditId, 'ASKED', $question, $actor, $accountId, null, [
                'field_account_id' => $accountId, 'question' => $question, 'asked_at' => now(),
            ]);
        }, 3);
    }

    public static function questions(int $accountId): Collection
    {
        return DB::table('field_audits as a')->join('products as p', 'p.id', 'a.product_id')
            ->where('a.status', 'ASKED')->where('a.field_account_id', $accountId)
            ->whereIn('a.technician_id', self::activeAccounts()->where('id', $accountId)->select('technician_id'))
            ->get(['a.id', 'a.question', 'a.asked_at', 'p.sku', 'p.name as product']);
    }

    public static function reply(int $accountId, int $auditId, string $message, string $evidence): void
    {
        DB::transaction(function () use ($accountId, $auditId, $message, $evidence) {
            $audit = DB::table('field_audits')->where('field_account_id', $accountId)->where('id', $auditId)->lockForUpdate()->firstOrFail();
            self::activeAccounts()->where('id', $accountId)->where('technician_id', $audit->technician_id)->lockForUpdate()->firstOrFail();
            if ($audit->status !== 'ASKED' && DB::table('field_audit_events')->where(['field_audit_id' => $auditId, 'field_account_id' => $accountId,
                'action' => 'REPLIED', 'note' => $message, 'evidence' => $evidence])->exists()) {
                return;
            }
            abort_unless($audit->status === 'ASKED', 409, 'Permintaan klarifikasi sudah ditutup.');
            self::record($auditId, 'REPLIED', $message, null, $accountId, $evidence);
        }, 3);
    }

    public function propose(int $auditId, int $actor, array $data): void
    {
        DB::transaction(function () use ($auditId, $actor, $data) {
            $audit = self::locked($auditId, ['OPEN', 'REPLIED']);
            $adjust = $data['proposal'] === 'adjust';
            $origin = $data['origin_period_id'] ?? null;
            if ($origin) {
                DB::table('field_periods')->where('technician_id', $audit->technician_id)->where('id', $origin)->firstOrFail();
            }
            if ($adjust) {
                self::assertOpen($audit->technician_id, now());
                app(FieldAuditAdjustment::class)->parts($audit, $origin);
            }
            self::record($auditId, 'PROPOSED', $data['reason'], $actor, null, $data['evidence'], [
                'proposed_by' => $actor, 'adjust' => $adjust, 'origin_period_id' => $origin,
            ]);
        }, 3);
    }

    public function decide(int $auditId, int $actor, string $decision, string $reason): void
    {
        DB::transaction(function () use ($auditId, $actor, $decision, $reason) {
            $audit = self::locked($auditId, ['PROPOSED']);
            abort_if((int) $audit->proposed_by === $actor, 403, 'Pengusul tidak boleh memutuskan usulannya sendiri.');
            abort_if(DB::table('field_technicians')->where('id', $audit->technician_id)->where('user_id', $actor)->exists(), 403, 'Pemegang barang tidak boleh memutuskan koreksi atas saldonya sendiri.');
            $status = $decision === 'reject' ? 'REJECTED' : 'RESOLVED';
            if ($decision === 'approve' && $audit->adjust) {
                self::assertOpen($audit->technician_id, now());
                $parts = app(FieldAuditAdjustment::class)->parts($audit, $audit->origin_period_id);
                foreach ($parts as $part) {
                    DB::table('field_entries')->insert($part + [
                        'technician_id' => $audit->technician_id, 'kind' => 'ADJUST', 'reference' => 'AUD-'.$auditId,
                        'evidence' => $audit->evidence, 'actor_id' => $actor, 'created_at' => now(),
                    ]);
                }
                $status = 'ADJUSTED';
            }
            self::record($auditId, $status, $reason, $actor);
        }, 3);
    }

    private static function locked(int $auditId, array $allowed): object
    {
        $audit = DB::table('field_audits')->where('id', $auditId)->lockForUpdate()->firstOrFail();
        if (! in_array($audit->status, $allowed, true)) {
            throw ValidationException::withMessages(['audit' => 'Status temuan sudah berubah. Muat ulang hasil pemeriksaan.']);
        }

        return $audit;
    }

    private static function record(int $auditId, string $status, string $note, ?int $actor, ?int $accountId = null, ?string $evidence = null, array $changes = []): void
    {
        DB::table('field_audits')->where('id', $auditId)->update(['status' => $status] + $changes);
        DB::table('field_audit_events')->insert([
            'field_audit_id' => $auditId, 'actor_id' => $actor, 'field_account_id' => $accountId, 'action' => $status,
            'note' => $note, 'evidence' => $evidence, 'created_at' => now(),
        ]);
    }

    private function unbalancedReports(Builder $reports): bool
    {
        $posted = (clone $reports)->where('status', 'POSTED');
        if ((clone $posted)->whereNotExists(fn ($q) => $q->from('field_allocations')->whereColumn('report_id', 'field_reports.id'))->exists()) {
            return true;
        }
        $keys = ['report_id', 'stock_out_item_id', 'product_id', 'product_serial_id'];
        $allocation = DB::table('field_allocations')->whereIn('report_id', $posted->select('id'))->select($keys)->addSelect('qty');
        $movements = DB::table('field_entries')->whereIn('report_id', (clone $reports)->select('id'))
            ->select($keys)->addSelect('qty');

        return DB::query()->fromSub($allocation->unionAll($movements), 'lines')
            ->select($keys)->groupBy($keys)->havingRaw('SUM(qty) <> 0')->exists();
    }

    public function close(int $technician, string $through, string $note, int $actor): void
    {
        DB::transaction(function () use ($technician, $through, $note, $actor) {
            self::assertOpen($technician, $through);
            $until = Carbon::parse($through)->addDay()->startOfDay();
            if ($until->isFuture()) {
                throw ValidationException::withMessages(['closed_through' => 'Pilih hari yang sudah berakhir.']);
            }
            $checks = app(FieldReconciliation::class);
            $checks->matchJobs($technician);
            $checks->matchReturns($technician);
            $problems = [];
            if (DB::table('field_audits')->where('technician_id', $technician)->where('checked_at', '<', $until)
                ->whereIn('status', self::UNDECIDED)->exists()) {
                $problems[] = 'Masih ada temuan yang belum diputuskan.';
            }
            if (DB::table('field_jobs as j')->leftJoin('field_reports as r', 'r.id', 'j.report_id')
                ->where('j.technician_id', $technician)->where('j.occurred_at', '<', $until)
                ->where(fn ($q) => $q->whereNull('r.id')->orWhereNotIn('r.status', ['POSTED', 'NONE'])
                    ->orWhereColumn('r.technician_id', '!=', 'j.technician_id')->orWhereColumn('r.action_id', '!=', 'j.action_id'))->exists()) {
                $problems[] = 'Masih ada pekerjaan tanpa laporan yang cocok.';
            }
            $reports = DB::table('field_reports')->where('technician_id', $technician)->where('occurred_at', '<', $until);
            if ((clone $reports)->where('status', 'PENDING')->exists()) {
                $problems[] = 'Masih ada laporan yang menunggu verifikasi.';
            }
            if ($this->unbalancedReports($reports)) {
                $problems[] = 'Periksa alokasi dan jurnal pemakaian yang belum cocok.';
            }
            if (DB::table('field_recoveries')->whereIn('report_id', $reports->select('id'))->where('status', 'PENDING')->exists()
                || DB::table('field_return_notices as n')->join('field_accounts as a', 'n.field_account_id', 'a.id')
                    ->where('a.technician_id', $technician)->where('n.created_at', '<', $until)->whereNull('n.entry_id')->whereNull('n.cancelled_at')->exists()) {
                $problems[] = 'Cocokkan retur dan perangkat tarikan dengan bukti penerimaan.';
            }
            if ($problems) {
                throw ValidationException::withMessages(['closed_through' => $problems]);
            }
            DB::table('field_periods')->insert([
                'technician_id' => $technician, 'closed_through' => $through, 'timezone' => config('app.timezone'),
                'closed_by' => $actor, 'closed_at' => now(), 'note' => $note,
            ]);
        }, 3);
    }
}
