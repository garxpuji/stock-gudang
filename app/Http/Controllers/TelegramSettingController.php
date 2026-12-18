<?php

namespace App\Http\Controllers;

use App\Models\TelegramNotificationLog;
use App\Models\TelegramSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class TelegramSettingController extends Controller
{
    public function edit(): View
    {
        $setting = TelegramSetting::current();
        $logs = TelegramNotificationLog::with('event.stockRequest')->latest('id')->paginate(10);

        return view('telegram.edit', compact('setting', 'logs'));
    }

    public function update(Request $request): RedirectResponse
    {
        $setting = TelegramSetting::current();
        $validator = Validator::make($request->only('bot_token', 'chat_id', 'enabled', 'current_password'), [
            'current_password' => ['required', 'string', 'current_password'],
            'bot_token' => [$setting->exists ? 'nullable' : 'required', 'string', 'max:200', 'regex:/^\d+:[A-Za-z0-9_-]+$/D'],
            'chat_id' => ['required', 'string', 'regex:/^-[1-9][0-9]{1,19}$/D'],
            'enabled' => 'sometimes|boolean',
        ], [
            'current_password.required' => 'Masukkan kata sandi Superadmin Anda untuk menyimpan pengaturan Telegram.',
            'current_password.current_password' => 'Kata sandi Superadmin yang Anda masukkan tidak sesuai.',
            'bot_token.required' => 'Masukkan token bot dari BotFather.',
            'bot_token.regex' => 'Format token bot tidak sesuai.',
            'chat_id.regex' => 'Gunakan ID numerik grup Telegram yang diawali tanda minus.',
        ]);
        if ($validator->fails()) {
            // Do not flash the bot token into session data.
            return back()->withErrors($validator)->withInput($request->only('chat_id', 'enabled'));
        }

        $setting->id = 1;
        if ($request->filled('bot_token')) {
            $setting->bot_token = $request->input('bot_token');
        }
        $setting->chat_id = $request->input('chat_id');
        $setting->enabled = $request->boolean('enabled');
        $setting->save();

        return back()->with('success', 'Pengaturan Telegram disimpan.');
    }

    public function test(): RedirectResponse
    {
        if (! TelegramSetting::current()->enabled) {
            return back()->with('error', 'Aktifkan bot terlebih dahulu.');
        }
        TelegramNotificationLog::enqueue();

        return back()->with('success', 'Pesan uji diajukan. Periksa status di riwayat pengiriman.');
    }

    public function retry(TelegramNotificationLog $log): RedirectResponse
    {
        $setting = TelegramSetting::current();
        if (! $setting->enabled || $setting->chat_id !== $log->chat_id) {
            return back()->with('error', 'Bot tidak aktif atau ID grup telah berubah.');
        }
        $claimed = TelegramNotificationLog::whereKey($log->id)->where('status', 'failed')
            ->update(['status' => 'queued', 'error' => null]);
        abort_unless($claimed, 409);
        $log->dispatchAfterCommit();

        return back()->with('success', 'Pengiriman ulang diajukan.');
    }
}
