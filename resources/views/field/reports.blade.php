@extends('layouts.app')
@section('title', 'Pemakaian material')
@section('content')
@php($labels = ['PENDING' => 'Menunggu verifikasi', 'POSTED' => 'Dibukukan', 'NONE' => 'Tanpa barang', 'REJECTED' => 'Ditolak'])
<div class="field-module">
    @include('field.navigation')
    @if ($unmatched->isNotEmpty())
        <section class="field-panel">
            <h2>Pekerjaan tanpa laporan final ({{ $unmatched->total() }})</h2>
            <ul class="divide-y divide-slate-200">@foreach ($unmatched as $job)
                <li class="py-2">{{ $job->source }} · <code>{{ $job->reference }}</code> · {{ $job->code }} · {{ $job->occurred_at }}</li>
            @endforeach</ul>
            {{ $unmatched->links() }}
        </section>
    @endif
    <section class="field-panel space-y-4">
        <h2>Laporan teknisi</h2>
        <form class="field-actions items-end" method="get" action="{{ route('field.reports') }}">
            <label>Status laporan<select name="status"><option value="">Semua status</option>
                @foreach($labels as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
            </select></label>
            <button class="field-primary">Tampilkan laporan</button>
        </form>
        @forelse ($reports as $report)
            @php($payload = json_decode($report->payload, true))
            <article class="space-y-2 border-t border-slate-200 pt-4">
                <div class="field-actions justify-between"><h3>{{ $report->kind === 'OTHER' ? ($payload['category'] ?? 'Pekerjaan lain') : $report->kind }} · <code>{{ $report->reference }}</code></h3><strong>{{ $labels[$report->status] }}</strong></div>
                <p>{{ $report->name }} ({{ $report->code }}) · {{ $report->occurred_at }}</p>
                @if ($report->location || $report->description)<p>{{ $report->location }}: {{ $report->description }}</p>@endif
                <p>Bukti: {{ $report->evidence }}</p>
                @foreach ($mirrors->get($report->id, []) as $mirror)
                    <p>Referensi untuk tindakan yang sama: <code>{{ $mirror['reference'] }}</code> · Bukti: {{ $mirror['evidence'] }}</p>
                @endforeach
                @foreach ($allocations->get($report->id, []) as $item)
                    <div class="field-actions"><span>{{ $item->sku }} · {{ $item->qty }} {{ $item->abbreviation }} {{ $item->serial_number }}</span>
                        <a href="{{ route('field.journal', ['q' => $item->transaction_code]) }}">Asal: {{ $item->transaction_code }}</a>
                    </div>
                @endforeach
                @if ($report->reason)<p>Alasan: {{ $report->reason }}</p>@endif
                @if ($report->status === 'PENDING' && $report->kind === 'OTHER' && in_array(auth()->user()->role, ['auditor','superadmin'], true))
                    <form method="post" action="{{ route('field.review', $report->id) }}" class="space-y-3">
                        @csrf
                        <label>Alasan keputusan<input name="reason" maxlength="1000" required></label>
                        <div class="field-actions"><button class="field-primary" name="decision" value="approve">Verifikasi pemakaian</button><button class="field-secondary" name="decision" value="reject">Tolak laporan</button></div>
                    </form>
                @endif
            </article>
        @empty <p class="field-empty">Belum ada laporan yang sesuai.</p>@endforelse
        {{ $reports->links() }}
    </section>
</div>
@endsection
