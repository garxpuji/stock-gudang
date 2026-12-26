<?php

namespace App\Models;

use App\Jobs\SyncProductsToGoogleSheet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class GoogleSheetSetting extends Model
{
    /** Changes made close together are sent as one update. */
    private const DELAY_SECONDS = 60;

    protected $fillable = ['spreadsheet_id', 'enabled', 'status', 'error', 'synced_rows', 'synced_at'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'synced_at' => 'datetime'];
    }

    public static function current(): self
    {
        return static::find(1) ?? new static;
    }

    /** Queue a refresh of the whole sheet once the surrounding transaction is committed. */
    public static function requestSync(bool $immediately = false): void
    {
        DB::afterCommit(function () use ($immediately) {
            try {
                if (! static::whereKey(1)->where('enabled', true)->update(['status' => 'queued'])) {
                    return;
                }
                SyncProductsToGoogleSheet::dispatch()->delay($immediately ? 0 : self::DELAY_SECONDS);
            } catch (Throwable $e) {
                // The sheet is only a copy. A queue problem must not fail the warehouse transaction.
                Log::error('google_sheets.queue_failed', ['exception' => $e::class]);
            }
        });
    }

    public function url(): ?string
    {
        return $this->spreadsheet_id ? "https://docs.google.com/spreadsheets/d/{$this->spreadsheet_id}/edit" : null;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'synced' => 'Berhasil',
            'failed' => 'Gagal',
            'retrying' => 'Mencoba ulang',
            'queued' => 'Dalam antrean',
            default => 'Belum pernah',
        };
    }
}
