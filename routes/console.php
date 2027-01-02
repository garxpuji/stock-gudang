<?php

use App\Enums\SerialStatus;
use App\Models\Product;
use App\Models\TelegramSetting;
use App\Services\FieldReconciliation;
use App\Services\TelegramBot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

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

Artisan::command('telegram:send-backup {files?*} {--chat= : ID chat tujuan, bawaannya grup notifikasi} {--failed : Kirim peringatan bahwa backup gagal}', function (TelegramBot $bot): int {
    $setting = TelegramSetting::current();
    $chat = $this->option('chat') ?: $setting->chat_id;
    if (! $setting->bot_token || ! $chat) {
        $this->error('Bot Telegram belum diatur. Isi token dan ID grup di menu Integrasi Telegram.');

        return 1;
    }

    $attempt = fn (Closure $send) => retry([5000, 30000], $send, fn (int $attempt, Throwable $e) => $e instanceof RuntimeException);
    try {
        if ($this->option('failed')) {
            $attempt(fn () => $bot->sendText($setting, $chat, '⚠️ Backup Stock Gudang gagal. Periksa server sebelum data berubah lebih banyak.'));

            return 0;
        }

        $files = $this->argument('files');
        foreach ($files as $index => $file) {
            $part = count($files) > 1 ? ' · bagian '.($index + 1).' dari '.count($files) : '';
            $caption = '🔐 Backup Stock Gudang · '.now()->format('d/m/Y H:i').' WIB'.$part;
            $attempt(fn () => $bot->sendDocument($setting, $chat, $file, $caption));
        }
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info(count($files).' file backup terkirim ke Telegram.');

    return $files === [] ? 1 : 0;
})->purpose('Kirim file backup terenkripsi ke Telegram');

Artisan::command('field:reconcile', function (FieldReconciliation $reconciliation): void {
    $count = $reconciliation->matchJobs();
    $pending = DB::table('field_jobs')->whereNull('report_id')->count();
    $this->info("{$count} pekerjaan cocok. {$pending} pekerjaan masih menunggu laporan.");
})->purpose('Cocokkan pekerjaan lapangan dengan laporan final')->dailyAt('01:15')->withoutOverlapping();
