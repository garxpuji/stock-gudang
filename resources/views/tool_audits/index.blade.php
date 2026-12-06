@extends('layouts.app')

@section('title', 'Audit Peralatan Teknisi')

@section('content')
<div class="space-y-5">

    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Audit Peralatan Teknisi</h1>
            <p class="text-sm text-slate-600 mt-0.5">Rekap pemeriksaan rutin kondisi fisik, kelengkapan, dan tindak lanjut temuan alat kerja per tim.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="relative" x-data="{ open: false }" @keydown.escape.stop="open = false">
                <button type="button" @click="open = !open" @click.outside="open = false" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 min-h-[44px] rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 font-semibold text-sm transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                    <span>Unduh Rekap</span>
                    <svg class="w-4 h-4 text-slate-600" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>

                <div x-show="open" x-cloak x-transition class="absolute right-0 mt-2 w-48 bg-white rounded-xl shadow-lg border border-slate-200 p-1.5 z-30 space-y-1">
                    <a href="{{ route('export.tool-audits', array_merge(request()->query(), ['type' => 'excel'])) }}" class="flex items-center px-3 py-2.5 min-h-[44px] rounded-lg text-xs font-semibold text-slate-800 hover:bg-emerald-50 hover:text-emerald-900">
                        Export Excel (.xlsx)
                    </a>
                    <a href="{{ route('export.tool-audits', array_merge(request()->query(), ['type' => 'pdf'])) }}" target="_blank" class="flex items-center px-3 py-2.5 min-h-[44px] rounded-lg text-xs font-semibold text-slate-800 hover:bg-slate-100">
                        Export PDF (.pdf)
                    </a>
                </div>
            </div>

            <a href="{{ route('tool-audits.create') }}" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-semibold text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                <span>Catat Audit Baru</span>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
        <div class="bg-white p-4 rounded-xl border border-slate-200">
            <span class="text-xs font-semibold text-slate-600 block">Audit Bulan Ini</span>
            <span class="text-2xl font-bold text-slate-900 mt-1 block">{{ number_format($summary['monthly_audits']) }}</span>
            <span class="text-xs text-slate-600 mt-0.5 block">Sesi pemeriksaan tercatat</span>
        </div>

        <a href="{{ route('tool-audits.index', ['only_open' => '1']) }}" class="bg-white p-4 rounded-xl border {{ $summary['pending_followups'] > 0 ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200' }} hover:border-rose-500 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600">
            <span class="text-xs font-semibold text-rose-900 block">Temuan Belum Tuntas</span>
            <span class="text-2xl font-bold text-rose-800 mt-1 block">{{ number_format($summary['pending_followups']) }}</span>
            <span class="text-xs text-rose-900 mt-0.5 block">Alat rusak, hilang, atau dalam service</span>
        </a>

        <div class="bg-white p-4 rounded-xl border border-slate-200">
            <span class="text-xs font-semibold text-slate-600 block">Cakupan Tim Bulan Ini</span>
            <span class="text-2xl font-bold text-emerald-800 mt-1 block">{{ $summary['teams_audited_this_month'] }} / {{ $summary['active_teams'] }} tim</span>
            <span class="text-xs text-slate-600 mt-0.5 block">Tim aktif yang sudah diperiksa</span>
        </div>
    </div>

    <div class="bg-white p-4 rounded-xl border border-slate-200">
        <form method="GET" action="{{ route('tool-audits.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
            <div class="sm:col-span-2 lg:col-span-4 relative">
                <label for="audit-search" class="sr-only">Cari audit</label>
                <input id="audit-search" type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode audit, nama tim, atau koordinator..." class="w-full pl-10 pr-4 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-500" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
            </div>

            <div class="lg:col-span-3">
                <label for="audit-team" class="sr-only">Tim</label>
                <select id="audit-team" name="team_id" class="w-full px-3 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                    <option value="">Semua Tim Teknisi</option>
                    @foreach($teams as $team)
                    <option value="{{ $team->id }}" @selected((string) request('team_id') === (string) $team->id)>{{ $team->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-3">
                <label for="audit-type" class="sr-only">Jenis Audit</label>
                <select id="audit-type" name="audit_type" class="w-full px-3 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                    <option value="">Semua Jenis Audit</option>
                    @foreach($auditTypes as $type)
                    <option value="{{ $type->value }}" @selected(request('audit_type') === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-2">
                <button type="submit" class="flex-1 py-2 px-4 min-h-[44px] rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-semibold text-sm transition-colors cursor-pointer">
                    Filter
                </button>
                @if(request()->hasAny(['search', 'team_id', 'audit_type', 'only_open']))
                <a href="{{ route('tool-audits.index') }}" class="p-2.5 min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 transition-colors" title="Reset Filter" aria-label="Reset Filter">
                    <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </a>
                @endif
            </div>
        </form>
    </div>

    <div class="space-y-3 md:hidden">
        @forelse($audits as $audit)
        <div class="bg-white p-4 rounded-xl border border-slate-200 space-y-3">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <a href="{{ route('tool-audits.show', $audit) }}" class="font-mono text-xs font-bold text-emerald-800 hover:underline">{{ $audit->audit_code }}</a>
                    <h2 class="text-base font-bold text-slate-900 mt-0.5">{{ $audit->team?->name }}</h2>
                    <p class="text-xs text-slate-600">{{ $audit->audit_type->label() }} &bull; {{ $audit->audited_at->translatedFormat('d M Y, H:i') }}</p>
                </div>
                @if($audit->pending_followup_count > 0)
                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border bg-rose-50 text-rose-800 border-rose-200 shrink-0">
                    {{ $audit->pending_followup_count }} Terbuka
                </span>
                @else
                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border bg-emerald-50 text-emerald-800 border-emerald-200 shrink-0">
                    Tuntas
                </span>
                @endif
            </div>

            <div class="grid grid-cols-3 gap-2 text-center pt-2 border-t border-slate-100 text-xs">
                <div class="p-2 rounded-lg bg-emerald-50 border border-emerald-200">
                    <span class="font-bold text-emerald-900 block text-sm">{{ $audit->good_count }}</span>
                    <span class="text-emerald-800">Baik</span>
                </div>
                <div class="p-2 rounded-lg bg-amber-50 border border-amber-200">
                    <span class="font-bold text-amber-900 block text-sm">{{ $audit->issue_count }}</span>
                    <span class="text-amber-900">Bermasalah</span>
                </div>
                <div class="p-2 rounded-lg bg-rose-50 border border-rose-200">
                    <span class="font-bold text-rose-900 block text-sm">{{ $audit->missing_count }}</span>
                    <span class="text-rose-800">Hilang</span>
                </div>
            </div>

            <div class="flex items-center gap-2 pt-2 border-t border-slate-100">
                <a href="{{ route('tool-audits.show', $audit) }}" class="flex-1 inline-flex items-center justify-center px-3 py-2 min-h-[44px] rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-xs">
                    Lihat Detail Audit
                </a>
                <a href="{{ route('tool-audits.print', $audit) }}" target="_blank" class="inline-flex items-center justify-center px-3.5 py-2 min-h-[44px] rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-xs">
                    PDF
                </a>
            </div>
        </div>
        @empty
        <div class="bg-white p-8 rounded-xl border border-slate-200 text-center space-y-3">
            <p class="text-sm font-semibold text-slate-800">
                {{ request()->hasAny(['search', 'team_id', 'audit_type', 'only_open']) ? 'Tidak ada sesi audit yang cocok dengan filter.' : 'Belum ada riwayat audit peralatan.' }}
            </p>
            <p class="text-xs text-slate-600">
                Mulai sesi audit untuk memeriksa kelengkapan dan kondisi peralatan yang dipegang tim teknisi.
            </p>
            <div class="pt-1">
                <a href="{{ route('tool-audits.create') }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-sm">
                    Catat Audit Baru
                </a>
            </div>
        </div>
        @endforelse
    </div>

    <div class="hidden md:block bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-700">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="py-3.5 px-5">Kode & Tanggal</th>
                        <th class="py-3.5 px-4">Tim Teknisi</th>
                        <th class="py-3.5 px-4">Jenis Audit</th>
                        <th class="py-3.5 px-4 text-center">Hasil Pemeriksaan</th>
                        <th class="py-3.5 px-4 text-center">Tindak Lanjut</th>
                        <th class="py-3.5 px-4">Auditor</th>
                        <th class="py-3.5 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($audits as $audit)
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="py-3.5 px-5">
                            <a href="{{ route('tool-audits.show', $audit) }}" class="font-mono text-xs font-bold text-emerald-800 hover:underline">
                                {{ $audit->audit_code }}
                            </a>
                            <div class="text-xs text-slate-600 mt-0.5">{{ $audit->audited_at->translatedFormat('d M Y, H:i') }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="font-bold text-slate-900">{{ $audit->team?->name }}</div>
                            <div class="text-xs text-slate-600">{{ $audit->team?->leader_name }}</div>
                        </td>
                        <td class="py-3.5 px-4 text-xs font-medium text-slate-700">
                            {{ $audit->audit_type->label() }}
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="flex items-center justify-center gap-1.5 text-xs font-bold">
                                <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200" title="Kondisi Baik">{{ $audit->good_count }} Baik</span>
                                @if($audit->issue_count > 0)
                                <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-900 border border-amber-300" title="Rusak / Perlu Perawatan">{{ $audit->issue_count }} Masalah</span>
                                @endif
                                @if($audit->missing_count > 0)
                                <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-800 border border-rose-200" title="Hilang">{{ $audit->missing_count }} Hilang</span>
                                @endif
                            </div>
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            @if($audit->pending_followup_count > 0)
                            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border bg-rose-50 text-rose-800 border-rose-200">
                                {{ $audit->pending_followup_count }} Terbuka
                            </span>
                            @else
                            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border bg-emerald-50 text-emerald-800 border-emerald-200">
                                Tuntas
                            </span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-xs text-slate-700">
                            {{ $audit->auditor?->name ?? '-' }}
                        </td>
                        <td class="py-3.5 px-5 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('tool-audits.show', $audit) }}" class="inline-flex items-center px-3 py-2 min-h-[44px] text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 rounded-lg border border-emerald-200 transition-colors">
                                    Detail
                                </a>
                                <a href="{{ route('tool-audits.print', $audit) }}" target="_blank" class="inline-flex items-center px-3 py-2 min-h-[44px] text-xs font-semibold text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-lg border border-slate-300 transition-colors">
                                    PDF
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-10 px-6 text-center">
                            <p class="text-sm font-semibold text-slate-800">
                                {{ request()->hasAny(['search', 'team_id', 'audit_type', 'only_open']) ? 'Tidak ada sesi audit yang cocok dengan filter.' : 'Belum ada sesi audit peralatan.' }}
                            </p>
                            <p class="text-xs text-slate-600 mt-1">
                                Klik tombol Catat Audit Baru untuk memeriksa peralatan yang sedang dipegang oleh tim teknisi.
                            </p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($audits->hasPages())
        <div class="p-4 border-t border-slate-200 bg-slate-50">
            {{ $audits->links() }}
        </div>
        @endif
    </div>

    @if($audits->hasPages())
    <div class="md:hidden">
        {{ $audits->links() }}
    </div>
    @endif

</div>
@endsection
