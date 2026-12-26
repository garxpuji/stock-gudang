@extends('layouts.app')
@section('title', 'Integrasi Google Sheets')
@section('content')
<div class="max-w-5xl mx-auto space-y-5 text-sm text-slate-800">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Integrasi Google Sheets</h1>
        <p class="text-slate-600 mt-1">Data stok barang dan peralatan teknisi dikirim ke spreadsheet setiap kali berubah, biasanya dalam 1–2 menit.</p>
    </header>
    <div class="grid md:grid-cols-5 gap-5 items-start">
        <form class="request-card md:col-span-3 space-y-4" method="POST" action="{{ route('google-sheets.update') }}">
            @csrf
            @method('PUT')
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-bold text-base">Spreadsheet tujuan</h2>
                <span class="px-2 py-1 rounded-lg font-semibold text-xs {{ $setting->enabled ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ $setting->enabled ? 'Aktif' : 'Nonaktif' }}</span>
            </div>
            @if($accountEmail)
                <p class="rounded-xl bg-slate-50 p-3">Bagikan spreadsheet sebagai <strong>Editor</strong> ke<br><span class="font-mono text-xs break-all">{{ $accountEmail }}</span></p>
            @else
                <p class="rounded-xl bg-amber-50 p-3 text-amber-900">Kunci service account Google belum terpasang di server. Sinkron belum bisa berjalan.</p>
            @endif
            <div>
                <label for="spreadsheet" class="font-semibold block mb-1.5">Link Google Sheets</label>
                <input class="request-input" type="text" id="spreadsheet" name="spreadsheet" value="{{ old('spreadsheet', $setting->url()) }}" placeholder="https://docs.google.com/spreadsheets/d/…" maxlength="500" required>
                <p class="text-xs mt-1 text-slate-500">Data ditulis ke tab &ldquo;{{ \App\Services\GoogleSheets::PRODUCT_TAB }}&rdquo; (kolom A–L) dan &ldquo;{{ \App\Services\GoogleSheets::TOOL_TAB }}&rdquo; (kolom A–K). Isi kolom itu selalu ditimpa. Tab lain tidak disentuh.</p>
            </div>
            <label class="flex gap-2 items-center py-1"><input type="hidden" name="enabled" value="0"><input class="size-4 accent-emerald-700" type="checkbox" name="enabled" value="1" @checked(old('enabled', $setting->enabled))> Aktifkan sinkron otomatis</label>
            <div>
                <label for="current_password" class="font-semibold block mb-1.5">Kata sandi Superadmin Anda</label>
                <input class="request-input" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            </div>
            <button class="request-primary">Simpan pengaturan</button>
        </form>
        <div class="md:col-span-2 request-card space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-bold text-base">Sinkron terakhir</h2>
                <span class="text-xs font-semibold rounded-lg px-2 py-1 {{ match($setting->status) {
                    'synced' => 'bg-emerald-50 text-emerald-800', 'failed' => 'bg-rose-50 text-rose-800',
                    default => 'bg-slate-100 text-slate-700',
                } }}">{{ $setting->statusLabel() }}</span>
            </div>
            @if($setting->synced_at)
                <p>{{ $setting->synced_at->format('d/m/Y H:i:s') }} WIB · {{ $setting->synced_rows }} barang</p>
            @endif
            @if($setting->error)<p class="text-rose-700">{{ $setting->error }}</p>@endif
            <p class="text-xs text-slate-600">Perubahan data tetap dilakukan di aplikasi. Harga beli tidak dikirim. Jika status tetap dalam antrean, pastikan worker Laravel berjalan.</p>
            <form action="{{ route('google-sheets.sync') }}" method="POST">
                @csrf
                <button class="request-secondary w-full disabled:opacity-50" @disabled(!$setting->enabled)>Sinkronkan sekarang</button>
            </form>
            @if($setting->url())
                <a class="request-secondary w-full" href="{{ $setting->url() }}" target="_blank" rel="noopener noreferrer">Buka spreadsheet</a>
            @endif
        </div>
    </div>
</div>
@endsection
