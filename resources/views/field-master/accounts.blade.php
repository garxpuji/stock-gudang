<section class="field-panel">
    @if($record)
        <h2>Akhiri pemetaan akun</h2>
        <p>{{ $record->source }} · {{ $record->instance }} · {{ $record->external_id }} terhubung ke {{ $record->code }} ({{ $record->name }}) sejak {{ $record->valid_from }}.</p>
        <p>Setelah pemetaan berakhir, akun perlu dihubungkan kembali untuk transaksi baru. Bukti lama tetap merujuk ke teknisi yang sama.</p>
        <form class="space-y-4" method="post" action="{{ route('field-master.accounts.retire', $record->id) }}">
            @csrf
            <label>Alasan mengakhiri pemetaan
                <input name="reason" maxlength="500" value="{{ old('reason') }}" required>
            </label>
            <div class="field-actions">
                <button class="field-primary">Akhiri pemetaan sekarang</button>
                <a href="{{ route('field-master.index', ['tab' => 'accounts']) }}" class="field-secondary">Batal</a>
            </div>
        </form>
    @elseif($technicians->isEmpty())
        <h2>Hubungkan akun</h2>
        <p>Belum ada teknisi aktif. Minta admin gudang menambahkan atau mengaktifkan teknisi terlebih dahulu.</p>
    @else
        <h2>Hubungkan akun</h2>
        <form class="space-y-4" method="post" action="{{ route('field-master.accounts.store') }}">
            @csrf
            <div class="field-grid">
                <label>Teknisi
                    <select name="technician_id" required>
                        <option value="">Pilih teknisi</option>
                        @foreach($technicians as $technician)
                            <option value="{{ $technician->id }}" @selected(old('technician_id') == $technician->id)>{{ $technician->code }} · {{ $technician->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Aplikasi sumber
                    <select name="source" required>
                        <option value="">Pilih aplikasi</option>
                        @foreach(['PSB', 'MTC'] as $source)
                            <option @selected(old('source') === $source)>{{ $source }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Instansi
                    <input name="instance" maxlength="255" required value="{{ old('instance') }}" aria-describedby="mapping-note">
                </label>
                <label>ID akun sumber
                    <input name="external_id" maxlength="255" required value="{{ old('external_id') }}" aria-describedby="mapping-note">
                </label>
                <label>Berlaku sejak ({{ config('app.timezone') }})
                    <input type="datetime-local" step="1" name="valid_from" value="{{ old('valid_from') }}" aria-describedby="mapping-note">
                </label>
                <label>Alasan pemetaan
                    <input name="reason" maxlength="500" required value="{{ old('reason') }}">
                </label>
            </div>
            <p id="mapping-note">Samakan huruf besar dan kecil dengan instansi dan ID akun sumber. Kosongkan waktu mulai agar pemetaan berlaku sekarang.</p>
            <button class="field-primary">Hubungkan akun</button>
        </form>
    @endif
</section>
<section class="field-panel">
    <h2>Riwayat pemetaan</h2>
    @if($rows->isEmpty())
        <p>Belum ada akun yang terhubung ke teknisi.</p>
    @else
        <table class="field-table">
            <thead><tr><th>Aplikasi</th><th>Instansi</th><th>ID akun</th><th>Teknisi</th><th>Berlaku sejak</th><th>Berakhir</th><th>Tindakan</th></tr></thead>
            <tbody>
                @foreach($rows as $row)
                    <tr>
                        <td data-label="Aplikasi">{{ $row->source }}</td>
                        <td data-label="Instansi">{{ $row->instance }}</td>
                        <td data-label="ID akun" class="font-mono-sn">{{ $row->external_id }}</td>
                        <td data-label="Teknisi">{{ $row->code }} · {{ $row->name }}</td>
                        <td data-label="Berlaku sejak">{{ $row->valid_from }}</td>
                        <td data-label="Berakhir">{{ $row->valid_until ?? 'Masih berlaku' }}</td>
                        <td data-label="Tindakan">
                            @if(!$row->valid_until)
                                <a class="field-secondary" href="{{ route('field-master.index', ['tab' => 'accounts', 'edit' => $row->id]) }}" aria-label="Akhiri pemetaan {{ $row->source }} {{ $row->instance }} {{ $row->external_id }}">Akhiri</a>
                            @else
                                Ditutup
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
