<?php

namespace App\Services;

use App\Enums\RecipientType;
use App\Enums\SerialStatus;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ReturnTransaction;
use App\Models\StockOutItem;
use App\Models\TechnicianTeam;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FieldReturns
{
    public function __construct(private readonly FieldLots $lots) {}

    public static function names(): array
    {
        $names = DB::table('field_technicians')->whereIn('id', DB::table('field_entries')->where('kind', 'ISSUE')->select('technician_id'))->pluck('name');

        return $names->merge(TechnicianTeam::activeReturnerNames())->unique()->sort()->values()->all();
    }

    public function verify(array $data, RecipientType $type, CarbonInterface $date): ?int
    {
        $outboundId = $data['original_stock_out_id'] ?? null;
        $technicianId = $outboundId ? DB::table('field_entries as e')->join('stock_out_items as i', 'e.stock_out_item_id', '=', 'i.id')
            ->where('i.stock_out_transaction_id', $outboundId)->where('e.kind', 'ISSUE')->value('technician_id') : null;
        if (! $technicianId) {
            if (filled($data['technician_code'] ?? null) || ($type === RecipientType::TEKNISI
                && DB::table('field_group_products')->whereIn('product_id', array_column($data['items'], 'product_id'))->exists())) {
                throw ValidationException::withMessages(['original_stock_out_id' => 'Pilih bukti keluar untuk barang bawaan teknisi.']);
            }

            return null;
        }
        $holder = DB::table('field_technicians')->lockForUpdate()->where('id', $technicianId)->firstOrFail();
        if ($type !== RecipientType::TEKNISI || $holder->name !== trim($data['returned_by']) || $holder->code !== trim($data['technician_code'] ?? '')) {
            throw ValidationException::withMessages(['technician_code' => 'Cocokkan kode dan nama teknisi dengan pemegang barang pada bukti keluar.']);
        }
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['transaction_date' => 'Waktu penerimaan tidak boleh di masa mendatang.']);
        }
        if (str_contains(strtolower($data['return_category'] ?? ''), 'bongkaran')) {
            throw ValidationException::withMessages(['return_category' => 'Catat perangkat lama pelanggan melalui menu Barang Tarikan, bukan retur bawaan.']);
        }
        FieldAudit::assertOpen($technicianId, $date);

        return $technicianId;
    }

    public function prepare(?int $technicianId, ReturnTransaction $transaction, Product $product, ?ProductSerial $serial, float $qty): ?array
    {
        if (! $technicianId) {
            FieldLedger::assertNotTracked($serial);

            return null;
        }
        if ($qty !== round($qty, 2)) {
            throw ValidationException::withMessages(['items' => 'Gunakan maksimal dua angka desimal untuk jumlah barang.']);
        }
        if ($serial && (! $serial->exists || $serial->status !== SerialStatus::ISSUED)) {
            throw ValidationException::withMessages(['items' => 'Nomor seri tidak tercantum pada bukti keluar.']);
        }
        $sourceId = StockOutItem::where('stock_out_transaction_id', $transaction->original_stock_out_id)
            ->where('product_id', $product->id)
            ->when($serial, fn ($query) => $query->whereHas('serials', fn ($q) => $q->whereKey($serial->id)))
            ->value('id');
        if (! $sourceId) {
            throw ValidationException::withMessages(['items' => 'Barang tidak tercantum pada bukti keluar.']);
        }
        $parts = $this->lots->allocate($technicianId, [
            'product_id' => $product->id, 'unit_id' => $product->unit_id, 'stock_out_item_id' => $sourceId,
            'product_serial_id' => $serial?->id, 'qty' => $qty,
        ], $transaction->transaction_date, receivingReturn: true);
        $notices = DB::table('field_return_notices')->where('stock_out_item_id', $sourceId)
            ->where('product_serial_id', $serial?->id)->whereNull('entry_id')->whereNull('cancelled_at')->lockForUpdate()->get();
        if ($notices->isNotEmpty() && ! $notices->contains(fn ($notice) => (float) $notice->qty === $qty)) {
            throw ValidationException::withMessages(['items' => 'Jumlah belum cocok dengan pengajuan retur. Periksa jumlah atau minta teknisi membatalkan pengajuan yang keliru.']);
        }

        return [
            'technician_id' => $technicianId, 'kind' => 'RETURN', 'qty' => -$qty,
            'reference' => $transaction->transaction_code, 'actor_id' => $transaction->received_by_user_id,
            'created_at' => now(),
        ] + $parts[0];
    }
}
