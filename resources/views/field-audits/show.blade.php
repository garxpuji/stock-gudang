@extends('layouts.app')
@section('title', 'Pemeriksaan AUD-'.$item->id)
@section('content')
@php($labels = \App\Services\FieldAudit::LABELS)
<div class="field-module">
    @include('field.navigation')
    <div class="field-actions">
        <a class="field-secondary" href="{{ route('field-audits.index', ['technician' => $item->technician_id]) }}">Semua pemeriksaan teknisi</a>
        <a href="{{ route('field.journal', ['technician' => $item->technician_id, 'product' => $item->product_id]) }}">Telusuri jurnal barang</a>
    </div>
    <section class="field-panel space-y-4">
        <h2>{{ $item->technician }} · {{ $item->code }}</h2>
        <p>{{ $item->auditor }} memeriksa {{ $item->product }} (<code>{{ $item->sku }}</code>) pada {{ $item->checked_at }} {{ config('app.timezone') }}.</p>
        <table class="field-table" aria-label="Perbandingan buku dan fisik">
            <thead><tr><th>Sumber</th><th>Jumlah</th><th>Nomor seri</th></tr></thead>
            <tbody>
            @foreach(['book' => 'Saldo buku', 'physical' => 'Hitung fisik'] as $key => $label)
                <tr>
                    <td data-label="Sumber">{{ $label }}</td>
                    <td data-label="Jumlah">{{ $item->{$key.'_qty'} }} {{ $item->unit }}</td>
                    <td data-label="Nomor seri"><code>{{ implode(', ', json_decode($item->{$key.'_serials'}, true)) ?: 'Tidak ada' }}</code></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="field-grid">
            <div><h3>Selisih fisik terhadap buku</h3>{{ round($item->physical_qty - $item->book_qty, 2) }} {{ $item->unit }} · {{ $labels[$item->finding ?? 'MATCH'] }}</div>
            <div><h3>Status</h3>{{ $labels[$item->status] }}</div>
            <div><h3>Bukti pemeriksaan</h3>{{ $item->evidence }}</div>
        </div>
        @if($item->proposed_by)
            <p><strong>Usulan:</strong> {{ $item->adjust ? 'Sesuaikan saldo teknisi sebesar selisih hitung fisik.' : 'Selesaikan tanpa mengubah saldo.' }}
                @if($item->origin_period_id) Periode asal sampai {{ $periods->firstWhere('id', $item->origin_period_id)->closed_through }}. @endif
            </p>
        @endif
        @foreach($entries as $entry)
            <p><strong>Koreksi {{ $entry->transaction_code }}</strong> · {{ $entry->qty }} {{ $item->unit }} {{ $entry->serial_number }} · {{ $entry->created_at }}</p>
        @endforeach
    </section>

    @if($events->isNotEmpty())
        <section class="field-panel">
            <h2>Riwayat klarifikasi dan keputusan</h2>
            <ol class="divide-y divide-slate-200">
                @foreach($events as $event)
                    <li class="space-y-1 py-3">
                        <h3>{{ $labels[$event->action] }} · {{ $event->name ?? $item->technician }}</h3>
                        <p>{{ $event->created_at }} @if($event->source) · {{ $event->source }} ({{ $event->instance }}) @endif</p>
                        <div class="whitespace-pre-line">{{ $event->note }}</div>
                        @if($event->evidence)<p>Bukti: {{ $event->evidence }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if(in_array(auth()->user()->role, ['auditor', 'superadmin'], true) && in_array($item->status, ['OPEN', 'ASKED', 'REPLIED'], true))
        <section class="field-panel">
            <h2>Klarifikasi teknisi</h2>
            @if($accounts->isEmpty())
                <p class="field-empty">Teknisi belum memiliki akun aktif. Minta admin memeriksa pemetaan akun.</p>
            @else
                <form action="{{ route('field-audits.question', $item->id) }}" method="post" class="space-y-4">
                    @csrf
                    <label>Akun penerima
                        <select required name="field_account_id">
                            <option value="">Pilih aplikasi dan akun teknisi</option>
                            @foreach($accounts as $account)
                                <option value="{{ $account->id }}" @selected(old('field_account_id') == $account->id)>{{ $account->source }} · {{ $account->instance }} · {{ $account->external_id }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Pertanyaan tentang selisih
                        <textarea name="question" required maxlength="2000" rows="3">{{ old('question') }}</textarea>
                    </label>
                    <button class="field-secondary">{{ $item->status === 'ASKED' ? 'Ganti permintaan klarifikasi' : 'Minta klarifikasi' }}</button>
                </form>
            @endif
        </section>
        @if($item->status !== 'ASKED')
            <section class="field-panel">
                <h2>Usulan penyelesaian</h2>
                <form action="{{ route('field-audits.propose', $item->id) }}" method="post" class="space-y-4">
                    @csrf
                    <div class="field-grid">
                        <label>Tindakan
                            <select name="proposal" required>
                                <option value="">Pilih tindakan</option>
                                <option value="resolve" @selected(old('proposal') === 'resolve')>Selesaikan tanpa koreksi</option>
                                @if($item->finding !== 'SERIAL')
                                    <option value="adjust" @selected(old('proposal') === 'adjust')>Koreksi saldo sebesar {{ round($item->physical_qty - $item->book_qty, 2) }} {{ $item->unit }}</option>
                                @endif
                            </select>
                        </label>
                        @if($periods->isNotEmpty())
                            <label>Periode asal
                                <select name="origin_period_id">
                                    <option value="">Periode berjalan</option>
                                    @foreach($periods as $period)
                                        <option value="{{ $period->id }}" @selected(old('origin_period_id') == $period->id)>Sampai {{ $period->closed_through }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                    </div>
                    <p>Koreksi hanya mengubah saldo teknisi. Kelebihan hanya bisa membalik koreksi pengurang barang tanpa seri. Periksa seri asing dan pemakaian yang salah di sumbernya.</p>
                    <label>Alasan usulan<textarea name="reason" required maxlength="2000" rows="3">{{ old('reason') }}</textarea></label>
                    <label>Referensi bukti pendukung<input name="evidence" required maxlength="2000" value="{{ old('evidence') }}"></label>
                    <button class="field-primary">Ajukan ke supervisor</button>
                </form>
            </section>
        @endif
    @endif

    @if(in_array(auth()->user()->role, ['supervisor', 'superadmin'], true) && $item->status === 'PROPOSED')
        <section class="field-panel">
            <h2>Keputusan supervisor</h2>
            @if(auth()->id() == $item->proposed_by)
                <p>Supervisor lain harus memutuskan usulan Anda.</p>
            @else
                <form action="{{ route('field-audits.decide', $item->id) }}" method="post" class="space-y-4">
                    @csrf
                    <label>Alasan keputusan<textarea name="reason" required maxlength="2000" rows="3">{{ old('reason') }}</textarea></label>
                    <div class="field-actions">
                        <button class="field-primary" name="decision" value="approve">{{ $item->adjust ? 'Setujui koreksi saldo' : 'Selesaikan tanpa koreksi' }}</button>
                        <button class="field-secondary" name="decision" value="reject">Tolak usulan</button>
                    </div>
                </form>
            @endif
        </section>
    @endif
</div>
@endsection
