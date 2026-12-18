@props(['report' => null, 'label' => 'Export Laporan'])

@php
    $options = $report ? [
        'excel' => 'Export Excel (.xlsx)',
        'pdf' => 'Export PDF (.pdf)',
    ] : [
        'products' => 'Stok Tersedia',
        'stock-out' => 'Barang Keluar',
        'returns' => 'Barang Kembali',
        'damaged-goods' => 'Barang Rusak',
        'tools' => 'Inventaris Alat',
        'tool-audits' => 'Audit Peralatan',
    ];
    $placeholder = $report ? 'Cari format…' : 'Cari laporan…';
@endphp

<div class="relative" x-data="reportMenu" @click.outside="open = false"
     @keydown.escape.stop="open = false; $refs.trigger.focus()">
    <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open"
            class="inline-flex w-full items-center justify-center gap-1.5 min-h-[44px] px-3.5 py-2.5 rounded-xl bg-white hover:bg-emerald-50 text-slate-800 border border-slate-300 font-semibold text-sm cursor-pointer focus-visible:ring-2 focus-visible:ring-emerald-700">
        <svg class="size-4 shrink-0 text-emerald-700" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0 0-4-4m4 4 4-4M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>
        </svg>
        {{ $label }}
        <svg class="size-3.5 shrink-0 transition-transform {{ $report ? '' : 'hidden sm:block' }}" :class="{ 'rotate-180': open }" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <div x-show="open" x-cloak x-transition x-ref="panel"
         class="absolute z-30 mt-2 max-w-[calc(100vw-2rem)] {{ $report ? 'w-56' : 'w-80' }} p-2 rounded-xl border border-slate-200 bg-white shadow-lg text-xs font-semibold text-slate-800">
        <input x-ref="search" type="search" x-model="query" aria-label="{{ $placeholder }}" placeholder="{{ $placeholder }}"
               class="mb-1 w-full min-h-10 rounded-lg bg-slate-50 border border-slate-200 px-3 text-base sm:text-sm font-normal focus:outline-none focus:ring-2 focus:ring-emerald-600">
        @foreach($options as $key => $name)
            @if($report)
                <a x-show="matches(@js($name))" href="{{ route('export.'.$report, array_merge(request()->query(), ['type' => $key])) }}"
                   @if($key === 'pdf') target="_blank" rel="noopener" @endif
                   class="flex items-center px-3 py-2.5 min-h-[44px] rounded-lg hover:bg-emerald-50 hover:text-emerald-900">
                    {{ $name }}
                </a>
            @else
                <div x-show="matches(@js($name))" class="flex items-center justify-between gap-1 p-2 rounded-lg hover:bg-slate-50">
                    <span>{{ $name }}</span>
                    <div class="flex items-center gap-1.5">
                        <a href="{{ route('export.'.$key, ['type' => 'excel']) }}" aria-label="{{ $name }} Excel"
                           class="px-2.5 py-1.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100">Excel</a>
                        <a href="{{ route('export.'.$key, ['type' => 'pdf']) }}" target="_blank" rel="noopener" aria-label="{{ $name }} PDF"
                           class="px-2.5 py-1.5 rounded bg-slate-100 border border-slate-200 hover:bg-slate-200">PDF</a>
                    </div>
                </div>
            @endif
        @endforeach
        <p x-show="!@js(array_values($options)).some(name => matches(name))" class="py-4 text-center font-normal text-slate-600">Tidak ada pilihan yang cocok.</p>
    </div>
</div>
