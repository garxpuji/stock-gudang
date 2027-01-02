<?php

namespace App\Services;

use App\Enums\RecipientType;
use App\Enums\SerialStatus;
use App\Models\ProductSerial;
use App\Models\StockOutTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FieldLedger
{
    public function __construct(private readonly FieldLots $lots) {}

    public function issue(int $technicianId, StockOutTransaction $transaction): void
    {
        $technician = DB::table('field_technicians')->lockForUpdate()->find($technicianId);
        if (! $technician?->is_active || $transaction->status !== 'COMPLETED' || $transaction->recipient_type !== RecipientType::TEKNISI
            || ($transaction->stock_request_id && (int) $transaction->stockRequest->technician_id !== $technicianId)) {
            throw ValidationException::withMessages(['technician_id' => 'Pengeluaran harus sesuai dengan pemohon yang aktif.']);
        }
        FieldAudit::assertOpen($technicianId, $transaction->transaction_date);
        $items = $transaction->items()->with(['serials', 'product'])->lockForUpdate()->get();
        if ($items->isEmpty() || DB::table('field_entries')->whereIn('stock_out_item_id', $items->modelKeys())->where('kind', 'ISSUE')->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['items' => 'Bukti keluar kosong atau sudah tercatat.']);
        }
        foreach ($items as $item) {
            $row = [
                'technician_id' => $technicianId, 'stock_out_item_id' => $item->id, 'product_id' => $item->product_id,
                'kind' => 'ISSUE', 'reference' => $transaction->transaction_code,
                'actor_id' => $transaction->dispatched_by_user_id, 'created_at' => $transaction->transaction_date,
            ];
            if ($item->qty <= 0 || ($item->product->has_serial_number ? $item->serials->count() != $item->qty : $item->serials->isNotEmpty())) {
                throw ValidationException::withMessages(['items' => 'Jumlah atau daftar nomor seri pengeluaran tidak sesuai.']);
            }
            if (! $item->product->has_serial_number) {
                DB::table('field_entries')->insert($row + ['qty' => $item->qty]);

                continue;
            }
            foreach ($item->serials as $serial) {
                if ($serial->product_id !== $item->product_id || $serial->status !== SerialStatus::ISSUED) {
                    throw ValidationException::withMessages(['items' => 'Nomor seri tidak cocok dengan pengeluaran.']);
                }
                self::assertNotTracked($serial);
                DB::table('field_entries')->insert($row + ['product_serial_id' => $serial->id, 'qty' => 1]);
            }
        }
    }

    public static function assertNotTracked(?ProductSerial $serial): void
    {
        if (! $serial?->exists) {
            return;
        }
        $latest = DB::table('field_entries')->where('product_serial_id', $serial->id)->latest('id')->lockForUpdate()->first();
        if ($latest && ($latest->qty > 0 || $latest->kind === 'USE')) {
            throw ValidationException::withMessages(['items' => 'Nomor seri ini masih dibawa teknisi atau sudah dipakai. Periksa bukti keluar atau catatan tarikan.']);
        }
    }

    public function report(int $accountId, array $data): object
    {
        $data = Validator::make($data, [
            'action_id' => 'required|string|max:255', 'kind' => 'required|in:PSB,MTC,OTHER',
            'reference' => 'nullable|required_unless:kind,OTHER|string|max:255',
            'occurred_at' => 'required|date|before_or_equal:now', 'evidence' => 'required|string|max:2048',
            'location' => 'nullable|required_if:kind,OTHER|string|max:255',
            'description' => 'nullable|required_if:kind,OTHER|string|max:4000',
            'category' => 'nullable|required_if:kind,OTHER|string|max:100',
            'without_material' => 'boolean', 'physical_confirmed' => 'boolean', 'old_serial' => 'nullable|string|max:255',
            'items' => 'sometimes|array|list|max:100', 'items.*' => 'array:product_id,unit_id,qty,product_serial_id,stock_out_item_id',
            'items.*.product_id' => 'required|integer|min:1|exists:products,id', 'items.*.unit_id' => 'required|integer|min:1',
            'items.*.qty' => 'required|numeric|decimal:0,2|min:0.01|max:9999999999.99',
            'items.*.product_serial_id' => 'nullable|integer|min:1', 'items.*.stock_out_item_id' => 'nullable|integer|min:1',
        ])->validate();
        $at = Carbon::parse($data['occurred_at'])->setTimezone(config('app.timezone'));
        $data['occurred_at'] = $at->toDateTimeString();
        $data['items'] = array_map(static fn ($item) => [
            'product_id' => (int) $item['product_id'], 'unit_id' => (int) $item['unit_id'],
            'qty' => number_format((float) $item['qty'], 2, '.', ''),
            'product_serial_id' => isset($item['product_serial_id']) ? (int) $item['product_serial_id'] : null,
            'stock_out_item_id' => isset($item['stock_out_item_id']) ? (int) $item['stock_out_item_id'] : null,
        ], $data['items'] ?? []);

        return DB::transaction(function () use ($accountId, $data, $at) {
            $account = DB::table('field_accounts')->lockForUpdate()->where('id', $accountId)->firstOrFail();
            $holder = DB::table('field_technicians')->lockForUpdate()->where('id', $account->technician_id)->firstOrFail();
            $mappings = DB::table('field_accounts')->where('source', $account->source)->where('instance', $account->instance)
                ->where('external_id', $account->external_id)->where('valid_from', '<=', $at)
                ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>', $at))
                ->lockForUpdate()->get()->filter(fn ($row) => $row->source === $account->source && $row->instance === $account->instance && $row->external_id === $account->external_id)->pluck('id');
            if (! $holder->is_active || ($account->valid_until && $account->valid_until <= now()->toDateTimeString())
                || $mappings->count() !== 1 || $mappings->first() !== $accountId) {
                throw ValidationException::withMessages(['account' => 'Akun teknisi tidak aktif atau tidak unik pada waktu kejadian.']);
            }
            $existing = DB::table('field_reports')->where('technician_id', $holder->id)
                ->where('action_id', $data['action_id'])->lockForUpdate()->first();
            if ($existing) {
                return $this->replay($existing, $account, $data);
            }
            FieldAudit::assertOpen($holder->id, $at);
            if ($data['kind'] !== 'OTHER' && $data['kind'] !== $account->source) {
                throw ValidationException::withMessages(['kind' => 'Jenis pekerjaan tidak sesuai aplikasi pelapor.']);
            }
            if ($data['kind'] === 'PSB' && empty($data['physical_confirmed'])) {
                throw ValidationException::withMessages(['physical_confirmed' => 'Konfirmasikan pemasangan fisik terlebih dahulu.']);
            }
            $none = ! empty($data['without_material']);
            if ($none ? ($data['kind'] !== 'MTC' || $data['items'] || filled($data['old_serial'] ?? null)) : ! $data['items']) {
                throw ValidationException::withMessages(['items' => 'Isi rincian barang atau nyatakan tiket MTC tanpa barang.']);
            }
            $id = DB::table('field_reports')->insertGetId([
                'technician_id' => $holder->id, 'field_account_id' => $accountId, 'action_id' => $data['action_id'],
                'kind' => $data['kind'], 'reference' => $data['reference'] ?? 'LAIN-'.Str::ulid(),
                'occurred_at' => $at, 'evidence' => $data['evidence'], 'location' => $data['location'] ?? null,
                'description' => $data['description'] ?? null, 'payload' => json_encode($data, JSON_THROW_ON_ERROR),
                'status' => $none ? 'NONE' : 'PENDING', 'created_at' => now(), 'updated_at' => now(),
            ]);
            // PENDING holds each line immediately, including against subsequent lines of this submission.
            foreach ($data['items'] as $line) {
                foreach ($this->lots->allocate($holder->id, $line, $at) as $part) {
                    DB::table('field_allocations')->insert(['report_id' => $id] + $part);
                }
            }
            if (filled($data['old_serial'] ?? null)) {
                $this->recover($id, $data);
            }
            $report = DB::table('field_reports')->find($id);
            if (! $none && $report->kind !== 'OTHER') {
                $this->post($report);
                $report->status = 'POSTED';
                DB::table('field_reports')->where('id', $id)->update(['status' => $report->status]);
            }

            return $report;
        }, 3);
    }

    private function replay(object $existing, object $account, array $data): object
    {
        $original = json_decode($existing->payload, true, flags: JSON_THROW_ON_ERROR);
        $mirror = $existing->field_account_id !== $account->id
            && in_array($existing->kind, ['PSB', 'MTC'], true) && $account->source !== $existing->kind;
        if ($mirror && $existing->action_id === $data['action_id'] && $original['items'] === $data['items'] && $existing->status === 'POSTED'
            && $data['kind'] !== 'OTHER' && empty($data['without_material'])) {
            $mirrorData = ['report_id' => $existing->id, 'account_id' => $account->id, 'reference' => $data['reference'], 'evidence' => $data['evidence']];
            $previous = DB::table('field_logs')->where('action', 'report.mirror')->where('details->report_id', $existing->id)
                ->where('details->account_id', $account->id)->first();
            if ($previous && json_decode($previous->details, true, flags: JSON_THROW_ON_ERROR) != $mirrorData) {
                throw ValidationException::withMessages(['action_id' => 'Referensi atau bukti tindakan sudah tercatat dan tidak boleh diganti.']);
            }
            if (filled($data['old_serial'] ?? null)) {
                $old = DB::table('field_recoveries')->where('report_id', $existing->id)->value('serial_number');
                if (! $old && $account->source === 'MTC') {
                    FieldAudit::assertOpen($existing->technician_id, $existing->occurred_at);
                    $this->recover($existing->id, $data);
                } elseif ($old !== $data['old_serial']) {
                    throw ValidationException::withMessages(['old_serial' => 'Nomor seri tarikan tidak cocok.']);
                }
            }
            if (! $previous) {
                DB::table('field_logs')->insert(['action' => 'report.mirror', 'details' => json_encode($mirrorData, JSON_THROW_ON_ERROR), 'created_at' => now()]);
            }
        } elseif ($existing->field_account_id !== $account->id || $existing->action_id !== $data['action_id'] || $original != $data) {
            throw ValidationException::withMessages(['action_id' => 'ID tindakan sudah dipakai untuk laporan yang berbeda.']);
        }

        return $existing;
    }

    private function recover(int $reportId, array $data): void
    {
        $serialIds = array_filter(array_column($data['items'], 'product_serial_id'));
        $old = trim($data['old_serial']);
        if ($data['kind'] !== 'MTC' || ! $serialIds || ProductSerial::whereKey($serialIds)->where('serial_number', $old)->exists()
            || DB::table('field_recoveries')->where('serial_number', $old)->where('status', 'PENDING')->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['old_serial' => 'Periksa nomor seri tarikan dan perangkat pengganti pada tiket MTC.']);
        }
        $known = ProductSerial::where('serial_number', $old)->lockForUpdate()->get();
        foreach ($known as $serial) {
            if ($serial->status !== SerialStatus::ISSUED || DB::table('field_entries')->where('product_serial_id', $serial->id)->lockForUpdate()->get()->sum('qty') > 0) {
                throw ValidationException::withMessages(['old_serial' => 'Perangkat tarikan tidak boleh berasal dari stok gudang atau bawaan teknisi.']);
            }
        }
        DB::table('field_recoveries')->insert(['report_id' => $reportId, 'serial_number' => $old, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function review(int $reportId, User $actor, bool $approve, string $reason): void
    {
        abort_unless($actor->isSuperAdmin() || $actor->role === 'auditor', 403);
        Validator::make(compact('reason'), ['reason' => 'required|string|max:2000'])->validate();
        DB::transaction(function () use ($reportId, $actor, $approve, $reason) {
            $technicianId = DB::table('field_reports')->where('id', $reportId)->firstOrFail()->technician_id;
            $holder = DB::table('field_technicians')->lockForUpdate()->where('id', $technicianId)->firstOrFail();
            abort_if($holder->user_id === $actor->id, 403);
            $report = DB::table('field_reports')->lockForUpdate()->where('id', $reportId)->firstOrFail();
            if ($report->kind !== 'OTHER' || $report->status !== 'PENDING') {
                throw ValidationException::withMessages(['report' => 'Laporan ini tidak menunggu verifikasi.']);
            }
            FieldAudit::assertOpen($holder->id, $report->occurred_at);
            if ($approve) {
                $this->post($report, $actor->id);
            }
            DB::table('field_reports')->where('id', $reportId)->update([
                'status' => $approve ? 'POSTED' : 'REJECTED', 'reviewed_by' => $actor->id,
                'reason' => $reason, 'updated_at' => now(),
            ]);
        }, 3);
    }

    private function post(object $report, ?int $reviewer = null): void
    {
        $lines = DB::table('field_allocations')->where('report_id', $report->id)->orderBy('id')->lockForUpdate()->get();
        $units = array_column(json_decode($report->payload, true, flags: JSON_THROW_ON_ERROR)['items'], 'unit_id', 'product_id');
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Belum ada alokasi barang untuk laporan ini.']);
        }
        foreach ($lines as $line) {
            if ($reviewer) {
                $this->lots->allocate($report->technician_id, ['unit_id' => $units[$line->product_id]] + (array) $line, Carbon::parse($report->occurred_at), $report->id);
            }
            DB::table('field_entries')->insert([
                'technician_id' => $report->technician_id, 'product_id' => $line->product_id,
                'stock_out_item_id' => $line->stock_out_item_id, 'product_serial_id' => $line->product_serial_id,
                'kind' => 'USE', 'qty' => -$line->qty, 'report_id' => $report->id,
                'reference' => $report->reference, 'evidence' => $report->evidence, 'actor_id' => $reviewer, 'created_at' => now(),
            ]);
        }
    }
}
