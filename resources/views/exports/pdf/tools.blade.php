@extends('exports.pdf.layout')

@section('title', 'Laporan Inventaris Peralatan Teknisi')
@section('report_title', 'Laporan Inventaris Peralatan Teknisi')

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
            <th style="width: 10%;">Kode Aset</th>
            <th style="width: 20%;">Nama Peralatan</th>
            <th style="width: 11%;">Kategori</th>
            <th style="width: 13%;">Merek / Model</th>
            <th style="width: 11%;">Serial Number</th>
            <th style="width: 12%;">Tim Pemegang</th>
            <th style="width: 9%;">Status</th>
            <th style="width: 10%;">Kondisi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($tools as $idx => $tool)
        <tr>
            <td class="text-center">{{ $idx + 1 }}</td>
            <td class="font-mono">{{ $tool->asset_code }}</td>
            <td><strong>{{ $tool->name }}</strong></td>
            <td>{{ $tool->category->shortLabel() }}</td>
            <td>{{ trim(($tool->brand ?? '').' '.($tool->model ?? '')) ?: '-' }}</td>
            <td class="font-mono">{{ $tool->serial_number ?: '-' }}</td>
            <td>{{ $tool->currentTeam?->name ?? 'Gudang Utama' }}</td>
            <td>{{ $tool->status->label() }}</td>
            <td>{{ $tool->condition->shortLabel() }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="9" class="text-center">Tidak ada data peralatan untuk filter yang dipilih.</td>
        </tr>
        @endforelse
    </tbody>
</table>
@endsection
