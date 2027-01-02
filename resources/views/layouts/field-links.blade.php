@php
    $mobile = $mobile ?? false;
    $links = [];
    if ($operator->canViewFieldInventory()) {
        $links[] = ['field.index', 'field.*', 'Saldo dan pemakaian', 'M4 19h16M6 15V9m6 6V4m6 11v-3'];
        $links[] = ['field-audits.index', 'field-audits.*', 'Audit Barang', 'M9 5H5v16h14V5h-4M9 3h6v4H9zM8 14l3 3 5-6'];
    }
    if ($operator->canAccessFieldMaster()) {
        $links[] = ['field-master.index', 'field-master.*', 'Teknisi dan limit', 'M4 20v-2a5 5 0 015-5h2a5 5 0 015 5v2M14 7a4 4 0 11-8 0 4 4 0 018 0M17 9h5m-5 4h5'];
    }
    if ($operator->isStaffGudang()) {
        $links[] = ['field.recoveries', 'field.recoveries*', 'Terima tarikan', 'M4 5v6h6M4 11l5-5a7 7 0 11-1 11'];
    }
@endphp
@if (! $mobile)
    <div class="space-y-1 pt-3">
        <div class="text-[11px] font-bold text-slate-600 uppercase tracking-wider px-3 mb-1.5">Barang Lapangan</div>
@endif
@foreach ($links as [$route, $pattern, $label, $icon])
    @php($active = request()->routeIs($pattern))
    <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
        @class([
            'flex items-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-emerald-700',
            'flex-1 flex-col justify-center gap-1 py-2 min-h-[52px] text-xs font-semibold' => $mobile,
            'gap-3 px-3 py-2.5 min-h-11 rounded-xl text-sm font-medium' => ! $mobile,
            'bg-emerald-50 text-emerald-900 font-semibold' => $active,
            'text-slate-700 hover:bg-slate-100' => ! $active,
        ])>
        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icon }}"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@endforeach
@if (! $mobile)
    </div>
@endif
