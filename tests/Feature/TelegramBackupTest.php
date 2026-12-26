<?php

namespace Tests\Feature;

use App\Models\TelegramSetting;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class TelegramBackupTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--database' => 'mariadb']);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        parent::tearDown();
    }

    private function backupFile(string $contents): string
    {
        return $this->files[] = tap(tempnam(sys_get_temp_dir(), 'bak'), fn (string $path) => file_put_contents($path, $contents));
    }

    private function configureBot(): void
    {
        $setting = new TelegramSetting;
        $setting->forceFill(['id' => 1, 'bot_token' => '123:token_test', 'chat_id' => '-100123', 'enabled' => false])->save();
    }

    public function test_every_part_is_uploaded_to_the_chosen_chat(): void
    {
        $this->configureBot();
        Http::fake(['api.telegram.org/bot123:token_test/sendDocument' => Http::response(['ok' => true])]);

        $this->artisan('telegram:send-backup', [
            'files' => [$this->backupFile('isi-satu'), $this->backupFile('isi-dua')], '--chat' => '987654',
        ])->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSentInOrder([
            fn (Request $request) => str_contains($request->body(), 'isi-satu') && str_contains($request->body(), 'bagian 1 dari 2')
                && str_contains($request->body(), '987654'),
            fn (Request $request) => str_contains($request->body(), 'isi-dua') && str_contains($request->body(), 'bagian 2 dari 2'),
        ]);
    }

    public function test_upload_is_retried_with_the_whole_file_after_a_connection_failure(): void
    {
        $this->configureBot();
        $attempts = 0;
        Http::fake(function (Request $request) use (&$attempts) {
            if (++$attempts === 1) {
                throw new ConnectionException('https://api.telegram.org/bot123:token_test/sendDocument');
            }
            $this->assertStringContainsString('isi-backup', $request->body());
            $this->assertStringContainsString('-100123', $request->body());

            return Http::response(['ok' => true]);
        });

        $this->artisan('telegram:send-backup', ['files' => [$this->backupFile('isi-backup')]])->assertSuccessful();

        $this->assertSame(2, $attempts);
        Sleep::assertSlept(fn (CarbonInterval $duration) => (int) $duration->totalSeconds === 5);
    }

    public function test_rejected_upload_fails_without_revealing_the_token(): void
    {
        $this->configureBot();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 403)]);

        $this->artisan('telegram:send-backup', ['files' => [$this->backupFile('isi')]])
            ->expectsOutputToContain('Bot tidak diizinkan')
            ->doesntExpectOutputToContain('token_test')
            ->assertFailed();
    }

    public function test_failure_alert_is_sent_as_a_message(): void
    {
        $this->configureBot();
        Http::fake(['api.telegram.org/bot123:token_test/sendMessage' => Http::response(['ok' => true])]);

        $this->artisan('telegram:send-backup', ['--failed' => true])->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request['chat_id'] === '-100123' && str_contains($request['text'], 'gagal'));
    }

    public function test_unconfigured_bot_and_missing_files_fail(): void
    {
        $this->artisan('telegram:send-backup', ['files' => [$this->backupFile('isi')]])->assertFailed();

        $this->configureBot();
        $this->artisan('telegram:send-backup')->assertFailed();
        Http::assertNothingSent();
    }
}
