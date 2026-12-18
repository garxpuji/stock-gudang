@extends('layouts.app')
@section('title', 'Integrasi Telegram')
@section('content')
<div class="max-w-5xl mx-auto space-y-5 text-sm text-slate-800">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Integrasi Telegram</h1>
        <p class="text-slate-600 mt-1">Bot mengirim kabar pengajuan, keputusan admin, pembatalan, dan serah terima ke grup gudang.</p>
    </header>
    <div class="grid md:grid-cols-5 gap-5 items-start">
        <form class="request-card md:col-span-3 space-y-4" method="POST" action="{{ route('telegram.update') }}">
            @csrf
            @method('PUT')
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-bold text-base">Bot dan grup tujuan</h2>
                <span class="px-2 py-1 rounded-lg font-semibold text-xs {{ $setting->enabled ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ $setting->enabled ? 'Aktif' : 'Nonaktif' }}</span>
            </div>
            <div>
                <label for="bot_token" class="font-semibold block mb-1.5">Token dari BotFather</label>
                <input class="request-input font-mono" type="password" id="bot_token" name="bot_token" autocomplete="new-password" @required(!$setting->exists) placeholder="{{ $setting->exists ? 'Kosongkan untuk memakai token tersimpan' : 'Token bot Telegram' }}">
                <p class="text-xs mt-1 text-slate-500">Token disimpan terenkripsi dan tidak ditampilkan kembali.</p>
            </div>
            <div>
                <label for="chat_id" class="font-semibold block mb-1.5">ID grup Telegram</label>
                <input type="text" required id="chat_id" name="chat_id" value="{{ old('chat_id', $setting->chat_id) }}" placeholder="-1001234567890" class="request-input font-mono">
                <p class="text-xs mt-1 text-slate-500">Gunakan angka negatif. Tambahkan bot ke grup internal dan izinkan bot mengirim pesan.</p>
            </div>
            <label class="flex gap-2 items-center py-1"><input type="hidden" name="enabled" value="0"><input class="size-4 accent-emerald-700" type="checkbox" name="enabled" value="1" @checked(old('enabled', $setting->enabled))> Aktifkan notifikasi grup</label>
            <div>
                <label for="current_password" class="font-semibold block mb-1.5">Kata sandi Superadmin Anda</label>
                <input class="request-input" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            </div>
            <button class="request-primary">Simpan pengaturan</button>
        </form>
        <div class="md:col-span-2 request-card space-y-4">
            <h2 class="font-bold text-base">Uji pengiriman</h2>
            <p>Pesan uji dikirim ke grup yang terakhir disimpan. Persetujuan tetap dilakukan setelah login di aplikasi.</p>
            @if($setting::appBaseUrl())
                <p class="break-all text-xs text-slate-600">Alamat tombol Buka Permintaan<br><strong>{{ $setting::appBaseUrl() }}</strong></p>
            @else
                <p class="text-xs bg-amber-50 rounded-xl p-3 text-amber-900">Tombol Buka Permintaan belum disertakan. Atur APP_URL ke alamat aplikasi yang bisa diakses dari ponsel tim.</p>
            @endif
            <p class="text-xs text-slate-600">Jika pesan tetap dalam antrean, pastikan worker Laravel berjalan. Muat ulang halaman untuk melihat status terbaru.</p>
            <form action="{{ route('telegram.test') }}" method="POST">
                @csrf
                <button class="request-secondary w-full disabled:opacity-50" @disabled(!$setting->enabled)>Kirim pesan uji ke grup</button>
            </form>
        </div>
    </div>
    <section class="request-card">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-4">
            <h2 class="font-bold text-base">Riwayat pengiriman</h2>
            <a class="text-emerald-800 font-semibold hover:underline" href="{{ route('telegram.edit') }}">Muat ulang</a>
        </div>
        @forelse($logs as $log)
            <div class="py-3 border-t border-slate-100 flex flex-wrap items-center gap-3 justify-between">
                <div>
                    @if($log->event)
                        <a class="text-emerald-800 font-semibold hover:underline" href="{{ route('stock-requests.show', $log->event->stock_request_id) }}">{{ $log->event->stockRequest->code }}</a>
                        · {{ $log->event->status->label() }}
                    @else
                        <strong>Pesan uji</strong>
                    @endif
                    <p class="text-xs text-slate-600 mt-1">{{ $log->created_at->format('d/m/Y H:i:s') }} WIB · {{ $log->attempts }} percobaan</p>
                    @if($log->error)<p class="text-xs text-rose-700 mt-1">{{ $log->error }}</p>@endif
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-xs font-semibold rounded-lg px-2 py-1 {{ match($log->status) {
                        'sent' => 'bg-emerald-50 text-emerald-800', 'failed' => 'bg-rose-50 text-rose-800',
                        default => 'bg-slate-100 text-slate-700',
                    } }}">{{ $log->statusLabel() }}</span>
                    @if($log->status === 'failed' && $setting->enabled && $setting->chat_id === $log->chat_id)
                        <form method="POST" action="{{ route('telegram.retry', $log) }}">@csrf<button class="request-secondary">Kirim ulang</button></form>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-slate-600 py-3">Belum ada riwayat pengiriman.</p>
        @endforelse
        {{ $logs->links() }}
    </section>
</div>
@endsection
