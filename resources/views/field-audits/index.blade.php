@extends('layouts.app')
@section('title', 'Pemeriksaan fisik teknisi')
@section('content')
@php($labels = \App\Services\FieldAudit::LABELS)
<div class="field-module">
    @include('field.navigation')

    @if(in_array(auth()->user()->role, ['auditor', 'superadmin'], true))
        <section class="field-panel">
            <h2>Catat hitung fisik</h2>
            @if($technicians->isEmpty() || $products->isEmpty())
                <p class="field-empty">Minta admin melengkapi data teknisi dan barang sebelum pemeriksaan.</p>
            @else
                <form method="post" action="{{ route('field-audits.store') }}" class="space-y-4">
                    @csrf
                    <div class="field-grid">
                        <label>Teknisi
                            <select name="technician_id" required>
                                <option value="">Pilih pemegang barang</option>
                                @foreach($technicians as $person)
                                    <option value="{{ $person->id }}" @selected(old('technician_id', $technician) == $person->id)>{{ $person->name }} · {{ $person->code }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Barang dan satuan
                            <select name="product_id" required>
                                <option value="">Pilih barang</option>
                                @foreach($products as $product)
                                    <option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->name }} · {{ $product->sku }} ({{ $product->abbreviation }}){{ $product->has_serial_number ? ' · Berseri' : '' }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Jumlah fisik
                            <input type="number" name="physical_qty" step="0.01" min="0" required value="{{ old('physical_qty') }}">
                        </label>
                    </div>
                    <div class="field-grid">
                        <label>Nomor seri perangkat, satu per baris
                            <textarea name="serials" maxlength="30000" rows="3">{{ old('serials') }}</textarea>
                        </label>
                        <label>Referensi bukti pemeriksaan
                            <textarea name="evidence" required maxlength="2000" rows="3">{{ old('evidence') }}</textarea>
                        </label>
                    </div>
                    <p>Isi 0 hanya jika Anda sudah memeriksa barang dan tidak menemukannya. Sistem membandingkan hasil dengan saldo saat Anda menyimpan.</p>
                    <button class="field-primary">Simpan hasil hitung</button>
                </form>
            @endif
        </section>
    @endif

    <section class="field-panel space-y-4">
        <h2>Pemeriksaan dan temuan</h2>
        <form class="field-actions items-end" method="get" action="{{ route('field-audits.index') }}">
            <label>Teknisi
                <select name="technician">
                    <option value="">Semua teknisi</option>
                    @foreach($technicians as $person)
                        <option value="{{ $person->id }}" @selected($technician == $person->id)>{{ $person->name }} · {{ $person->code }}</option>
                    @endforeach
                </select>
            </label>
            <label><input type="checkbox" name="pending" value="1" @checked(request()->boolean('pending'))> Hanya temuan yang belum selesai</label>
            <button class="field-secondary">Terapkan filter</button>
        </form>
        @if($audits->isEmpty())
            <p class="field-empty">Belum ada pemeriksaan yang sesuai. Barang yang belum diperiksa tidak dianggap hilang.</p>
        @else
            <table class="field-table" aria-label="Hasil hitung fisik">
                <thead><tr><th>Pemeriksaan</th><th>Teknisi</th><th>Barang</th><th>Buku</th><th>Fisik</th><th>Selisih</th><th>Status</th></tr></thead>
                <tbody>
                @foreach($audits as $item)
                    <tr>
                        <td data-label="Pemeriksaan"><a href="{{ route('field-audits.show', $item->id) }}">AUD-{{ $item->id }}</a><p>{{ $item->checked_at }}</p></td>
                        <td data-label="Teknisi">{{ $item->technician }} <code>{{ $item->code }}</code></td>
                        <td data-label="Barang">{{ $item->product }} <code>{{ $item->sku }}</code></td>
                        <td data-label="Buku">{{ $item->book_qty }} {{ $item->unit }}</td>
                        <td data-label="Fisik">{{ $item->physical_qty }} {{ $item->unit }}</td>
                        <td data-label="Selisih">{{ $item->finding ? $labels[$item->finding] : 'Cocok' }} @if($item->physical_qty != $item->book_qty){{ abs(round($item->physical_qty - $item->book_qty, 2)) }} {{ $item->unit }}@endif</td>
                        <td data-label="Status">{{ $labels[$item->status] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $audits->links() }}
        @endif
    </section>

    <section class="field-panel space-y-4">
        <h2>Riwayat periode</h2>
        @if(in_array(auth()->user()->role, ['supervisor', 'superadmin'], true) && $technicians->isNotEmpty())
            <details @if(old('closed_through')) open @endif>
                <summary>Tutup periode teknisi</summary>
                <form method="post" action="{{ route('field-audits.close') }}" class="space-y-4">
                    @csrf
                    <p>Penutupan mengunci pencatatan sampai akhir tanggal yang dipilih ({{ config('app.timezone') }}). Koreksi berikutnya harus merujuk periode asal.</p>
                    <div class="field-grid">
                        <label>Teknisi yang akan ditutup periodenya
                            <select name="technician_id" required>
                                <option value="">Pilih teknisi</option>
                                @foreach($technicians as $person)
                                    <option value="{{ $person->id }}" @selected(old('technician_id', $technician) == $person->id)>{{ $person->name }} · {{ $person->code }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Tutup sampai tanggal
                            <input type="date" name="closed_through" required max="{{ today()->subDay()->toDateString() }}" value="{{ old('closed_through') }}">
                        </label>
                        <label>Catatan rekonsiliasi
                            <input name="note" required maxlength="2000" value="{{ old('note') }}">
                        </label>
                    </div>
                    <button class="field-primary">Tutup periode</button>
                </form>
            </details>
        @endif
        @if($periods->isEmpty())
            <p class="field-empty">Belum ada periode yang ditutup untuk pilihan ini.</p>
        @else
            <table class="field-table" aria-label="Daftar periode tertutup">
                <thead><tr><th>Teknisi</th><th>Sampai</th><th>Supervisor</th><th>Waktu penutupan</th><th>Catatan</th></tr></thead>
                <tbody>
                @foreach($periods as $period)
                    <tr>
                        <td data-label="Teknisi">{{ $period->technician }} <code>{{ $period->code }}</code></td>
                        <td data-label="Sampai">{{ $period->closed_through }}</td>
                        <td data-label="Supervisor">{{ $period->supervisor }}</td>
                        <td data-label="Waktu penutupan">{{ $period->closed_at }} {{ $period->timezone }}</td>
                        <td data-label="Catatan">{{ $period->note }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $periods->links() }}
        @endif
    </section>
</div>
@endsection
