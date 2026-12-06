@extends('layouts.app')

@section('title', 'Inventaris Peralatan Teknisi')

@section('content')
<div class="space-y-5">

    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Inventaris Peralatan Teknisi</h1>
            <p class="text-sm text-slate-600 mt-0.5">Kelola aset kerja lapangan seperti fusion splicer, cleaver, OPM, tang potong, dan penugasannya ke tiap tim.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('tool-audits.create') }}" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 min-h-[44px] rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 font-semibold text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                <svg class="w-4 h-4 text-emerald-700" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                </svg>
                <span>Mulai Audit Tim</span>
            </a>

            <div class="relative" x-data="{ open: false }" @keydown.escape.stop="open = false">
                <button type="button" @click="open = !open" @click.outside="open = false" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 min-h-[44px] rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 font-semibold text-sm transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                    <span>Unduh</span>
                    <svg class="w-4 h-4 text-slate-600" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>

                <div x-show="open" x-cloak x-transition class="absolute right-0 mt-2 w-48 bg-white rounded-xl shadow-lg border border-slate-200 p-1.5 z-30 space-y-1">
                    <a href="{{ route('export.tools', array_merge(request()->query(), ['type' => 'excel'])) }}" class="flex items-center justify-between px-3 py-2.5 min-h-[44px] rounded-lg text-xs font-semibold text-slate-800 hover:bg-emerald-50 hover:text-emerald-900">
                        <span>Export Excel (.xlsx)</span>
                    </a>
                    <a href="{{ route('export.tools', array_merge(request()->query(), ['type' => 'pdf'])) }}" target="_blank" class="flex items-center justify-between px-3 py-2.5 min-h-[44px] rounded-lg text-xs font-semibold text-slate-800 hover:bg-slate-100">
                        <span>Export PDF (.pdf)</span>
                    </a>
                </div>
            </div>

            @if(Auth::user()?->isAdminGudang())
            <a href="{{ route('tools.create') }}" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-semibold text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                <span>Daftarkan Peralatan</span>
            </a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
        <a href="{{ route('tools.index') }}" class="bg-white p-4 rounded-xl border border-slate-200 hover:border-emerald-600 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
            <span class="text-xs font-semibold text-slate-600 block">Total Unit Alat</span>
            <span class="text-2xl font-bold text-slate-900 mt-1 block">{{ number_format($summary['total']) }}</span>
            <span class="text-xs text-slate-600 mt-0.5 block">Seluruh aset kerja</span>
        </a>

        <a href="{{ route('tools.index', ['status' => 'ASSIGNED']) }}" class="bg-white p-4 rounded-xl border border-slate-200 hover:border-emerald-600 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
            <span class="text-xs font-semibold text-emerald-800 block">Dipegang Tim</span>
            <span class="text-2xl font-bold text-emerald-800 mt-1 block">{{ number_format($summary['assigned']) }}</span>
            <span class="text-xs text-slate-600 mt-0.5 block">Aktif di lapangan</span>
        </a>

        <a href="{{ route('tools.index', ['status' => 'IN_WAREHOUSE']) }}" class="bg-white p-4 rounded-xl border border-slate-200 hover:border-slate-400 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
            <span class="text-xs font-semibold text-slate-700 block">Tersedia di Gudang</span>
            <span class="text-2xl font-bold text-slate-900 mt-1 block">{{ number_format($summary['warehouse']) }}</span>
            <span class="text-xs text-slate-600 mt-0.5 block">Siap diserahkan ke tim</span>
        </a>

        <a href="{{ route('tools.index', ['status' => 'DAMAGED']) }}" class="bg-white p-4 rounded-xl border {{ $summary['attention'] > 0 ? 'border-orange-300 bg-orange-50/40' : 'border-slate-200' }} hover:border-orange-500 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-600">
            <span class="text-xs font-semibold text-orange-900 block">Perlu Perhatian</span>
            <span class="text-2xl font-bold text-orange-900 mt-1 block">{{ number_format($summary['attention']) }}</span>
            <span class="text-xs text-orange-900 mt-0.5 block">Rusak, service, atau hilang</span>
        </a>
    </div>

    <div class="bg-white p-4 rounded-xl border border-slate-200">
        <form method="GET" action="{{ route('tools.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
            <div class="sm:col-span-2 lg:col-span-4 relative">
                <label for="tools-search" class="sr-only">Cari peralatan</label>
                <input id="tools-search" type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode aset, nama alat, SN, merek, atau tim..." class="w-full pl-10 pr-4 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-500" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </div>
            </div>

            <div class="lg:col-span-2">
                <label for="tools-category" class="sr-only">Kategori</label>
                <select id="tools-category" name="category" class="w-full px-3 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                    <option value="">Semua Kategori</option>
                    @foreach($categories as $cat)
                    <option value="{{ $cat->value }}" @selected(request('category') === $cat->value)>{{ $cat->shortLabel() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="tools-team" class="sr-only">Tim Pemegang</label>
                <select id="tools-team" name="team_id" class="w-full px-3 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                    <option value="">Semua Lokasi / Tim</option>
                    <option value="warehouse" @selected(request('team_id') === 'warehouse')>Di Gudang (Belum Ditugaskan)</option>
                    @foreach($teams as $team)
                    <option value="{{ $team->id }}" @selected((string) request('team_id') === (string) $team->id)>{{ $team->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="tools-status" class="sr-only">Status</label>
                <select id="tools-status" name="status" class="w-full px-3 py-2 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700 min-h-[44px]">
                    <option value="">Semua Status</option>
                    @foreach($statuses as $st)
                    <option value="{{ $st->value }}" @selected(request('status') === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-2">
                <button type="submit" class="flex-1 py-2 px-4 min-h-[44px] rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-semibold text-sm transition-colors cursor-pointer">
                    Terapkan
                </button>
                @if(request()->hasAny(['search', 'category', 'team_id', 'status', 'condition']))
                <a href="{{ route('tools.index') }}" class="p-2.5 min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 transition-colors" title="Reset Filter" aria-label="Reset Filter">
                    <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </a>
                @endif
            </div>
        </form>
    </div>

    <div class="space-y-3 md:hidden">
        @forelse($tools as $tool)
        <div class="bg-white p-4 rounded-xl border border-slate-200 space-y-3">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="font-mono text-xs font-bold bg-slate-100 text-slate-800 px-2 py-0.5 rounded border border-slate-300">{{ $tool->asset_code }}</span>
                        <span class="text-xs font-semibold text-slate-600">{{ $tool->category->shortLabel() }}</span>
                    </div>
                    <h2 class="text-base font-bold text-slate-900 mt-1">{{ $tool->name }}</h2>
                    @if($tool->serial_number)
                    <p class="text-xs font-mono text-slate-600 mt-0.5">SN: {{ $tool->serial_number }}</p>
                    @endif
                </div>
                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border shrink-0 {{ $tool->status->badge() }}">
                    {{ $tool->status->label() }}
                </span>
            </div>

            <div class="grid grid-cols-2 gap-2 text-xs pt-2 border-t border-slate-100">
                <div>
                    <span class="text-slate-600 block">Tim Pemegang</span>
                    <span class="font-semibold text-slate-900">{{ $tool->currentTeam?->name ?? 'Gudang' }}</span>
                </div>
                <div>
                    <span class="text-slate-600 block">Kondisi</span>
                    <span class="inline-flex items-center mt-0.5 px-2 py-0.5 rounded text-[11px] font-bold border {{ $tool->condition->badge() }}">
                        {{ $tool->condition->shortLabel() }}
                    </span>
                </div>
                <div class="col-span-2">
                    <span class="text-slate-600 block">Audit Terakhir</span>
                    <span class="font-medium text-slate-800">{{ $tool->last_audited_at?->translatedFormat('d M Y, H:i') ?? 'Belum pernah diaudit' }}</span>
                </div>
            </div>

            <div class="pt-2 border-t border-slate-100 flex items-center gap-2">
                <a href="{{ route('tools.show', $tool) }}" class="flex-1 inline-flex items-center justify-center px-3 py-2 min-h-[44px] rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-xs transition-colors">
                    Detail & Serah Terima
                </a>
                @if(Auth::user()?->isAdminGudang())
                <a href="{{ route('tools.edit', $tool) }}" class="inline-flex items-center justify-center px-3.5 py-2 min-h-[44px] rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-xs transition-colors">
                    Ubah
                </a>
                @endif
            </div>
        </div>
        @empty
        <div class="bg-white p-8 rounded-xl border border-slate-200 text-center space-y-3">
            <p class="text-sm font-semibold text-slate-800">
                {{ request()->hasAny(['search', 'category', 'team_id', 'status']) ? 'Tidak ada peralatan yang sesuai filter.' : 'Belum ada peralatan teknisi terdaftar.' }}
            </p>
            <p class="text-xs text-slate-600">
                {{ request()->hasAny(['search', 'category', 'team_id', 'status']) ? 'Reset filter untuk melihat seluruh inventaris alat.' : 'Daftarkan peralatan kerja seperti fusion splicer, cleaver, OPM, atau tang potong untuk mulai pelacakan.' }}
            </p>
            @if(Auth::user()?->isAdminGudang())
            <div class="pt-1">
                <a href="{{ route('tools.create') }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-sm">
                    Daftarkan Peralatan
                </a>
            </div>
            @endif
        </div>
        @endforelse
    </div>

    <div class="hidden md:block bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-700">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="py-3.5 px-5">Kode Aset & Nama Alat</th>
                        <th class="py-3.5 px-4">Kategori</th>
                        <th class="py-3.5 px-4">Tim Pemegang</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4">Kondisi</th>
                        <th class="py-3.5 px-4">Audit Terakhir</th>
                        <th class="py-3.5 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($tools as $tool)
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="py-3.5 px-5">
                            <a href="{{ route('tools.show', $tool) }}" class="font-mono text-xs font-bold text-emerald-800 hover:underline">
                                {{ $tool->asset_code }}
                            </a>
                            <div class="font-bold text-slate-900 mt-0.5">{{ $tool->name }}</div>
                            @if($tool->brand || $tool->serial_number)
                            <div class="text-xs text-slate-600 mt-0.5">
                                {{ trim(($tool->brand ?? '').' '.($tool->model ?? '')) }}
                                @if($tool->serial_number)
                                <span class="font-mono">({{ $tool->serial_number }})</span>
                                @endif
                            </div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-xs font-semibold text-slate-700">
                            {{ $tool->category->shortLabel() }}
                        </td>
                        <td class="py-3.5 px-4">
                            @if($tool->currentTeam)
                            <div class="font-semibold text-slate-900">{{ $tool->currentTeam->name }}</div>
                            <div class="text-xs text-slate-600">{{ $tool->currentTeam->leader_name }}</div>
                            @else
                            <span class="text-xs font-medium text-slate-600">Gudang Utama</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border {{ $tool->status->badge() }}">
                                {{ $tool->status->label() }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border {{ $tool->condition->badge() }}">
                                {{ $tool->condition->shortLabel() }}
                            </span>
                            @if($tool->isCalibrationOverdue())
                            <div class="text-[11px] font-semibold text-rose-800 mt-1">Lewat jadwal kalibrasi</div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-xs text-slate-700">
                            {{ $tool->last_audited_at?->translatedFormat('d M Y') ?? 'Belum pernah' }}
                        </td>
                        <td class="py-3.5 px-5 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('tools.show', $tool) }}" class="inline-flex items-center px-3 py-2 min-h-[44px] text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 rounded-lg border border-emerald-200 transition-colors">
                                    Detail
                                </a>
                                @if(Auth::user()?->isAdminGudang())
                                <a href="{{ route('tools.edit', $tool) }}" class="inline-flex items-center px-3 py-2 min-h-[44px] text-xs font-semibold text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-lg border border-slate-300 transition-colors">
                                    Ubah
                                </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-10 px-6 text-center">
                            <p class="text-sm font-semibold text-slate-800">
                                {{ request()->hasAny(['search', 'category', 'team_id', 'status']) ? 'Tidak ada peralatan yang sesuai filter.' : 'Belum ada peralatan teknisi terdaftar.' }}
                            </p>
                            <p class="text-xs text-slate-600 mt-1">
                                {{ request()->hasAny(['search', 'category', 'team_id', 'status']) ? 'Ubah filter atau klik reset untuk menampilkan semua alat.' : 'Klik tombol Daftarkan Peralatan untuk menambahkan alat kerja pertama.' }}
                            </p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($tools->hasPages())
        <div class="p-4 border-t border-slate-200 bg-slate-50">
            {{ $tools->links() }}
        </div>
        @endif
    </div>

    @if($tools->hasPages())
    <div class="md:hidden">
        {{ $tools->links() }}
    </div>
    @endif

</div>
@endsection
