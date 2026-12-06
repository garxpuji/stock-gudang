@extends('exports.pdf.layout')

@section('title', 'Laporan Rekap Audit Peralatan Teknisi')
@section('report_title', 'Laporan Rekap Audit Peralatan Teknisi')

@section('filters')
@if(!empty($activeFilters))
<div class="filters-banner">
    <strong>Filter Aktif:</strong> {{ implode(' | ', $activeFilters) }}
</div>
@endif
@endsection

@section('content')
<table class="data-table">
    <thead>
        <tr>
            <th class="text-center" style="width: 4%;">No</th>
            <th style="width: 12%;">Kode Audit</th>
            <th style="width: 11%;">Tanggal</th>
            <th style="width: 14%;">Tim Teknisi</th>
            <th style="width: 11%;">Kode Aset</th>
            <th style="width: 16%;">Nama Peralatan</th>
            <th style="width: 10%;">Keberadaan</th>
            <th style="width: 10%;">Kondisi</th>
            <th style="width: 12%;">Tindak Lanjut</th>
        </tr>
    </thead>
    <tbody>
        @php $no = 1; @endphp
        @forelse($audits as $audit)
            @foreach($audit->items as $item)
            <tr>
                <td class="text-center">{{ $no++ }}</td>
                <td class="font-mono">{{ $audit->audit_code }}</td>
                <td>{{ $audit->audited_at->format('d/m/Y H:i') }}</td>
                <td>{{ $audit->team?->name }}</td>
                <td class="font-mono">{{ $item->tool?->asset_code }}</td>
                <td>{{ $item->tool?->name }}</td>
                <td>{{ $item->presence_status->label() }}</td>
                <td>{{ $item->condition_status?->shortLabel() ?? '-' }}</td>
                <td>{{ $item->followup_status->label() }}</td>
            </tr>
            @endforeach
        @empty
        <tr>
            <td colspan="9" class="text-center">Tidak ada data audit untuk filter yang dipilih.</td>
        </tr>
        @endforelse
    </tbody>
</table>
@endsection
