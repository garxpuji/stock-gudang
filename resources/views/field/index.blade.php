@extends('layouts.app')
@section('title', 'Saldo dan pemakaian')
@section('content')
<div class="field-module">
    @include('field.navigation')
    <section class="field-panel">
        <h2>Barang yang masih dibawa</h2>
        <form method="get" action="{{ route('field.index') }}" class="space-y-4 mb-5">
            <div class="field-grid">@include('field.selectors')</div>
            <div class="field-actions"><button class="field-primary">Tampilkan saldo</button><a class="field-secondary" href="{{ route('field.index') }}">Hapus filter</a></div>
        </form>
        @if ($balances->isEmpty())
            <p class="field-empty">Tidak ada saldo yang sesuai. Barang masuk ke saldo pribadi setelah petugas menyerahkannya kepada pemohon.</p>
        @else
            <table class="field-table" aria-label="Saldo per teknisi dan produk">
                <thead><tr><th>Teknisi</th><th>Barang</th><th>Saldo buku</th><th>Pemeriksaan</th><th>Riwayat</th></tr></thead>
                <tbody>
                @foreach ($balances as $row)
                    @php($check = $checks->get($row->technician_id.':'.$row->product_id))
                    <tr>
                        <td data-label="Teknisi"><strong>{{ $row->name }}</strong><code class="block">{{ $row->code }}</code></td>
                        <td data-label="Barang">{{ $row->product }}<code class="block">{{ $row->sku }}</code></td>
                        <td data-label="Saldo buku"><strong>{{ number_format($row->balance, 2, ',', '.') }} {{ $row->abbreviation }}</strong></td>
                        <td data-label="Pemeriksaan">
                            @if (!$check) Belum diperiksa
                            @else
                                <a href="{{ route('field-audits.show', $check->id) }}">{{ $check->last_entry_id != $row->last_entry ? 'Ada mutasi baru' : ($check->finding ? 'Lihat temuan' : 'Cocok') }}</a>
                            @endif
                        </td>
                        <td><a class="field-secondary" href="{{ route('field.journal', ['technician' => $row->technician_id, 'product' => $row->product_id]) }}">Telusuri barang</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $balances->links() }}
        @endif
    </section>
</div>
@endsection
