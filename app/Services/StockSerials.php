<?php

namespace App\Services;

use App\Enums\SerialStatus;
use App\Exceptions\InvalidSerialException;
use App\Models\Product;
use App\Models\ProductSerial;

class StockSerials
{
    /**
     * @param  list<SerialStatus>  $allowedStatuses
     */
    public static function forUnit(Product $product, float $qty, ?string $number, array $allowedStatuses, bool $allowNew = true): ?ProductSerial
    {
        $number = trim($number ?? '');
        if ($product->has_serial_number && ($qty !== 1.0 || $number === '')) {
            throw new InvalidSerialException("Catat satu unit dan satu nomor seri per baris untuk '{$product->name}'.");
        }

        if ($number === '') {
            return null;
        }

        $serial = $product->serials()->lockForUpdate()->firstOrNew(['serial_number' => $number]);
        if ($product->has_serial_number && ($serial->exists ? ! in_array($serial->status, $allowedStatuses, true) : ! $allowNew)) {
            $status = $serial->exists ? $serial->status->label() : 'belum terdaftar';

            throw new InvalidSerialException("Nomor seri '{$serial->serial_number}' berstatus {$status}. Periksa asal unit atau cocokkan melalui Stok Opname.");
        }

        return $serial;
    }
}
