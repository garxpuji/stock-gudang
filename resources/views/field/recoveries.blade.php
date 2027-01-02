@extends('layouts.app')
@section('title', 'Retur dan tarikan')
@section('content')
<div class="field-module">
    @include('field.navigation')
    <section class="field-panel">
        <h2>Retur bawaan yang belum diterima</h2>
        @forelse ($notices as $notice)
            <div class="field-actions justify-between border-t border-slate-200 py-3">
                <div><strong>{{ $notice->name }} · {{ $notice->code }} · {{ $notice->transaction_code }}</strong>
                    <p>{{ $notice->sku }} {{ $notice->serial_number }} · {{ $notice->qty }} {{ $notice->abbreviation }} · {{ $notice->condition === 'GOOD' ? 'Sisa baik' : 'Rusak' }}</p></div>
                @if(auth()->user()->canAccessWarehouse())<a class="field-secondary" href="{{ route('returns.create', ['outbound_id' => $notice->outbound_id]) }}">Periksa retur</a>@endif
            </div>
        @empty <p class="field-empty">Tidak ada pengajuan retur yang menunggu penerimaan.</p>@endforelse
        {{ $notices->links() }}
    </section>
    <section class="field-panel space-y-3">
        <h2>Perangkat lama pelanggan</h2>
        <p>Penerimaan perangkat tarikan tidak menambah stok layak pakai atau mengurangi saldo perangkat baru.</p>
        @forelse ($devices as $device)
            <article class="space-y-3 border-t border-slate-200 pt-4">
                <h3>{{ $device->name }} · {{ $device->code }} · {{ $device->reference }}</h3>
                <p>SN: <code>{{ $device->serial_number }}</code></p>
                @if ($device->status === 'PENDING')
                    @if(auth()->user()->canHandleStockRequests())
                        <form class="field-grid" method="post" action="{{ route('field.receive', $device->id) }}">
                            @csrf
                            <label>SN pada perangkat<input required name="serial_number" maxlength="255" autocomplete="off"></label>
                            <label>Nomor bukti penerimaan<input required name="receipt" maxlength="255"></label>
                            <button class="field-primary">Terima perangkat tarikan</button>
                        </form>
                    @else <p>Menunggu penerimaan gudang</p>@endif
                @else <p>Diterima {{ $device->received_at }} · {{ $device->receipt }}</p>@endif
            </article>
        @empty <p class="field-empty">Belum ada perangkat tarikan dari laporan penggantian.</p>@endforelse
        {{ $devices->links() }}
    </section>
</div>
@endsection
