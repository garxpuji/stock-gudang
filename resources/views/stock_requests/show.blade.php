@extends('layouts.app')
@section('title', $stockRequest->code)
@section('content')
@php
    use App\Enums\StockRequestStatus as Status;
    $actor = auth()->user();
    $canDispatch = $actor->canHandleStockRequests() && $stockRequest->status === Status::APPROVED;
@endphp
<div class="max-w-6xl mx-auto space-y-5 text-sm text-slate-800">
    <header class="space-y-2">
        <a href="{{ route('stock-requests.index') }}" class="text-emerald-800 font-semibold hover:underline">← Permintaan Barang</a>
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-bold tracking-tight">{{ $stockRequest->code }}</h1>
            <span class="rounded-lg px-3 py-1.5 text-xs font-semibold {{ $stockRequest->status->badge() }}">{{ $stockRequest->status->label() }}</span>
        </div>
    </header>
    <div class="grid gap-5 lg:grid-cols-3 items-start">
        <div class="lg:col-span-2 space-y-5 min-w-0">
            <section class="request-card space-y-4 break-words">
                <h2 class="text-base font-bold">Data pemohon</h2>
                <dl class="grid sm:grid-cols-2 gap-4">
                    <div><dt class="text-xs text-slate-500">Nama pemohon</dt><dd class="mt-1 font-semibold">{{ $stockRequest->picked_up_by }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Tim / divisi</dt><dd class="mt-1">{{ $stockRequest->recipient_department_or_team }} · {{ $stockRequest->recipient_type->value }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Nomor SPK / tiket</dt><dd class="mt-1">{{ $stockRequest->reference_ticket_no ?? 'Tidak ada' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Kontak</dt><dd class="mt-1">{{ $stockRequest->recipient_phone ?? 'Tidak ada' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Keperluan</dt><dd class="mt-1">{{ $stockRequest->purpose }}</dd></div>
                    @if($stockRequest->keterangan_pengeluaran)
                        <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Catatan</dt><dd>{{ $stockRequest->keterangan_pengeluaran }}</dd></div>
                    @endif
                </dl>
            </section>
            @if($stockRequest->technician_id && in_array($stockRequest->status, [Status::PENDING, Status::APPROVED], true))
                <section class="request-card space-y-3 break-words">
                    <h2 class="text-base font-bold">Jatah pribadi</h2>
                    <p class="text-slate-700">Jumlah aktif mencakup permintaan ini dan pengajuan lain dari PSB atau MTC yang belum diserahkan.</p>
                    @forelse($quotas as $quota)
                        <div class="border-t border-slate-200 pt-3 space-y-2">
                            <h3 class="font-mono font-semibold">{{ $quota['code'] }}</h3>
                            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 tabular-nums">
                                <div><dt class="text-slate-600">Batas</dt><dd>{{ $quota['limit_qty'] }} {{ $quota['unit'] }}</dd></div>
                                <div><dt class="text-slate-600">Dibawa</dt><dd>{{ $quota['balance_qty'] }} {{ $quota['unit'] }}</dd></div>
                                <div><dt class="text-slate-600">Aktif</dt><dd>{{ $quota['active_qty'] }} {{ $quota['unit'] }}</dd></div>
                                <div><dt class="text-slate-600">Bisa diminta</dt><dd class="font-semibold">{{ $quota['available_qty'] }} {{ $quota['unit'] }}</dd></div>
                            </dl>
                        </div>
                    @empty
                        <p role="alert">Kelompok barang tidak ditemukan. Periksa pengaturan batas sebelum melanjutkan.</p>
                    @endforelse
                </section>
            @endif
            <section class="request-card">
                <h2 class="text-base font-bold pb-3">Barang yang diminta</h2>
                @foreach($stockRequest->items as $item)
                    @php($product = $item->product)
                    <div class="py-4 border-t border-slate-100 space-y-3">
                        <div class="flex justify-between gap-4 items-start">
                            <div class="min-w-0 break-words">
                                <p class="text-xs font-mono text-slate-500">{{ $product->sku }}</p>
                                <p class="font-semibold mt-1">{{ $product->name }}</p>
                                @if($item->notes)<p class="text-slate-600">{{ $item->notes }}</p>@endif
                            </div>
                            <span class="shrink-0 font-bold tabular-nums">{{ (float) $item->qty }} {{ $product->unit->abbreviation }}</span>
                        </div>
                        @if(in_array($stockRequest->status, [Status::DRAFT, Status::PENDING, Status::APPROVED]))
                            <div class="text-xs text-slate-600 flex flex-wrap gap-x-4 gap-y-1">
                                <span>Fisik {{ (float) $product->stock }}</span>
                                <span>Dicadangkan {{ (float) $product->reserved_stock }}</span>
                                <span class="font-semibold {{ $stockRequest->status !== Status::APPROVED && $product->available_stock < $item->qty ? 'text-rose-700' : 'text-emerald-800' }}">Bebas {{ $product->available_stock }}</span>
                            </div>
                        @endif
                        @if($canDispatch && $product->has_serial_number)
                            @php($selectedIds = array_map('strval', (array) old('serials.'.$product->id, [])))
                            <fieldset class="space-y-2 rounded-xl bg-slate-50 p-3" x-data="{ search: '', selected: @js($selectedIds) }">
                                <legend class="text-xs font-bold">Pilih {{ (int) $item->qty }} nomor seri · <span x-text="selected.length"></span> dipilih</legend>
                                <input type="search" x-model="search" class="request-input" placeholder="Cari nomor seri atau MAC" aria-label="Cari nomor seri atau MAC">
                                <div class="max-h-56 overflow-y-auto">
                                    @forelse($product->availableSerials as $serial)
                                        <label class="flex items-center gap-3 py-2.5 font-mono text-xs break-all" x-show="$el.textContent.toLowerCase().includes(search.toLowerCase())">
                                            <input type="checkbox" form="handover" name="serials[{{ $product->id }}][]" value="{{ $serial->id }}" x-model="selected" class="size-4 shrink-0 accent-emerald-700">
                                            {{ $serial->serial_number }} {{ $serial->mac_address }}
                                        </label>
                                    @empty
                                        <p class="text-rose-700">Tidak ada nomor seri yang tersedia.</p>
                                    @endforelse
                                </div>
                            </fieldset>
                        @endif
                    </div>
                @endforeach
            </section>
        </div>
        <aside class="space-y-5 min-w-0">
            <section class="request-card space-y-3">
                @if($stockRequest->canEdit($actor))
                    <h2 class="font-bold text-base">Periksa draft</h2>
                    <a class="request-secondary w-full" href="{{ route('stock-requests.edit', $stockRequest) }}">Edit draft</a>
                    <form action="{{ route('stock-requests.submit', $stockRequest) }}" method="POST">@csrf
                        <button class="request-primary w-full">Kirim ke admin</button>
                    </form>
                @elseif($stockRequest->canReview($actor))
                    <h2 class="font-bold text-base">Keputusan admin</h2>
                    <p class="text-slate-600">Persetujuan mencadangkan semua barang dalam permintaan ini.</p>
                    <form method="POST" action="{{ route('stock-requests.approve', $stockRequest) }}">@csrf
                        <button class="request-primary w-full">Setujui permintaan</button>
                    </form>
                    @include('stock_requests.reason', ['action' => 'reject', 'label' => 'Tolak permintaan'])
                @elseif($canDispatch)
                    <h2 class="font-bold text-base">Serah terima</h2>
                    <p class="text-slate-600">Cocokkan penerima dan barang. Stok akan berkurang setelah konfirmasi.</p>
                    <form id="handover" method="POST" action="{{ route('stock-requests.dispatch', $stockRequest) }}" x-on:submit="if (!confirm('Barang sudah diserahkan ke pemohon? Stok akan dikurangi.')) $event.preventDefault()">@csrf
                        @if($stockRequest->technician_id)
                            <label class="block font-semibold cursor-pointer" for="technician_code">Kode teknisi pada kartu identitas</label>
                            <input id="technician_code" name="technician_code" type="text" class="request-input mt-2 mb-3 font-mono border-slate-500" required maxlength="255" autocomplete="off" aria-describedby="code-hint" @error('technician_code') aria-invalid="true" @enderror>
                            <p id="code-hint" class="mb-3 text-slate-700">Periksa identitas asli. Hanya pemohon yang boleh mengambil barang ini.</p>
                            @error('technician_code')<p role="alert" class="mb-3 text-rose-800">{{ $message }}</p>@enderror
                        @endif
                        <button class="request-primary w-full">Konfirmasi serah terima</button>
                    </form>
                @elseif($stockRequest->stockOut)
                    <h2 class="font-bold text-base">Bukti pengeluaran</h2>
                    <a class="request-secondary w-full" href="{{ route('stock-out.show', $stockRequest->stockOut) }}">{{ $stockRequest->stockOut->transaction_code }}</a>
                    <a class="request-primary w-full" target="_blank" href="{{ route('stock-out.print', $stockRequest->stockOut) }}">Cetak surat jalan</a>
                @else
                    <p class="text-slate-700 break-words">{{ match($stockRequest->status) {
                        Status::PENDING => 'Menunggu keputusan admin gudang yang berbeda dari pembuat permintaan.',
                        Status::APPROVED => 'Barang sudah dicadangkan. Staf gudang dapat melakukan serah terima.',
                        Status::DRAFT => 'Draft belum dikirim oleh pembuat permintaan.',
                        default => $stockRequest->logs->last()?->note,
                    } }}</p>
                @endif
                @if($stockRequest->canCancel($actor))
                    @include('stock_requests.reason', ['action' => 'cancel', 'label' => 'Batalkan permintaan'])
                @endif
            </section>
            <section class="request-card">
                <h2 class="text-base font-bold mb-4">Riwayat permintaan</h2>
                <ol class="space-y-4">
                    @foreach($stockRequest->logs as $log)
                        <li class="border-l-2 border-emerald-600 pl-3 break-words">
                            <p class="font-semibold">{{ $log->status === Status::DRAFT ? $log->note : $log->status->label() }}</p>
                            <p class="text-slate-700">{{ $log->actor?->name ?? $stockRequest->picked_up_by }}</p>
                            <p class="text-xs text-slate-500">{{ $log->created_at->format('d/m/Y H:i:s') }} WIB</p>
                            @if($log->note && $log->status !== Status::DRAFT)<p class="mt-1">{{ $log->note }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </aside>
    </div>
</div>
@endsection
