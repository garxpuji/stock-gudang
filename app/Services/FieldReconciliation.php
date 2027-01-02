<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class FieldReconciliation
{
    public function register(object $account, array $data): object
    {
        return DB::transaction(function () use ($account, $data) {
            DB::table('field_technicians')->where('id', $account->technician_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $key = ['field_account_id' => $account->id, 'action_id' => $data['action_id']];
            $job = DB::table('field_jobs')->where($key)->lockForUpdate()->first();
            if ($job) {
                abort_if($job->reference !== $data['reference'] || $job->occurred_at !== $data['occurred_at'], 409, 'ID tindakan sudah dipakai.');
            } else {
                FieldAudit::assertOpen($account->technician_id, $data['occurred_at']);
                DB::table('field_jobs')->insert($key + [
                    'technician_id' => $account->technician_id, 'reference' => $data['reference'],
                    'occurred_at' => $data['occurred_at'], 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->matchJobs($account->technician_id);

            return DB::table('field_jobs')->where($key)->firstOrFail();
        }, 3);
    }

    public function matchJobs(?int $technicianId = null): int
    {
        $matched = 0;
        $pairs = DB::table('field_jobs as j')->join('field_reports as r', function ($join) {
            $join->on('r.technician_id', 'j.technician_id')->on('r.action_id', 'j.action_id');
        })->whereNull('j.report_id')->whereIn('r.status', ['POSTED', 'NONE'])
            ->when($technicianId, fn ($query) => $query->where('j.technician_id', $technicianId))
            ->select('j.id', 'r.id as report_id', 'j.action_id', 'r.action_id as reported_action', 'j.field_account_id',
                'r.field_account_id as reporter_id', 'j.reference', 'r.reference as reported_reference');
        foreach ($pairs->lazyById(200, 'j.id', 'id') as $pair) {
            if ($pair->action_id !== $pair->reported_action) {
                continue;
            }
            $reference = $pair->reported_reference;
            if ($pair->field_account_id !== $pair->reporter_id) {
                $mirror = DB::table('field_logs')->where('action', 'report.mirror')
                    ->where('details->report_id', $pair->report_id)->where('details->account_id', $pair->field_account_id)->value('details');
                $reference = $mirror ? json_decode($mirror, true, flags: JSON_THROW_ON_ERROR)['reference'] : null;
            }
            if ($pair->reference === $reference) {
                $matched += DB::table('field_jobs')->where('id', $pair->id)->whereNull('report_id')
                    ->update(['report_id' => $pair->report_id, 'updated_at' => now()]);
            }
        }

        return $matched;
    }

    public function proposeReturn(object $account, array $data): int
    {
        return DB::transaction(function () use ($account, $data) {
            DB::table('field_technicians')->where('id', $account->technician_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $key = ['field_account_id' => $account->id, 'event_id' => $data['event_id']];
            $existing = DB::table('field_return_notices')->where($key)->lockForUpdate()->first();
            $source = ['stock_out_item_id' => $data['stock_out_item_id'], 'product_serial_id' => $data['product_serial_id'] ?? null];
            if ($existing) {
                abort_if($existing->event_id !== $data['event_id'] || $existing->stock_out_item_id != $source['stock_out_item_id'] || $existing->product_serial_id != $source['product_serial_id']
                    || $existing->condition !== $data['condition'] || (float) $existing->qty !== (float) $data['qty'], 409, 'ID retur sudah dipakai.');

                abort_if($existing->cancelled_at !== null, 409, 'Retur ini sudah dibatalkan. Gunakan ID baru.');

                return $existing->id;
            }
            $entries = DB::table('field_entries')->where('technician_id', $account->technician_id)->where($source)->lockForUpdate()->get();
            $pending = DB::table('field_return_notices')->where($source)->whereNull('entry_id')->whereNull('cancelled_at')->lockForUpdate()->get()->sum('qty');
            $reserved = DB::table('field_allocations')->where($source)->whereIn('report_id', DB::table('field_reports')->where('status', 'PENDING')->select('id'))->lockForUpdate()->get()->sum('qty');
            abort_if(round($entries->sum('qty') - $pending - $reserved, 2) < (float) $data['qty']
                || ($source['product_serial_id'] && (float) $data['qty'] !== 1.0), 422, 'Periksa sisa barang dan pengajuan retur sebelumnya.');

            return DB::table('field_return_notices')->insertGetId($key + $source + [
                'qty' => $data['qty'], 'condition' => $data['condition'], 'after_entry_id' => $entries->max('id'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function cancelReturn(object $account, string $eventId, string $reason): void
    {
        DB::transaction(function () use ($account, $eventId, $reason) {
            DB::table('field_technicians')->where('id', $account->technician_id)->lockForUpdate()->firstOrFail();
            $notice = DB::table('field_return_notices')->where('field_account_id', $account->id)
                ->where('event_id', $eventId)->lockForUpdate()->firstOrFail();
            abort_if($notice->event_id !== $eventId, 404);
            abort_if($notice->entry_id !== null, 409, 'Gudang sudah menerima barang.');
            if ($notice->cancelled_at !== null) {
                abort_if($notice->cancel_reason !== $reason, 409, 'Pembatalan sudah tercatat.');

                return;
            }
            DB::table('field_return_notices')->where('id', $notice->id)->update([
                'cancelled_at' => now(), 'cancel_reason' => $reason, 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function matchReturns(int $technicianId): void
    {
        $pending = DB::table('field_return_notices as n')->join('field_accounts as a', 'a.id', 'n.field_account_id')
            ->where('a.technician_id', $technicianId)->whereNull('n.entry_id')->whereNull('n.cancelled_at')->orderBy('n.id')->lockForUpdate()->get(['n.*']);
        foreach ($pending as $notice) {
            $entry = DB::table('field_entries')->where('technician_id', $technicianId)->where('kind', 'RETURN')
                ->where('stock_out_item_id', $notice->stock_out_item_id)->where('product_serial_id', $notice->product_serial_id)
                ->where('id', '>', $notice->after_entry_id)->where('qty', -$notice->qty)
                ->whereNotIn('id', DB::table('field_return_notices')->whereNotNull('entry_id')->select('entry_id'))
                ->orderBy('id')->lockForUpdate()->first();
            if ($entry) {
                DB::table('field_return_notices')->where('id', $notice->id)->update(['entry_id' => $entry->id, 'updated_at' => now()]);
            }
        }
    }
}
