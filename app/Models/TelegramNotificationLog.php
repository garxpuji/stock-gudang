<?php

namespace App\Models;

use App\Jobs\SendTelegramNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Throwable;

class TelegramNotificationLog extends Model
{
    protected $fillable = ['stock_request_log_id', 'chat_id', 'status', 'attempts', 'sent_at', 'error'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(StockRequestLog::class, 'stock_request_log_id');
    }

    public static function enqueue(?StockRequestLog $event = null): self
    {
        $setting = TelegramSetting::current();
        $log = self::create([
            'stock_request_log_id' => $event?->id,
            'chat_id' => $setting->chat_id,
            'status' => $setting->enabled ? 'queued' : 'skipped',
        ]);

        if ($setting->enabled) {
            $log->dispatchAfterCommit();
        }

        return $log;
    }

    public function dispatchAfterCommit(): void
    {
        DB::afterCommit(function () {
            try {
                Bus::dispatch(new SendTelegramNotification($this->id));
            } catch (Throwable) {
                // Queue transport errors must not undo or misreport the warehouse transaction.
                self::whereKey($this->id)->where('status', 'queued')->update([
                    'status' => 'failed', 'error' => 'Gagal memasukkan pesan ke antrean.',
                ]);
            }
        });
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'sent' => 'Terkirim',
            'failed' => 'Gagal',
            'skipped' => 'Dilewati',
            'sending' => 'Mengirim',
            'retrying' => 'Mencoba ulang',
            default => 'Dalam antrean',
        };
    }
}
