<?php

namespace App\Services;

use App\Enums\SerialStatus;
use App\Models\Product;
use App\Models\ProductSerial;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FieldLots
{
    /** The caller holds the technician lock. Quantities are counted in hundredths of the product's unit. */
    public function allocate(int $technicianId, array $line, CarbonInterface $at, ?int $excludeReport = null, bool $receivingReturn = false): array
    {
        $product = Product::lockForUpdate()->findOrFail($line['product_id']);
        $serialId = $line['product_serial_id'] ?? null;
        $needed = (int) round($line['qty'] * 100);
        if ((int) $line['unit_id'] !== (int) $product->unit_id || $needed <= 0) {
            throw ValidationException::withMessages(['items' => 'Jumlah atau satuan barang tidak sesuai.']);
        }
        if ($product->has_serial_number !== ($serialId !== null) || ($serialId !== null && ($needed !== 100 || ! ProductSerial::whereKey($serialId)
            ->where('product_id', $product->id)->where('status', SerialStatus::ISSUED)->lockForUpdate()->first()))) {
            throw ValidationException::withMessages(['items' => 'Gunakan satu nomor seri yang sah per unit perangkat.']);
        }

        $entries = DB::table('field_entries')->where('technician_id', $technicianId)
            ->where('product_id', $product->id)->where('product_serial_id', $serialId)
            ->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();
        $held = DB::table('field_allocations as a')->join('field_reports as r', 'a.report_id', '=', 'r.id')
            ->where('r.technician_id', $technicianId)->where('r.status', 'PENDING')
            ->where('a.product_id', $product->id)->where('a.product_serial_id', $serialId)
            ->when($excludeReport, fn ($query) => $query->where('r.id', '!=', $excludeReport))
            ->lockForUpdate()->get(['a.stock_out_item_id', 'a.qty']);

        $lots = [];
        $total = 0;
        foreach ($entries as $entry) {
            $key = $entry->stock_out_item_id ?? 0;
            $qty = (int) round($entry->qty * 100);
            $total += $qty;
            // Late reports may not draw on a later handover; later spending still counts.
            if ($qty < 0 || $entry->created_at <= $at->toDateTimeString()) {
                $lots[$key] = ($lots[$key] ?? 0) + $qty;
            }
        }
        if (! $receivingReturn) {
            $notices = DB::table('field_return_notices')->whereIn('stock_out_item_id', array_keys($lots))
                ->where('product_serial_id', $serialId)->whereNull('entry_id')->whereNull('cancelled_at')
                ->lockForUpdate()->get(['stock_out_item_id', 'qty']);
            $held = $held->concat($notices);
        }
        foreach ($held as $hold) {
            $key = $hold->stock_out_item_id ?? 0;
            $qty = (int) round($hold->qty * 100);
            $lots[$key] = ($lots[$key] ?? 0) - $qty;
            $total -= $qty;
        }

        $parts = [];
        foreach ($lots as $key => $available) {
            if (! $key || $available <= 0 || $total < $needed || (isset($line['stock_out_item_id']) && $key !== (int) $line['stock_out_item_id'])) {
                continue;
            }
            $take = min($available, $needed);
            $parts[] = [
                'stock_out_item_id' => $key, 'product_id' => $product->id,
                'product_serial_id' => $serialId, 'qty' => $take / 100,
            ];
            $needed -= $take;
            if ($needed === 0) {
                return $parts;
            }
        }

        throw ValidationException::withMessages(['items' => "Sisa {$product->name} tidak cukup, sedang ditahan, atau bukan milik teknisi ini. Periksa bukti keluar dan nomor seri."]);
    }
}
