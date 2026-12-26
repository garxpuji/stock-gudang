@extends('layouts.app')
@section('title', 'Kop & Penanda Tangan')
@section('content')
<div class="max-w-3xl mx-auto space-y-5 text-sm text-slate-800">
    <header>
        <h1 class="text-2xl font-bold tracking-tight">Kop & Penanda Tangan</h1>
        <p class="text-slate-600 mt-1">Dipakai pada cetakan surat jalan dan bukti retur, termasuk saat dokumen lama dicetak ulang.</p>
    </header>
    <form class="space-y-5" method="POST" action="{{ route('document-settings.update') }}">
        @csrf
        @method('PUT')
        <section class="request-card space-y-4">
            <h2 class="font-bold text-base">Kop surat</h2>
            <div>
                <label for="address" class="font-semibold block mb-1.5">Alamat <span class="text-rose-600">*</span></label>
                <input class="request-input" type="text" id="address" name="address" value="{{ old('address', $setting->address) }}" maxlength="255" required>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="phone" class="font-semibold block mb-1.5">Telepon</label>
                    <input class="request-input" type="text" id="phone" name="phone" value="{{ old('phone', $setting->phone) }}" maxlength="50">
                </div>
                <div>
                    <label for="email" class="font-semibold block mb-1.5">Email</label>
                    <input class="request-input" type="email" id="email" name="email" value="{{ old('email', $setting->email) }}" maxlength="255">
                </div>
            </div>
            <p class="text-xs text-slate-500">Telepon atau email yang dikosongkan tidak dicetak.</p>
        </section>
        <section class="request-card space-y-4">
            <h2 class="font-bold text-base">Penanda tangan &ldquo;Mengetahui&rdquo;</h2>
            @foreach(['stock_out' => 'Surat jalan', 'return' => 'Bukti retur'] as $document => $label)
                <fieldset class="grid sm:grid-cols-2 gap-4">
                    <legend class="font-semibold text-emerald-800 mb-2">{{ $label }}</legend>
                    <div>
                        <label for="{{ $document }}_signer_name" class="font-semibold block mb-1.5">Nama</label>
                        <input class="request-input" type="text" id="{{ $document }}_signer_name" name="{{ $document }}_signer_name" value="{{ old($document.'_signer_name', $setting->{$document.'_signer_name'}) }}" maxlength="100">
                    </div>
                    <div>
                        <label for="{{ $document }}_signer_title" class="font-semibold block mb-1.5">Jabatan</label>
                        <input class="request-input" type="text" id="{{ $document }}_signer_title" name="{{ $document }}_signer_title" value="{{ old($document.'_signer_title', $setting->{$document.'_signer_title'}) }}" maxlength="100">
                    </div>
                </fieldset>
            @endforeach
            <p class="text-xs text-slate-500">Kosongkan nama jika ingin menuliskannya dengan tangan.</p>
        </section>
        <div class="flex justify-end"><button class="request-primary">Simpan</button></div>
    </form>
</div>
@endsection
