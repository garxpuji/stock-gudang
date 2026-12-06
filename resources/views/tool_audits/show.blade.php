@extends('layouts.app')

@section('title', 'Detail Audit ' . $toolAudit->audit_code)

@section('content')
<div class="space-y-6">

    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
            <a href="{{ route('tool-audits.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-emerald-800 mb-2 py-1">
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                <span>Kembali ke Daftar Audit</span>
            </a>

            <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-xs font-bold bg-slate-100 text-slate-800 px-2.5 py-1 rounded-md border border-slate-300">{{ $toolAudit->audit_code }}</span>
                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-800 border border-slate-200">
                    {{ $toolAudit->audit_type->label() }}
                </span>
            </div>

            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight mt-2">{{ $toolAudit->team?->name }}</h1>
            <p class="text-sm text-slate-600 mt-0.5">
                Koordinator: {{ $toolAudit->team?->leader_name }} &bull; Diperiksa {{ $toolAudit->audited_at->translatedFormat('d F Y, H:i') }} WIB oleh {{ $toolAudit->auditor?->name }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('tool-audits.print', $toolAudit) }}" target="_blank" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                </svg>
                <span>Cetak Berita Acara PDF</span>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="bg-white p-4 rounded-xl border border-slate-200">
            <span class="text-xs font-semibold text-slate-600 block">Total Alat Diperiksa</span>
            <span class="text-2xl font-bold text-slate-900 mt-1 block">{{ $toolAudit->total_tools }}</span>
        </div>
        <div class="bg-white p-4 rounded-xl border border-emerald-200 bg-emerald-50/30">
            <span class="text-xs font-semibold text-emerald-800 block">Kondisi Baik</span>
            <span class="text-2xl font-bold text-emerald-800 mt-1 block">{{ $toolAudit->good_count }}</span>
        </div>
        <div class="bg-white p-4 rounded-xl border {{ $toolAudit->issue_count > 0 ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200' }}">
            <span class="text-xs font-semibold text-amber-900 block">Rusak / Perlu Perawatan</span>
            <span class="text-2xl font-bold text-amber-900 mt-1 block">{{ $toolAudit->issue_count }}</span>
        </div>
        <div class="bg-white p-4 rounded-xl border {{ $toolAudit->missing_count > 0 ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200' }}">
            <span class="text-xs font-semibold text-rose-900 block">Hilang</span>
            <span class="text-2xl font-bold text-rose-800 mt-1 block">{{ $toolAudit->missing_count }}</span>
        </div>
    </div>

    @if($toolAudit->summary_notes)
    <div class="bg-white p-4 rounded-xl border border-slate-200">
        <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Ringkasan Audit</h2>
        <p class="text-sm text-slate-800">{{ $toolAudit->summary_notes }}</p>
    </div>
    @endif

    <div class="space-y-4">
        <h2 class="text-base font-bold text-slate-900">Rincian Pemeriksaan Peralatan</h2>

        @foreach($toolAudit->items as $item)
        <div class="bg-white p-4 sm:p-5 rounded-xl border {{ $item->followup_status->isPending() ? 'border-amber-300' : 'border-slate-200' }} space-y-4" x-data="{ resolveOpen: false }" @keydown.escape.stop="resolveOpen = false">
            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                <div class="space-y-2 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('tools.show', $item->tool) }}" class="font-mono text-xs font-bold bg-slate-100 text-emerald-800 hover:underline px-2 py-0.5 rounded border border-slate-300">
                            {{ $item->tool->asset_code }}
                        </a>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-bold border {{ $item->presence_status->badge() }}">
                            {{ $item->presence_status->label() }}
                        </span>
                        @if($item->condition_status)
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-bold border {{ $item->condition_status->badge() }}">
                            {{ $item->condition_status->label() }}
                        </span>
                        @endif
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-bold border {{ $item->followup_status->badge() }}">
                            {{ $item->followup_status->label() }}
                        </span>
                    </div>

                    <h3 class="text-base font-bold text-slate-900">{{ $item->tool->name }}</h3>

                    @if($item->tool->serial_number)
                    <p class="text-xs font-mono text-slate-600">SN: {{ $item->tool->serial_number }}</p>
                    @endif

                    @if($item->technical_notes)
                    <p class="text-sm text-slate-700 bg-slate-50 p-3 rounded-lg border border-slate-200">
                        <span class="font-bold text-slate-800">Catatan Auditor:</span> {{ $item->technical_notes }}
                    </p>
                    @endif

                    @if($item->followup_notes)
                    <p class="text-xs text-emerald-950 bg-emerald-50 p-3 rounded-lg border border-emerald-200">
                        <span class="font-bold">Catatan Tindak Lanjut:</span> {{ $item->followup_notes }}
                        @if($item->resolvedBy)
                        <span class="block text-emerald-800 mt-1">Ditangani oleh {{ $item->resolvedBy->name }} pada {{ $item->resolved_at?->translatedFormat('d M Y, H:i') }}</span>
                        @endif
                    </p>
                    @endif
                </div>

                <div class="flex flex-col sm:flex-row lg:flex-col items-start sm:items-center lg:items-end gap-3 shrink-0">
                    @if($item->photo_proof)
                    <a href="{{ route('tool-audits.items.photo', $item) }}" target="_blank" class="block group focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 rounded-lg">
                        <img src="{{ route('tool-audits.items.photo', $item) }}" alt="Foto bukti kondisi {{ $item->tool->name }}" class="h-24 w-32 object-cover rounded-lg border border-slate-300 group-hover:border-emerald-700 transition-colors">
                        <span class="text-xs font-semibold text-emerald-800 group-hover:underline mt-1 block text-center">Buka Foto Penuh</span>
                    </a>
                    @endif

                    @if($item->followup_status->isPending() && Auth::user()?->isAdminGudang())
                    <button type="button" @click="resolveOpen = !resolveOpen" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                        Tindak Lanjuti Temuan
                    </button>
                    @endif
                </div>
            </div>

            @if($item->followup_status->isPending() && Auth::user()?->isAdminGudang())
            <form x-show="resolveOpen" x-cloak method="POST" action="{{ route('tool-audits.items.resolve', $item) }}" x-data="{ submitting: false }" @submit="submitting = true" class="pt-4 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-12 gap-3">
                @csrf
                <div class="sm:col-span-4">
                    <label for="followup_status_{{ $item->id }}" class="block text-xs font-bold text-slate-700 mb-1">Status Tindak Lanjut <span class="text-rose-700">*</span></label>
                    <select id="followup_status_{{ $item->id }}" name="followup_status" required class="w-full px-3 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                        @foreach($followupOptions as $opt)
                        <option value="{{ $opt->value }}">{{ $opt->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-6">
                    <label for="followup_notes_{{ $item->id }}" class="block text-xs font-bold text-slate-700 mb-1">Catatan Penanganan <span class="text-rose-700">*</span></label>
                    <input id="followup_notes_{{ $item->id }}" type="text" name="followup_notes" required placeholder="Contoh: Elektroda sudah diganti dan dikalibrasi ulang" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                </div>

                <div class="sm:col-span-2 flex items-end">
                    <button type="submit" :disabled="submitting" class="w-full px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:opacity-60 text-white font-semibold text-sm cursor-pointer">
                        <span x-show="!submitting">Simpan</span>
                        <span x-show="submitting" x-cloak>...</span>
                    </button>
                </div>
            </form>
            @endif
        </div>
        @endforeach
    </div>

</div>
@endsection
