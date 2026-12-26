@extends('layouts.app')

@section('title', 'Master Tim Teknisi')

@section('content')
<div class="space-y-5">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-3 border-b border-slate-200">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Master Tim Teknisi</h1>
            <p class="text-sm text-slate-600 mt-0.5">Kelola tim penanggung jawab peralatan. Koordinator dan anggota tim aktif bisa dipilih saat staf membuat permintaan barang.</p>
        </div>

        <a href="{{ route('technician-teams.create') }}" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-semibold text-sm transition-colors min-h-[44px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg>
            <span>Tambah Tim Teknisi</span>
        </a>
    </div>

    @include('master.tabs')

    <div class="bg-white p-4 rounded-xl border border-slate-200">
        <form method="GET" action="{{ route('technician-teams.index') }}" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-12 gap-2.5">
            <div class="sm:col-span-2 xl:col-span-7 relative">
                <label for="team-search" class="sr-only">Cari tim teknisi</label>
                <input id="team-search" type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode, nama tim, koordinator, anggota, atau wilayah..." class="w-full pl-10 pr-4 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-800 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-500" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
            </div>

            <div class="xl:col-span-3">
                <label for="team-status" class="sr-only">Filter status tim</label>
                <select id="team-status" name="status" class="w-full px-3 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                    <option value="">Semua Status</option>
                    <option value="active" @selected(request('status') === 'active')>Tim Aktif</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Tim Nonaktif</option>
                </select>
            </div>

            <div class="xl:col-span-2 flex items-center gap-2">
                <button type="submit" class="flex-1 py-2 px-4 min-h-[44px] rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-semibold text-sm transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                    Filter
                </button>
                @if(request()->hasAny(['search', 'status']))
                <a href="{{ route('technician-teams.index') }}" class="p-2.5 min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700" title="Reset Filter" aria-label="Reset Filter">
                    <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </a>
                @endif
            </div>
        </form>
    </div>

    <div class="space-y-3 md:hidden">
        @forelse($teams as $team)
        <div class="bg-white p-4 rounded-xl border border-slate-200 space-y-3">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="font-mono text-xs font-bold bg-slate-100 text-slate-800 px-2 py-0.5 rounded border border-slate-300">{{ $team->code }}</span>
                    <h2 class="text-base font-bold text-slate-900 mt-1.5">{{ $team->name }}</h2>
                    <p class="text-xs text-slate-600 mt-0.5">Koordinator: {{ $team->leader_name }}</p>
                </div>
                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border shrink-0 {{ $team->is_active ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-700 border-slate-300' }}">
                    {{ $team->is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
            </div>

            <div class="grid grid-cols-2 gap-2 text-xs text-slate-700 pt-2 border-t border-slate-100">
                <div>
                    <span class="text-slate-600 block">Wilayah</span>
                    <span class="font-semibold">{{ $team->area ?: '-' }}</span>
                </div>
                <div>
                    <span class="text-slate-600 block">Alat Dipegang</span>
                    <a href="{{ route('tools.index', ['team_id' => $team->id]) }}" class="font-bold text-emerald-800 underline">{{ $team->tools_count }} unit</a>
                </div>
                <div class="col-span-2">
                    <span class="text-slate-600 block">Audit Terakhir</span>
                    <span class="font-semibold">{{ $team->latestAudit?->audited_at?->translatedFormat('d M Y, H:i') ?? 'Belum pernah diaudit' }}</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100">
                @if($team->is_active && $team->tools_count > 0)
                <a href="{{ route('tool-audits.create', ['team_id' => $team->id]) }}" class="flex-1 inline-flex items-center justify-center px-3 py-2 min-h-[44px] rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                    Audit Tim Ini
                </a>
                @endif
                <a href="{{ route('technician-teams.edit', $team) }}" class="inline-flex items-center justify-center px-3.5 py-2 min-h-[44px] rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                    Ubah
                </a>
                @if($team->tools_count === 0 && $team->audits_count === 0 && ! $team->stock_requests_exists)
                <form method="POST" action="{{ route('technician-teams.destroy', $team) }}" data-confirm="Hapus tim {{ $team->name }}?" x-on:submit="if (!confirm($el.dataset.confirm)) $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center justify-center px-3.5 py-2 min-h-[44px] rounded-lg text-rose-800 bg-rose-50 hover:bg-rose-100 border border-rose-200 font-semibold text-xs transition-colors cursor-pointer">
                        Hapus
                    </button>
                </form>
                @endif
            </div>
        </div>
        @empty
        <div class="bg-white p-8 rounded-xl border border-slate-200 text-center space-y-3">
            <p class="text-sm font-semibold text-slate-800">
                {{ request()->hasAny(['search', 'status']) ? 'Tidak ada tim yang cocok dengan filter pencarian.' : 'Belum ada tim teknisi terdaftar.' }}
            </p>
            <p class="text-xs text-slate-600">
                {{ request()->hasAny(['search', 'status']) ? 'Ubah kata kunci pencarian atau reset filter untuk melihat semua tim.' : 'Tambahkan tim aktif beserta koordinator dan anggotanya agar staf bisa memilih pengambil barang.' }}
            </p>
            <div class="pt-1">
                <a href="{{ route('technician-teams.create') }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-sm">
                    Tambah Tim Teknisi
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
                        <th class="py-3.5 px-5">Tim & Kode</th>
                        <th class="py-3.5 px-4">Koordinator & Anggota</th>
                        <th class="py-3.5 px-4">Wilayah / Kendaraan</th>
                        <th class="py-3.5 px-4 text-center">Alat Dipegang</th>
                        <th class="py-3.5 px-4">Audit Terakhir</th>
                        <th class="py-3.5 px-4 text-center">Status</th>
                        <th class="py-3.5 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($teams as $team)
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="py-3.5 px-5">
                            <span class="font-mono text-xs font-bold bg-slate-100 text-slate-800 px-2 py-0.5 rounded border border-slate-300">{{ $team->code }}</span>
                            <div class="font-bold text-slate-900 mt-1">{{ $team->name }}</div>
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="font-semibold text-slate-900">{{ $team->leader_name }}</div>
                            @if($team->phone)
                            <div class="text-xs text-slate-600">{{ $team->phone }}</div>
                            @endif
                            @if($team->members)
                            <div class="text-xs text-slate-600 mt-0.5 max-w-xs truncate" title="{{ $team->members }}">Anggota: {{ $team->members }}</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-xs text-slate-700">
                            <div class="font-medium">{{ $team->area ?: '-' }}</div>
                            @if($team->vehicle_plate)
                            <div class="font-mono text-slate-600 mt-0.5">{{ $team->vehicle_plate }}</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <a href="{{ route('tools.index', ['team_id' => $team->id]) }}" class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold bg-emerald-50 text-emerald-800 hover:bg-emerald-100 border border-emerald-200 transition-colors">
                                {{ $team->tools_count }} unit
                            </a>
                        </td>
                        <td class="py-3.5 px-4 text-xs">
                            @if($team->latestAudit)
                            <a href="{{ route('tool-audits.show', $team->latestAudit) }}" class="font-semibold text-emerald-800 hover:underline block">
                                {{ $team->latestAudit->audited_at->translatedFormat('d M Y') }}
                            </a>
                            <span class="font-mono text-slate-600">{{ $team->latestAudit->audit_code }}</span>
                            @else
                            <span class="text-slate-600">Belum pernah</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border {{ $team->is_active ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-700 border-slate-300' }}">
                                {{ $team->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="py-3.5 px-5 text-right">
                            <div class="flex items-center justify-end gap-2">
                                @if($team->is_active && $team->tools_count > 0)
                                <a href="{{ route('tool-audits.create', ['team_id' => $team->id]) }}" class="inline-flex items-center px-3 py-2 min-h-[44px] text-xs font-semibold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                                    Audit
                                </a>
                                @endif
                                <a href="{{ route('technician-teams.edit', $team) }}" class="inline-flex items-center px-3 py-2 min-h-[44px] text-xs font-semibold text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-lg border border-slate-300 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                                    Ubah
                                </a>
                                @if($team->tools_count === 0 && $team->audits_count === 0 && ! $team->stock_requests_exists)
                                <form method="POST" action="{{ route('technician-teams.destroy', $team) }}" data-confirm="Hapus tim {{ $team->name }}?" x-on:submit="if (!confirm($el.dataset.confirm)) $event.preventDefault()" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="inline-flex items-center px-3 py-2 min-h-[44px] text-xs font-semibold text-rose-800 hover:bg-rose-50 rounded-lg border border-transparent hover:border-rose-200 transition-colors cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-10 px-6 text-center">
                            <p class="text-sm font-semibold text-slate-800">
                                {{ request()->hasAny(['search', 'status']) ? 'Tidak ada tim yang cocok dengan filter.' : 'Belum ada tim teknisi terdaftar.' }}
                            </p>
                            <p class="text-xs text-slate-600 mt-1">
                                {{ request()->hasAny(['search', 'status']) ? 'Coba reset filter pencarian.' : 'Pilih Tambah Tim Teknisi, isi koordinator dan daftar anggota, lalu aktifkan tim.' }}
                            </p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($teams->hasPages())
        <div class="p-4 border-t border-slate-200 bg-slate-50">
            {{ $teams->links() }}
        </div>
        @endif
    </div>

    @if($teams->hasPages())
    <div class="md:hidden">
        {{ $teams->links() }}
    </div>
    @endif

</div>
@endsection
