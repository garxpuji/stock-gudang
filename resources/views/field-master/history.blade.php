<section class="field-panel">
    <h2>Riwayat perubahan</h2>
    @if($rows->isEmpty())
        <p>Belum ada perubahan master dalam lingkup akses Anda.</p>
    @else
        <table class="field-table">
            <thead><tr><th>Waktu</th><th>Petugas</th><th>Data</th><th>Alasan</th><th>Versi</th></tr></thead>
            <tbody>
                @foreach($rows as $row)
                    @php($details = json_decode($row->details, true, flags: JSON_THROW_ON_ERROR))
                    <tr>
                        <td data-label="Waktu">{{ $row->created_at }}</td>
                        <td data-label="Petugas">{{ $row->actor ?? 'Sistem' }}</td>
                        <td data-label="Data">{{ $actions[$row->action] }} · {{ $details['after']['code'] ?? $details['after']['external_id'] }}</td>
                        <td data-label="Alasan">{{ $details['reason'] }}</td>
                        <td data-label="Versi">
                            <details>
                                <summary class="field-secondary">Lihat versi #{{ $row->id }}</summary>
                                @foreach(['before' => 'Sebelum', 'after' => 'Sesudah'] as $key => $label)
                                    @php($version = $details[$key])
                                    @if($version)
                                        <strong>{{ $label }}</strong>
                                        @switch($row->action)
                                            @case('master.technician')
                                                <p>{{ $version['code'] }} · {{ $version['name'] }} · {{ $version['is_active'] ? 'Aktif' : 'Nonaktif' }}</p>
                                                <p>ID tim: {{ $version['technician_team_id'] ?? 'Tidak ada' }}. ID pegawai: {{ $version['user_id'] ?? 'Tidak ada' }}.</p>
                                                @break
                                            @case('master.account')
                                                <p>{{ $version['source'] }} · {{ $version['instance'] }} · {{ $version['external_id'] }} · ID teknisi {{ $version['technician_id'] }}</p>
                                                <p>{{ $version['valid_from'] }} sampai {{ $version['valid_until'] ?? 'sekarang' }}</p>
                                                @break
                                            @case('master.group')
                                                <p>Limit: {{ $version['limit_qty'] }} (ID satuan {{ $version['unit_id'] }})</p>
                                                <p>SKU: {{ implode(', ', $version['products']) }}</p>
                                                @break
                                        @endswitch
                                    @endif
                                @endforeach
                            </details>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
