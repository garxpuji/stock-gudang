@extends('layouts.app')

@section('title', 'Tambah Tim Teknisi')

@section('content')
<div class="max-w-3xl space-y-5">

    <div class="pb-3 border-b border-slate-200">
        <a href="{{ route('technician-teams.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-emerald-800 mb-2 py-1">
            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
            </svg>
            <span>Kembali ke Daftar Tim</span>
        </a>
        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Tambah Tim Teknisi</h1>
        <p class="text-sm text-slate-600 mt-0.5">Daftarkan tim lapangan untuk pengambilan barang dan penugasan peralatan.</p>
    </div>

    <form method="POST" action="{{ route('technician-teams.store') }}" x-data="{ submitting: false }" @submit="submitting = true" class="bg-white p-5 sm:p-6 rounded-xl border border-slate-200 space-y-5">
        @csrf

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="code" class="block text-xs font-bold text-slate-700 mb-1.5">Kode Tim <span class="text-rose-700">*</span></label>
                <input id="code" type="text" name="code" value="{{ old('code') }}" required placeholder="Contoh: TIM-PSB-01" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm font-mono bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('code')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="name" class="block text-xs font-bold text-slate-700 mb-1.5">Nama Tim <span class="text-rose-700">*</span></label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Tim PSB Utara 01" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('name')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="leader_name" class="block text-xs font-bold text-slate-700 mb-1.5">Koordinator / Kepala Tim <span class="text-rose-700">*</span></label>
                <input id="leader_name" type="text" name="leader_name" value="{{ old('leader_name') }}" required placeholder="Nama penanggung jawab tim" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('leader_name')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="phone" class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Telepon / WhatsApp</label>
                <input id="phone" type="text" name="phone" value="{{ old('phone') }}" placeholder="08xxxxxxxxxx" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('phone')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="area" class="block text-xs font-bold text-slate-700 mb-1.5">Wilayah Operasional</label>
                <input id="area" type="text" name="area" value="{{ old('area') }}" placeholder="Contoh: Sektor Utara / Backbone" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('area')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="vehicle_plate" class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Polisi Kendaraan</label>
                <input id="vehicle_plate" type="text" name="vehicle_plate" value="{{ old('vehicle_plate') }}" placeholder="Opsional, misal: B 1234 XYZ" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm font-mono bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('vehicle_plate')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label for="members" class="block text-xs font-bold text-slate-700 mb-1.5">Daftar Anggota Tim</label>
            <textarea id="members" name="members" rows="2" placeholder="Pisahkan nama anggota dengan koma" class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">{{ old('members') }}</textarea>
            <p class="text-xs text-slate-600 mt-1">Pisahkan nama dengan koma, titik koma, atau baris baru. Koordinator dan anggota tim aktif dapat dipilih sebagai pengambil barang.</p>
            @error('members')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="notes" class="block text-xs font-bold text-slate-700 mb-1.5">Catatan Tambahan</label>
            <textarea id="notes" name="notes" rows="2" placeholder="Catatan opsional terkait jadwal shift atau perlengkapan tim" class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">{{ old('notes') }}</textarea>
        </div>

        <label class="inline-flex items-center gap-2.5 min-h-[44px] cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true)) class="w-4 h-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-700">
            <span class="text-sm font-medium text-slate-800">Tim aktif beroperasi</span>
        </label>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-3 border-t border-slate-200">
            <a href="{{ route('technician-teams.index') }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-sm transition-colors">
                Batal
            </a>
            <button type="submit" :disabled="submitting" class="inline-flex items-center justify-center px-5 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:opacity-60 text-white font-semibold text-sm transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
                <span x-show="!submitting">Simpan Tim Teknisi</span>
                <span x-show="submitting" x-cloak>Menyimpan...</span>
            </button>
        </div>
    </form>

</div>
@endsection
