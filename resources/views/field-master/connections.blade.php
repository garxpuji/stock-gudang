<section class="field-panel space-y-4">
    <h2>Data yang diterima gudang</h2>
    <p>Waktu di bawah ini menunjukkan data terakhir yang tersimpan. Gudang tidak dapat melihat antrean yang masih berada di aplikasi sumber.</p>
    <table class="field-table" aria-label="Konfigurasi sumber dan waktu penerimaan">
        <thead><tr><th>Sumber</th><th>Konfigurasi API</th><th>Pekerjaan terakhir</th><th>Laporan terakhir</th></tr></thead>
        <tbody>
            @foreach($sources as $source => $info)
                <tr>
                    <td data-label="Sumber"><strong>{{ $source }}</strong></td>
                    <td data-label="Konfigurasi API">{{ $info['configured'] ? 'Terkonfigurasi' : 'Periksa instansi dan token server' }}</td>
                    <td data-label="Pekerjaan terakhir">{{ $info['last_job'] ?? 'Belum ada data' }}</td>
                    <td data-label="Laporan terakhir">{{ $info['last_report'] ?? 'Belum ada data' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
<section class="field-panel space-y-4">
    <h2>Pekerjaan yang belum cocok</h2>
    @if ($rows->isEmpty())
        <p class="field-empty">Tidak ada pekerjaan yang menunggu pencocokan di gudang.</p>
    @else
        <p>{{ $rows->total() }} pekerjaan menunggu laporan final. Periksa ID tindakan dan referensi di aplikasi asal sebelum mengirim ulang.</p>
        <form method="post" action="{{ route('field-master.reconcile') }}">
            @csrf
            <button class="field-primary">Cocokkan ulang laporan</button>
        </form>
        <table class="field-table" aria-label="Pekerjaan menunggu pencocokan">
            <thead><tr><th>Aplikasi</th><th>Instansi</th><th>ID tindakan</th><th>Diterima gudang</th></tr></thead>
            <tbody>
            @foreach ($rows as $job)
                <tr>
                    <td data-label="Aplikasi">{{ $job->source }}</td><td data-label="Instansi">{{ $job->instance }}</td>
                    <td data-label="ID tindakan"><code>{{ $job->action_id }}</code></td><td data-label="Diterima gudang">{{ $job->created_at }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
