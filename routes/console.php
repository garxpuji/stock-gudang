<?php

use App\Enums\SerialStatus;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('stock:check-serials', function (): int {
    $mismatches = 0;
    $products = Product::where('has_serial_number', true)->withCount([
        'availableSerials',
        'serials as damaged_serials_count' => fn (Builder $query) => $query->where('status', SerialStatus::DAMAGED),
        'damagedGoods as pending_damage_count' => fn (Builder $query) => $query->pending(),
    ])->lazyById();

    foreach ($products as $product) {
        if (
            (float) $product->stock === (float) $product->available_serials_count
            && (float) $product->damaged_stock === (float) $product->damaged_serials_count
            && $product->damaged_serials_count === $product->pending_damage_count
        ) {
            continue;
        }

        $mismatches++;
        $this->warn("{$product->sku} | aktif {$product->stock} ({$product->available_serials_count} nomor seri) | karantina {$product->damaged_stock} ({$product->damaged_serials_count} nomor seri, {$product->pending_damage_count} laporan terbuka)");
    }

    $this->info("{$mismatches} SKU berseri memerlukan pemeriksaan stok fisik.");

    return $mismatches === 0 ? 0 : 1;
})->purpose('Periksa kesesuaian saldo barang berseri dan laporan karantina');
