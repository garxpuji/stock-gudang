<?php

namespace App\Jobs;

use App\Models\TelegramNotificationLog;
use App\Models\TelegramSetting;
use App\Services\TelegramBot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class SendTelegramNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [15, 60, 180];

    public int $timeout = 30;

    public function __construct(public int $logId) {}

    public function handle(TelegramBot $bot): void
    {
        $claimed = TelegramNotificationLog::whereKey($this->logId)
            ->where(function ($query) {
                $query->whereIn('status', ['queued', 'retrying'])
                    ->orWhere(fn ($q) => $q->where('status', 'sending')->where('updated_at', '<', now()->subMinute()));
            })->update(['status' => 'sending']);
        if (! $claimed) {
            return;
        }

        $log = TelegramNotificationLog::findOrFail($this->logId);
        $log->increment('attempts');
        $setting = TelegramSetting::current();
        if (! $setting->enabled || $setting->chat_id !== $log->chat_id) {
            $log->update(['status' => 'skipped', 'error' => 'Bot dinonaktifkan atau grup berubah.']);

            return;
        }

        try {
            $bot->send($setting, $log->event);
            $log->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        } catch (Throwable $e) {
            $log->update([
                'status' => 'retrying',
                'error' => $e::class === RuntimeException::class ? $e->getMessage() : 'Pengiriman gagal.',
            ]);
            throw new RuntimeException('Notifikasi Telegram gagal dikirim.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        TelegramNotificationLog::whereKey($this->logId)->whereNotIn('status', ['sent', 'skipped'])
            ->update(['status' => 'failed']);
    }
}
