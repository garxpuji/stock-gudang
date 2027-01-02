<?php

namespace App\Services;

use App\Enums\RecipientType;
use App\Enums\StockRequestStatus as Status;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\TechnicianTeam;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PersonalRequests
{
    public function submit(int $accountId, string $eventId, array $data): StockRequest
    {
        $payload = Validator::make(['event_id' => $eventId] + $data, [
            'event_id' => 'required|string|max:255',
            'purpose' => 'required|string|max:255',
            'reference_ticket_no' => 'nullable|string|max:255',
            'items' => 'required|array|list|min:1|max:100',
            'items.*' => 'array:product_id,qty,unit_id',
            'items.*.product_id' => 'required|integer|distinct|min:1',
            'items.*.unit_id' => 'required|integer|min:1',
            'items.*.qty' => 'required|numeric|decimal:0,2|min:0.01|max:9999999999.99',
            'picked_up_by' => 'prohibited',
            'technician_id' => 'prohibited',
            'created_by' => 'prohibited',
            'field_account_id' => 'prohibited',
        ])->validate();
        $items = collect($payload['items'])->map(fn ($item) => [
            'product_id' => (int) $item['product_id'],
            'unit_id' => (int) $item['unit_id'],
            'qty' => number_format($item['qty'], 2, '.', ''),
        ])->sortBy('product_id')->values()->all();
        $hash = hash('sha256', json_encode([$accountId, $payload['purpose'], $payload['reference_ticket_no'] ?? null, $items], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($accountId, $eventId, $payload, $items, $hash) {
            [$account, $person] = $this->identity($accountId);
            $key = hash('sha256', json_encode([$account->source, $account->instance, $eventId], JSON_THROW_ON_ERROR));
            $existing = StockRequest::where('field_event_key', $key)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->field_payload_hash === $hash && $existing->technician_id === $person->id, 409, 'ID pengajuan sudah dipakai untuk data lain.');

                return $existing;
            }

            $this->checkItems($person->id, $items);
            $team = $person->technician_team_id ? TechnicianTeam::findOrFail($person->technician_team_id) : null;
            $department = $team?->name ?? 'Teknisi individual';
            if (mb_strlen($person->name.' ('.$department.')') > 255) {
                throw ValidationException::withMessages(['account' => 'Gabungan nama dan tim terlalu panjang untuk bukti pengeluaran.']);
            }

            $request = new StockRequest;
            $request->forceFill([
                'code' => TransactionCodeGenerator::next('REQ-'.now()->format('Ym').'-', 'stock_requests', 'code'),
                'status' => Status::PENDING,
                'submitted_at' => now(),
                'recipient_type' => RecipientType::TEKNISI,
                'technician_id' => $person->id,
                'technician_code' => $person->code,
                'requester_user_id' => $person->user_id,
                'field_account_id' => $account->id,
                'field_event_id' => $eventId,
                'field_event_key' => $key,
                'field_payload_hash' => $hash,
                'technician_team_id' => $person->technician_team_id,
                'picked_up_by' => $person->name,
                'recipient_department_or_team' => $department,
                'recipient_phone' => $team?->phone,
                'purpose' => $payload['purpose'],
                'reference_ticket_no' => $payload['reference_ticket_no'] ?? null,
            ]);
            try {
                $request->save();
            } catch (UniqueConstraintViolationException $e) {
                if (! StockRequest::where('field_event_key', $key)->lockForUpdate()->first()) {
                    throw $e;
                }
                abort(409, 'ID pengajuan sudah dipakai untuk data lain.');
            }
            $request->items()->createMany($items);
            $request->record(null);

            return $request;
        }, 3);
    }

    public function recheck(StockRequest $request, int $reviewerId, ?string $technicianCode = null): void
    {
        [, $person] = $this->identity($request->field_account_id);
        abort_unless($request->technician_id === $person->id && $request->recipient_type === RecipientType::TEKNISI, 403);
        abort_if($reviewerId === $request->requester_user_id || $reviewerId === $person->user_id, 403);
        if ($request->status === Status::APPROVED && ($technicianCode !== $person->code || $technicianCode !== $request->technician_code)) {
            throw ValidationException::withMessages(['technician_code' => 'Kode tidak cocok. Barang hanya bisa diserahkan kepada pemohon.']);
        }
        $this->checkItems($person->id, $request->items->toArray(), $request->id);
    }

    private function identity(int $accountId): array
    {
        $account = DB::table('field_accounts')->where('id', $accountId)->lockForUpdate()->first();
        abort_unless($account, 403);
        $person = DB::table('field_technicians')->where('id', $account->technician_id)->where('is_active', true)->lockForUpdate()->first();
        abort_unless($person, 403, 'Teknisi tidak aktif.');
        $now = now();
        $mappings = DB::table('field_accounts')->where('source', $account->source)->where('instance', $account->instance)
            ->where('external_id', $account->external_id)->where('valid_from', '<=', $now)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))
            ->lockForUpdate()->get()->filter(fn ($row) => $row->source === $account->source && $row->instance === $account->instance && $row->external_id === $account->external_id)->pluck('id');
        abort_unless($mappings->count() === 1 && $mappings->first() === $accountId, 403, 'Pemetaan akun teknisi tidak aktif atau ambigu.');

        return [$account, $person];
    }

    private function checkItems(int $technicianId, array $items, ?int $requestId = null): void
    {
        $ids = array_column($items, 'product_id');
        $products = Product::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $groups = DB::table('field_group_products')->whereIn('product_id', $ids)->orderBy('product_id')
            ->lockForUpdate()->pluck('group_id', 'product_id');
        if (! $items || count($items) !== $groups->count()) {
            throw ValidationException::withMessages(['items' => 'Pilih barang yang sudah memiliki batas pribadi.']);
        }
        $quotas = collect($this->summarize($technicianId, $groups->unique()->all(), $requestId))->keyBy('group_id');
        $requested = [];
        foreach ($items as $item) {
            $product = $products->get($item['product_id']);
            $groupId = $groups[$item['product_id']];
            $quota = $quotas[$groupId];
            if ($product->unit_id !== $item['unit_id'] || $quota['unit_id'] !== $item['unit_id']) {
                throw ValidationException::withMessages(['items' => "Satuan {$product->sku} harus sesuai dengan satuan baku kelompok."]);
            }
            $qty = (float) $item['qty'];
            if ($product->has_serial_number && floor($qty) !== $qty) {
                throw ValidationException::withMessages(['items' => "Jumlah {$product->sku} harus bilangan bulat."]);
            }
            if (! $requestId && $qty > $product->available_stock) {
                throw ValidationException::withMessages(['items' => "Stok {$product->sku} yang tersedia tidak cukup."]);
            }
            $requested[$groupId] = ($requested[$groupId] ?? 0) + (int) round($qty * 100);
            if ($requested[$groupId] > (int) round($quota['available_qty'] * 100)) {
                throw ValidationException::withMessages(['items' => "Jumlah melebihi sisa jatah {$quota['code']}: {$quota['available_qty']} {$quota['unit']}."]);
            }
        }
    }

    public function quota(int $technicianId): array
    {
        return DB::transaction(fn () => $this->summarize($technicianId));
    }

    private function summarize(int $technicianId, ?array $groupIds = null, ?int $exceptRequestId = null): array
    {
        $groups = DB::table('field_groups as g')->join('units as u', 'u.id', 'g.unit_id')
            ->when($groupIds, fn ($q) => $q->whereIn('g.id', $groupIds)->lockForUpdate())
            ->orderBy('g.id')->get(['g.*', 'u.abbreviation as unit']);
        $products = DB::table('field_group_products')->when($groupIds, fn ($q) => $q->whereIn('group_id', $groupIds)->lockForUpdate())
            ->orderBy('product_id')->get()->groupBy('group_id');

        // Locking reads also see a concurrent commit that occurred while waiting on the technician lock.
        $balance = DB::table('field_entries as e')->join('field_group_products as p', 'p.product_id', 'e.product_id')
            ->where('e.technician_id', $technicianId)
            ->when($groupIds, fn ($q) => $q->whereIn('p.group_id', $groupIds)->lockForUpdate())
            ->groupBy('p.group_id')->selectRaw('p.group_id, SUM(e.qty) as total')->pluck('total', 'group_id');
        $active = DB::table('stock_requests as r')->join('stock_request_items as i', 'i.stock_request_id', 'r.id')
            ->join('field_group_products as p', 'p.product_id', 'i.product_id')
            ->where('r.technician_id', $technicianId)->whereIn('r.status', [Status::PENDING, Status::APPROVED])
            ->when($exceptRequestId, fn ($q) => $q->where('r.id', '!=', $exceptRequestId))
            ->when($groupIds, fn ($q) => $q->whereIn('p.group_id', $groupIds)->lockForUpdate())
            ->groupBy('p.group_id')->selectRaw('p.group_id, SUM(i.qty) as total')->pluck('total', 'group_id');

        return $groups->map(function ($group) use ($balance, $active, $products) {
            $held = round((float) ($balance[$group->id] ?? 0), 2);
            $pending = round((float) ($active[$group->id] ?? 0), 2);

            return [
                'group_id' => $group->id,
                'code' => $group->code,
                'unit_id' => $group->unit_id,
                'unit' => $group->unit,
                'product_ids' => $products->get($group->id, collect())->pluck('product_id')->all(),
                'limit_qty' => (float) $group->limit_qty,
                'balance_qty' => $held,
                'active_qty' => $pending,
                'available_qty' => max(0, round($group->limit_qty - $held - $pending, 2)),
            ];
        })->all();
    }
}
