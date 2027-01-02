@extends('layouts.app')
@section('title', 'Jurnal barang lapangan')
@section('content')
<div class="field-module">
    @include('field.navigation')
    <form class="field-panel space-y-4" method="get" action="{{ route('field.journal') }}">
        <div class="field-grid">
            <label>Cari bukti, SKU, SN atau MAC<input type="search" name="q" value="{{ request('q') }}" maxlength="255"></label>
            <label>Jenis transaksi<select name="kind"><option value="">Semua jenis</option>
                @foreach ($types + ['PSB' => 'Pasang baru', 'MTC' => 'Maintenance', 'OTHER' => 'Pekerjaan lain'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('kind') === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label>Dibukukan mulai<input type="date" name="from" value="{{ request('from') }}"></label>
            <label>Sampai tanggal<input type="date" name="to" value="{{ request('to') }}"></label>
            @include('field.selectors')
        </div>
        <div class="field-actions"><button class="field-primary">Cari transaksi</button><a class="field-secondary" href="{{ route('field.journal') }}">Hapus filter</a>
            @if ($entries->isNotEmpty())<a class="field-secondary" href="{{ route('field.export', $filters) }}" download>Unduh hasil CSV</a>@endif
        </div>
    </form>
    @if ($outbound)
        <section class="field-panel space-y-3">
            <h2>{{ $outbound->transaction_code }} · {{ $outbound->picked_up_by }} ({{ $outbound->technician_code }})</h2>
            <p>{{ $outbound->operator }} menyerahkan barang pada {{ $outbound->transaction_date }}. Permintaan {{ $outbound->code }} untuk {{ $outbound->purpose }}.</p>
            <table class="field-table" aria-label="Sisa per barang dari bukti keluar">
                <thead><tr><th>SKU dan satuan</th><th>Diserahkan</th><th>Terpakai</th><th>Kembali</th><th>Koreksi</th><th>Sisa</th></tr></thead>
                <tbody>
                    @foreach ($totals as $total)
                        <tr>
                            <td data-label="SKU dan satuan"><code>{{ $total->sku }}</code> ({{ $total->abbreviation }})</td>
                            <td data-label="Diserahkan">{{ $total->issued }}</td><td data-label="Terpakai">{{ $total->used_qty }}</td>
                            <td data-label="Kembali">{{ $total->returned_qty }}</td><td data-label="Koreksi">{{ $total->adjusted }}</td>
                            <td data-label="Sisa"><strong>{{ $total->remaining }} {{ $total->abbreviation }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
    <section class="field-panel">
        <h2>Mutasi saldo pribadi</h2>
        @if ($entries->isEmpty())<p class="field-empty">Tidak ada transaksi yang sesuai. Coba cari nomor pengeluaran atau periksa rentang tanggal.</p>
        @else
        <table class="field-table" aria-label="Mutasi dan bukti asal">
            <thead><tr><th>Waktu dan teknisi</th><th>Barang</th><th>Perubahan</th><th>Bukti asal</th><th>Tujuan aktual</th></tr></thead>
            <tbody>@foreach ($entries as $row)
                <tr>
                    <td data-label="Waktu dan teknisi">{{ $row->created_at }}<strong class="block">{{ $row->name }}</strong><code>{{ $row->code }}</code></td>
                    <td data-label="Barang">{{ $row->product }}<code class="block">{{ $row->sku }}</code>
                        @foreach ([$row->serial_number, $row->mac_address] as $identifier)
                            @if ($identifier)<a href="{{ route('field.journal', ['q' => $identifier]) }}"><code>{{ $identifier }}</code></a>@endif
                        @endforeach
                    </td>
                    <td data-label="Perubahan"><strong>{{ $row->qty > 0 ? '+' : '' }}{{ number_format($row->qty, 2, ',', '.') }} {{ $row->abbreviation }}</strong><p>{{ $types[$row->kind] }}</p></td>
                    <td data-label="Bukti asal">
                        @if ($row->origin)
                            <a href="{{ route('field.journal', ['q' => $row->origin]) }}"><code>{{ $row->origin }}</code></a>
                            <p>{{ $row->request_code }} · {{ $row->picked_up_by }}</p><p>Rencana: {{ $row->purpose }}</p>
                            @if(auth()->user()->canAccessWarehouse())<a href="{{ route('stock-out.show', $row->outbound_id) }}">Bukti serah terima</a>@endif
                        @else {{ $row->reference }} @endif
                    </td>
                    <td data-label="Tujuan aktual">
                        @if ($row->report_id)<a href="{{ route('field.reports', ['report' => $row->report_id]) }}">{{ $row->work === 'OTHER' ? 'Lainnya' : $row->work }} · {{ $row->reference }}</a><p>{{ $row->occurred_at }}</p>
                        @elseif ($row->kind === 'RETURN') {{ $row->reference }}<p>{{ $row->qc_status === 'GOOD' ? 'Layak pakai' : 'Karantina' }}</p>
                        @elseif ($row->kind === 'ISSUE') Diterima teknisi
                        @elseif ($row->kind === 'ADJUST' && preg_match('/^AUD-(\d+)$/', $row->reference, $audit))
                            <a href="{{ route('field-audits.show', $audit[1]) }}">{{ $row->reference }}</a>
                        @else {{ $row->reference }} <p>{{ $row->evidence }}</p>@endif
                    </td>
                </tr>
            @endforeach</tbody>
        </table>
        {{ $entries->links() }}
        @endif
    </section>
</div>
@endsection
