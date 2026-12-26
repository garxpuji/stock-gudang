<?php

namespace App\Jobs;

use App\Exceptions\GoogleSheetsException;
use App\Models\GoogleSheetSetting;
use App\Services\GoogleSheets;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Refreshes the product and technician tool tabs. */
class SyncProductsToGoogleSheet implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [30, 120, 600];

    public int $timeout = 60;

    /** Lets syncing resume if a queued job is lost before it starts. */
    public int $uniqueFor = 900;

    public function handle(GoogleSheets $sheets): void
    {
        $setting = GoogleSheetSetting::current();
        if (! $setting->enabled) {
            return;
        }

        try {
            $rows = $sheets->sync($setting->spreadsheet_id);
        } catch (GoogleSheetsException $e) {
            $this->record($setting->spreadsheet_id, ['status' => 'retrying', 'error' => $e->getMessage()]);
            if (! $e->retryable) {
                $this->fail($e);

                return;
            }
            throw $e;
        }

        $this->record($setting->spreadsheet_id, [
            'status' => 'synced', 'error' => null, 'synced_rows' => $rows, 'synced_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        GoogleSheetSetting::whereKey(1)->update([
            'status' => 'failed',
            'error' => $exception instanceof GoogleSheetsException ? $exception->getMessage() : 'Sinkron gagal. Periksa log aplikasi.',
        ]);
    }

    /**
     * Skip the result when the target sheet was changed while this job was running.
     *
     * @param  array<string, mixed>  $values
     */
    private function record(string $spreadsheetId, array $values): void
    {
        GoogleSheetSetting::whereKey(1)->where('spreadsheet_id', $spreadsheetId)->update($values);
    }
}
