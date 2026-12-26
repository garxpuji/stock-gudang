@extends('layouts.app')

@section('title', 'Ubah Peralatan Teknisi')

@section('content')
<div class="max-w-3xl space-y-5">

    <div class="pb-3 border-b border-slate-200">
        <a href="{{ route('tools.show', $tool) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-emerald-800 mb-2 py-1">
            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
            </svg>
            <span>Kembali ke Detail Alat</span>
        </a>
        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Ubah Peralatan: {{ $tool->asset_code }}</h1>
        <p class="text-sm text-slate-600 mt-0.5">Perbarui informasi identitas, status, kondisi, atau jadwal kalibrasi alat.</p>
    </div>

    <form method="POST" action="{{ route('tools.update', $tool) }}" x-data="{ submitting: false }" @submit="submitting = true" class="bg-white p-5 sm:p-6 rounded-xl border border-slate-200 space-y-5">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="asset_code" class="block text-xs font-bold text-slate-700 mb-1.5">Kode Aset <span class="text-rose-700">*</span></label>
                <input id="asset_code" type="text" name="asset_code" value="{{ old('asset_code', $tool->asset_code) }}" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm font-mono bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                @error('asset_code')<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="category" class="block text-xs font-bold text-slate-700 mb-1.5">Kategori Alat <span class="text-rose-700">*</span></label>
                <select id="category" name="category" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                    @foreach($categories as $cat)
                    <option value="{{ $cat->value }}" @selected(old('category', $tool->category->value) === $cat->value)>{{ $cat->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-2">
                <label for="name" class="block text-xs font-bold text-slate-700 mb-1.5">Nama Peralatan <span class="text-rose-700">*</span></label>
                <input id="name" type="text" name="name" value="{{ old('name', $tool->name) }}" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="brand" class="block text-xs font-bold text-slate-700 mb-1.5">Merek</label>
                <input id="brand" type="text" name="brand" value="{{ old('brand', $tool->brand) }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="model" class="block text-xs font-bold text-slate-700 mb-1.5">Tipe / Model</label>
                <input id="model" type="text" name="model" value="{{ old('model', $tool->model) }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="serial_number" class="block text-xs font-bold text-slate-700 mb-1.5">Serial Number</label>
                <input id="serial_number" type="text" name="serial_number" value="{{ old('serial_number', $tool->serial_number) }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm font-mono bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="status" class="block text-xs font-bold text-slate-700 mb-1.5">Status Aset <span class="text-rose-700">*</span></label>
                <select id="status" name="status" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                    @foreach($statuses as $st)
                    <option value="{{ $st->value }}" @selected(old('status', $tool->status->value) === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="condition" class="block text-xs font-bold text-slate-700 mb-1.5">Kondisi Fisik <span class="text-rose-700">*</span></label>
                <select id="condition" name="condition" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                    @foreach($conditions as $cond)
                    <option value="{{ $cond->value }}" @selected(old('condition', $tool->condition->value) === $cond->value)>{{ $cond->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="calibration_due_at" class="block text-xs font-bold text-slate-700 mb-1.5">Jadwal Kalibrasi</label>
                <input id="calibration_due_at" type="date" name="calibration_due_at" value="{{ old('calibration_due_at', $tool->calibration_due_at?->format('Y-m-d')) }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="purchase_date" class="block text-xs font-bold text-slate-700 mb-1.5">Tanggal Pembelian</label>
                <input id="purchase_date" type="date" name="purchase_date" value="{{ old('purchase_date', $tool->purchase_date?->format('Y-m-d')) }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="purchase_price" class="block text-xs font-bold text-slate-700 mb-1.5">Harga Beli (Rp)</label>
                <input id="purchase_price" type="number" step="1" min="0" name="purchase_price" value="{{ old('purchase_price', (int) $tool->purchase_price) }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>
        </div>

        <div>
            <label for="notes" class="block text-xs font-bold text-slate-700 mb-1.5">Catatan Teknis / Kelengkapan</label>
            <textarea id="notes" name="notes" rows="3" class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">{{ old('notes', $tool->notes) }}</textarea>
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-3 border-t border-slate-200">
            @if($deletionBlocker === null)
            <button type="button" x-on:click="if(confirm('Hapus alat ini beserta riwayat serah terimanya? Tindakan ini tidak bisa dibatalkan.')) { document.getElementById('delete-tool-form').submit(); }" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-semibold text-sm transition-colors cursor-pointer sm:mr-auto">
                Hapus Alat
            </button>
            @endif
            <a href="{{ route('tools.show', $tool) }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-sm transition-colors">
                Batal
            </a>
            <button type="submit" :disabled="submitting" class="inline-flex items-center justify-center px-5 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:opacity-60 text-white font-semibold text-sm transition-colors cursor-pointer">
                <span x-show="!submitting">Simpan Perubahan</span>
                <span x-show="submitting" x-cloak>Menyimpan...</span>
            </button>
        </div>
        @if($deletionBlocker !== null)
        <p class="text-xs text-slate-600">Alat ini belum bisa dihapus. {{ $deletionBlocker }}</p>
        @endif
    </form>

    @if($deletionBlocker === null)
    <form id="delete-tool-form" action="{{ route('tools.destroy', $tool) }}" method="POST" class="hidden">
        @csrf
        @method('DELETE')
    </form>
    @endif

</div>
@endsection
