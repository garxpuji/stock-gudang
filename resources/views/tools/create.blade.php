@extends('layouts.app')

@section('title', 'Daftarkan Peralatan Teknisi')

@section('content')
<div class="max-w-3xl space-y-5">

    <div class="pb-3 border-b border-slate-200">
        <a href="{{ route('tools.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-emerald-800 mb-2 py-1">
            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
            </svg>
            <span>Kembali ke Inventaris Peralatan</span>
        </a>
        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Daftarkan Peralatan Kerja</h1>
        <p class="text-sm text-slate-600 mt-0.5">Catat unit peralatan teknisi baru dan tentukan apakah disimpan di gudang atau langsung diserahkan ke tim.</p>
    </div>

    <form method="POST" action="{{ route('tools.store') }}" x-data="{ submitting: false, teamId: '{{ old('current_team_id', '') }}' }" @submit="submitting = true" class="bg-white p-5 sm:p-6 rounded-xl border border-slate-200 space-y-5">
        @csrf

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="asset_code" class="block text-xs font-bold text-slate-700 mb-1.5">Kode Aset (Opsional)</label>
                <input id="asset_code" type="text" name="asset_code" value="{{ old('asset_code') }}" placeholder="Kosongkan untuk otomatis: TL-0001" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm font-mono bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('asset_code')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="category" class="block text-xs font-bold text-slate-700 mb-1.5">Kategori Alat <span class="text-rose-700">*</span></label>
                <select id="category" name="category" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                    <option value="">Pilih Kategori...</option>
                    @foreach($categories as $cat)
                    <option value="{{ $cat->value }}" @selected(old('category') === $cat->value)>{{ $cat->label() }}</option>
                    @endforeach
                </select>
                @error('category')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="sm:col-span-2">
                <label for="name" class="block text-xs font-bold text-slate-700 mb-1.5">Nama Peralatan <span class="text-rose-700">*</span></label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Fusion Splicer Fujikura 90S+ / Tang Potong Knipex 6 Inch" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('name')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="brand" class="block text-xs font-bold text-slate-700 mb-1.5">Merek</label>
                <input id="brand" type="text" name="brand" value="{{ old('brand') }}" placeholder="Contoh: Fujikura, Sumitomo, Knipex" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="model" class="block text-xs font-bold text-slate-700 mb-1.5">Tipe / Model</label>
                <input id="model" type="text" name="model" value="{{ old('model') }}" placeholder="Contoh: 90S+, CT50, FC-6S" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="serial_number" class="block text-xs font-bold text-slate-700 mb-1.5">Serial Number (Opsional untuk Hand Tools)</label>
                <input id="serial_number" type="text" name="serial_number" value="{{ old('serial_number') }}" placeholder="Isi SN untuk splicer, cleaver, OPM/OTDR" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm font-mono bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="condition" class="block text-xs font-bold text-slate-700 mb-1.5">Kondisi Awal <span class="text-rose-700">*</span></label>
                <select id="condition" name="condition" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                    @foreach($conditions as $cond)
                    <option value="{{ $cond->value }}" @selected(old('condition', 'GOOD') === $cond->value)>{{ $cond->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-4">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Penugasan Awal ke Tim (Opsional)</h2>
                <p class="text-xs text-slate-600 mt-0.5">Pilih tim jika peralatan langsung diserahkan sekarang. Sistem akan membuat dokumen BAST otomatis.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="current_team_id" class="block text-xs font-bold text-slate-700 mb-1.5">Serahkan ke Tim</label>
                    <select id="current_team_id" name="current_team_id" x-model="teamId" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-white border border-slate-300 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-700">
                        <option value="">Simpan di Gudang Dulu</option>
                        @foreach($teams as $team)
                        <option value="{{ $team->id }}">{{ $team->code }} - {{ $team->name }} ({{ $team->leader_name }})</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="teamId !== ''" x-cloak>
                    <label for="recipient_name" class="block text-xs font-bold text-slate-700 mb-1.5">Nama Penerima Fisik</label>
                    <input id="recipient_name" type="text" name="recipient_name" value="{{ old('recipient_name') }}" placeholder="Kosongkan untuk nama koordinator tim" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-white border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-emerald-700">
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label for="purchase_date" class="block text-xs font-bold text-slate-700 mb-1.5">Tanggal Pembelian</label>
                <input id="purchase_date" type="date" name="purchase_date" value="{{ old('purchase_date') }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="purchase_price" class="block text-xs font-bold text-slate-700 mb-1.5">Harga Beli (Rp)</label>
                <input id="purchase_price" type="number" step="1" min="0" name="purchase_price" value="{{ old('purchase_price', 0) }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="calibration_due_at" class="block text-xs font-bold text-slate-700 mb-1.5">Jadwal Kalibrasi Berikutnya</label>
                <input id="calibration_due_at" type="date" name="calibration_due_at" value="{{ old('calibration_due_at') }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>
        </div>

        <div>
            <label for="notes" class="block text-xs font-bold text-slate-700 mb-1.5">Catatan Teknis / Kelengkapan</label>
            <textarea id="notes" name="notes" rows="2" placeholder="Misal: Termasuk koper hardcase, charger, elektroda cadangan 1 pasang" class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">{{ old('notes') }}</textarea>
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-3 border-t border-slate-200">
            <a href="{{ route('tools.index') }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-sm transition-colors">
                Batal
            </a>
            <button type="submit" :disabled="submitting" class="inline-flex items-center justify-center px-5 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:opacity-60 text-white font-semibold text-sm transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
                <span x-show="!submitting">Simpan Peralatan</span>
                <span x-show="submitting" x-cloak>Menyimpan...</span>
            </button>
        </div>
    </form>

</div>
@endsection
