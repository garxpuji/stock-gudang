<?php

namespace App\Services;

use App\Enums\StockRequestStatus;
use App\Models\StockRequestLog;
use App\Models\TelegramSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TelegramBot
{
    public function send(TelegramSetting $setting, ?StockRequestLog $event): void
    {
        $payload = [
            'chat_id' => $setting->chat_id,
            'text' => $event ? $this->message($event) : '✅ Uji notifikasi gudang berhasil. Bot siap mengirim kabar permintaan barang.',
            'link_preview_options' => ['is_disabled' => true],
        ];
        if ($event && ($base = TelegramSetting::appBaseUrl())) {
            $payload['reply_markup'] = ['inline_keyboard' => [[[
                'text' => 'Buka Permintaan',
                'url' => $base.route('stock-requests.show', $event->stock_request_id, false),
            ]]]];
        }

        $this->call($setting, 'sendMessage', $payload, Http::timeout(10));
    }

    public function sendText(TelegramSetting $setting, string $chatId, string $text): void
    {
        $this->call($setting, 'sendMessage', ['chat_id' => $chatId, 'text' => $text], Http::timeout(10));
    }

    public function sendDocument(TelegramSetting $setting, string $chatId, string $path, string $caption): void
    {
        $file = @fopen($path, 'r') ?: throw new RuntimeException('File backup tidak bisa dibaca.');

        $this->call(
            $setting,
            'sendDocument',
            ['chat_id' => $chatId, 'caption' => $caption, 'disable_notification' => 'true'],
            Http::timeout(300)->attach('document', $file, basename($path)),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function call(TelegramSetting $setting, string $method, array $payload, PendingRequest $request): void
    {
        try {
            $response = $request->connectTimeout(4)->withoutRedirecting()
                ->post("https://api.telegram.org/bot{$setting->bot_token}/{$method}", $payload);
        } catch (Throwable) {
            // Transport exceptions contain the token-bearing URL. Never forward them to failed_jobs.
            throw new RuntimeException('Koneksi ke Telegram gagal. Periksa jaringan dan token bot.');
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException(match ($response->status()) {
                401, 404 => 'Token bot tidak valid.',
                403 => 'Bot tidak diizinkan mengirim pesan ke grup.',
                429 => 'Terlalu banyak pesan. Coba lagi nanti.',
                default => 'Telegram menolak pesan. Periksa ID grup, izin bot, dan APP_URL. HTTP '.$response->status(),
            });
        }
    }

    private function message(StockRequestLog $event): string
    {
        $request = $event->stockRequest->load('creator', 'items.product.unit');
        $title = match ($event->status) {
            StockRequestStatus::PENDING => '📦 Menunggu persetujuan admin',
            StockRequestStatus::APPROVED => '✅ Disetujui · Siap diserahkan',
            StockRequestStatus::REJECTED => '❌ Permintaan ditolak',
            StockRequestStatus::CANCELLED => '🚫 Pengambilan dibatalkan',
            StockRequestStatus::COMPLETED => '📤 Barang diserahkan',
            default => throw new RuntimeException('Status tidak dapat dikirim.'),
        };
        $lines = [
            $title,
            $request->code.' · '.$event->created_at->format('d/m/Y H:i').' WIB',
            'Pemohon — '.Str::squish($request->picked_up_by).' · '.Str::squish($request->recipient_department_or_team),
            'Keperluan — '.Str::squish($request->purpose),
            'SPK — '.($request->reference_ticket_no ? Str::squish($request->reference_ticket_no) : '—'),
            'Diajukan oleh '.Str::squish($request->creator?->name ?? $request->picked_up_by),
        ];
        if ($request->status !== $event->status) {
            array_unshift($lines, 'Riwayat permintaan · Status sekarang '.$request->status->label());
        }
        if ($event->status !== StockRequestStatus::PENDING) {
            $lines[] = 'Diproses oleh '.Str::squish($event->actor?->name ?? $request->picked_up_by);
        }
        if ($event->note) {
            $lines[] = ($event->status === StockRequestStatus::COMPLETED ? 'Bukti keluar — ' : 'Alasan — ').Str::squish($event->note);
        }
        $lines[] = '';
        foreach ($request->items as $item) {
            $lines[] = '• '.Str::squish($item->product->name).' × '.(float) $item->qty.' '.$item->product->unit->abbreviation;
        }

        return Str::limit(implode("\n", $lines), 3950, '… Lihat daftar lengkap di aplikasi.');
    }
}
