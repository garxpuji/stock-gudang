@extends('layouts.app')
@section('title', 'Permintaan Barang')
@section('content')
<div class="space-y-5">
    <header class="flex flex-wrap justify-between items-center gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Permintaan Barang</h1>
            <p class="mt-1 text-sm text-slate-600">Pantau pengajuan, keputusan admin, dan serah terima.</p>
        </div>
        @if(auth()->user()->canHandleStockRequests())
            <a class="request-primary" href="{{ route('stock-requests.create') }}">+ Buat permintaan</a>
        @endif
    </header>
    <section class="request-card space-y-4">
        <form method="GET" class="flex gap-2" action="{{ route('stock-requests.index') }}">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <input class="request-input min-w-0" type="search" name="search" value="{{ request('search') }}" placeholder="Nomor, pemohon, tim, SPK, atau barang" aria-label="Cari permintaan">
            <button class="request-secondary">Cari</button>
            @if(request()->filled('search'))
                <a class="request-secondary" href="{{ route('stock-requests.index', request()->only('status')) }}">Reset</a>
            @endif
        </form>
        <nav class="flex flex-wrap gap-2" aria-label="Filter status">
            @foreach([null, ...\App\Enums\StockRequestStatus::cases()] as $status)
                @php($selected = request('status') === $status?->value)
                <a href="{{ route('stock-requests.index', ['status' => $status?->value, 'search' => request('search')]) }}"
                   @if($selected) aria-current="page" @endif
                   class="rounded-xl flex gap-2 items-center px-3 py-2 min-h-10 text-xs font-semibold {{ $selected ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                    {{ $status?->label() ?? 'Semua' }}
                    <span class="tabular-nums">{{ $status ? ($counts[$status->value] ?? 0) : $counts->sum() }}</span>
                </a>
            @endforeach
        </nav>
    </section>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xs divide-y divide-slate-100">
        <div class="hidden lg:grid grid-cols-12 px-5 py-3 gap-4 bg-slate-50 text-xs font-semibold text-slate-600">
            <span class="col-span-3">Nomor permintaan</span>
            <span class="col-span-4">Pemohon dan keperluan</span>
            <span class="col-span-2">Diajukan oleh</span>
            <span class="col-span-3">Status</span>
        </div>
        @forelse($requests as $row)
            <a href="{{ route('stock-requests.show', $row) }}" class="grid gap-3 lg:grid-cols-12 items-center px-5 py-4 hover:bg-emerald-50/50 text-sm text-slate-800 break-words">
                <div class="lg:col-span-3">
                    <span class="font-mono font-bold text-emerald-800">{{ $row->code }}</span>
                    <div class="text-xs text-slate-500 mt-1">{{ $row->created_at->format('d/m/Y H:i') }} · {{ $row->items_count }} jenis</div>
                </div>
                <div class="lg:col-span-4">
                    <span class="font-semibold">{{ $row->picked_up_by }}</span> · {{ $row->recipient_department_or_team }}
                    <div class="text-xs text-slate-600 mt-1">{{ $row->purpose }} {{ $row->reference_ticket_no ? '· '.$row->reference_ticket_no : '' }}</div>
                </div>
                <div class="lg:col-span-2"><span class="lg:hidden text-slate-500">Oleh </span>{{ $row->creator?->name ?? 'Teknisi pribadi' }}</div>
                <div class="lg:col-span-3 flex items-center justify-between gap-2">
                    <div>
                        <span class="inline-block rounded-lg px-2.5 py-1 text-xs font-semibold {{ $row->status->badge() }}">{{ $row->status->label() }}</span>
                        @if($row->stockOut || $row->reviewer)
                            <div class="text-xs text-slate-600 mt-1">{{ $row->stockOut?->transaction_code ?? $row->reviewer->name }}</div>
                        @endif
                    </div>
                    <span aria-hidden="true" class="text-slate-400 text-xl">›</span>
                </div>
            </a>
        @empty
            <div class="px-5 py-12 text-center text-sm text-slate-600">Tidak ada permintaan untuk ditampilkan.</div>
        @endforelse
    </div>
    {{ $requests->links() }}
</div>
@endsection
