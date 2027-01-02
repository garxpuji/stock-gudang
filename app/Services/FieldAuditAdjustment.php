<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FieldAuditAdjustment
{
    public function __construct(private readonly FieldLots $lots) {}

    /** The technician is locked; re-check the count and reservations at both proposal and approval. */
    public function parts(object $audit, ?int $originPeriod): array
    {
        $product = Product::lockForUpdate()->findOrFail($audit->product_id);
        $entries = DB::table('field_entries')->where('technician_id', $audit->technician_id)
            ->where('product_id', $product->id)->orderBy('id')->lockForUpdate()->get();
        if ($entries->max('id') !== $audit->last_entry_id || $product->unit->abbreviation !== $audit->unit) {
            throw ValidationException::withMessages(['audit' => 'Saldo atau satuan sudah berubah. Putuskan tanpa koreksi lalu hitung ulang.']);
        }
        $delta = (int) round(($audit->physical_qty - $audit->book_qty) * 100);
        $line = ['product_id' => $product->id, 'unit_id' => $product->unit_id];
        $parts = [];
        if ($product->has_serial_number) {
            $book = json_decode($audit->book_serials, true, flags: JSON_THROW_ON_ERROR);
            $actual = json_decode($audit->physical_serials, true, flags: JSON_THROW_ON_ERROR);
            $missing = array_diff($book, $actual);
            if ($delta >= 0 || count($missing) * 100 !== -$delta || array_diff($actual, $book)) {
                throw ValidationException::withMessages(['serials' => 'Periksa asal seri yang tidak cocok. Koreksi tidak boleh menambahkan atau menukar perangkat.']);
            }
            foreach ($missing as $sn) {
                $serial = DB::table('product_serials')->where('product_id', $product->id)->where('serial_number', $sn)->lockForUpdate()->firstOrFail();
                $parts[] = $this->lots->allocate($audit->technician_id, $line + ['qty' => 1, 'product_serial_id' => $serial->id], now())[0];
            }
        } elseif ($delta < 0) {
            $parts = $this->lots->allocate($audit->technician_id, $line + ['qty' => -$delta / 100], now());
        } else {
            // An excess can undo a previous deduction, never a posted job or a physical return.
            $remaining = $delta;
            foreach ($entries->where('kind', 'ADJUST')->groupBy('stock_out_item_id') as $out => $changes) {
                $restore = min($remaining, -(int) round($changes->sum('qty') * 100));
                if ($restore > 0) {
                    $parts[] = ['product_id' => $product->id, 'stock_out_item_id' => $out, 'product_serial_id' => null, 'qty' => $restore / 100];
                    $remaining -= $restore;
                }
            }
            if ($remaining || ! $parts) {
                throw ValidationException::withMessages(['proposal' => 'Kelebihan tidak memiliki koreksi pengurang yang dapat dibalik. Periksa transaksi asal.']);
            }
        }

        $closed = DB::table('field_periods')->where('technician_id', $audit->technician_id)->orderBy('closed_through')->lockForUpdate()->get();
        $sourcePeriods = [];
        foreach ($parts as $index => $part) {
            $out = $part['stock_out_item_id'];
            $source = $entries->where('stock_out_item_id', $out)->where('product_serial_id', $part['product_serial_id'])
                ->whereIn('kind', ['ISSUE', 'OPEN'])->first();
            if (! $out || ! $source || ! DB::table('stock_out_items as i')->join('stock_out_transactions as t', 't.id', 'i.stock_out_transaction_id')
                ->where('i.id', $out)->where('i.product_id', $product->id)->where('t.status', 'COMPLETED')->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['proposal' => 'Koreksi harus mengacu pada bukti keluar yang sah milik teknisi ini.']);
            }
            if (DB::table('field_return_notices')->where('stock_out_item_id', $out)->whereNull('entry_id')->whereNull('cancelled_at')->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['proposal' => 'Cocokkan pengajuan retur untuk bukti keluar ini dahulu.']);
            }
            $period = $closed->firstWhere('closed_through', '>=', substr($source->created_at, 0, 10));
            if ($period) {
                $sourcePeriods[$period->id] = $period->closed_through;
            }
            $parts[$index]['qty'] = $delta < 0 ? -$part['qty'] : $part['qty'];
        }

        if ($sourcePeriods && ! isset($sourcePeriods[$originPeriod])) {
            throw ValidationException::withMessages(['origin_period_id' => 'Pilih periode bukti keluar yang berakhir pada '.implode(' atau ', $sourcePeriods).'.']);
        }

        return $parts;
    }
}
