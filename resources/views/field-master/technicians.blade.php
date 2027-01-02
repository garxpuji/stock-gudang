<form method="post" action="{{ $record ? route('field-master.technicians.update', $record->id) : route('field-master.technicians.store') }}" class="field-panel space-y-4">
    @csrf
    <h2>{{ $record ? 'Ubah teknisi '.$record->code : 'Tambah teknisi' }}</h2>
    @if($record)
        @method('PUT')
    @endif
    <div class="field-grid technician-grid">
        @unless($record)
            <label>Kode teknisi
                <input name="code" value="{{ old('code') }}" maxlength="255" required>
            </label>
        @endunless
        <label>Nama teknisi
            <input name="name" value="{{ old('name', $record?->name) }}" maxlength="255" required>
        </label>
        <label>Tim
            <select name="technician_team_id">
                <option value="">Tanpa tim</option>
                @foreach($teams as $team)
                    <option value="{{ $team->id }}" @selected(old('technician_team_id', $record?->technician_team_id) == $team->id)>{{ $team->code }} · {{ $team->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Akun pegawai gudang
            <select name="user_id" @disabled($record?->user_id) aria-describedby="employee-note">
                <option value="">Tanpa akun</option>
                @foreach($users as $user)
                    <option value="{{ $user->id }}" @selected(old('user_id', $record?->user_id) == $user->id)>{{ $user->name }} ({{ $user->email }})</option>
                @endforeach
            </select>
        </label>
        @if($record)
            <label>Status
                <select name="is_active">
                    <option value="1" @selected(old('is_active', $record->is_active))>Aktif</option>
                    <option value="0" @selected(!old('is_active', $record->is_active))>Nonaktif</option>
                </select>
            </label>
        @endif
        <label>Alasan {{ $record ? 'perubahan' : 'penambahan' }}
            <input name="reason" maxlength="500" required value="{{ old('reason') }}">
        </label>
    </div>
    <p id="employee-note">Tautkan akun hanya jika teknisi juga pegawai gudang. Tautan ini mencegah persetujuan sendiri dan tidak bisa diganti.</p>
    <div class="field-actions justify-end border-t border-slate-200 pt-4">
        <button class="field-primary">{{ $record ? 'Simpan perubahan' : 'Tambah teknisi' }}</button>
        @if($record)<a class="field-secondary" href="{{ route('field-master.index', ['tab' => 'technicians']) }}">Batal</a>@endif
    </div>
</form>
<section class="field-panel space-y-4">
    <h2>Daftar teknisi</h2>
    @if($rows->isEmpty())
        <p class="field-empty">Belum ada teknisi. Tambahkan teknisi sebelum memetakan akun.</p>
    @else
        <table class="field-table">
            <thead><tr><th>Kode</th><th>Nama</th><th>Tim</th><th>Pegawai gudang</th><th>Status</th><th>Tindakan</th></tr></thead>
            <tbody>
                @foreach($rows as $row)
                    <tr>
                        <td data-label="Kode" class="font-mono-sn">{{ $row->code }}</td>
                        <td data-label="Nama">{{ $row->name }}</td>
                        <td data-label="Tim">{{ $row->team ?? 'Tanpa tim' }}</td>
                        <td data-label="Pegawai gudang">{{ $row->employee ?? 'Tidak tertaut' }}</td>
                        <td data-label="Status">{{ $row->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                        <td data-label="Tindakan"><a class="field-secondary" aria-label="Ubah teknisi {{ $row->code }}" href="{{ route('field-master.index', ['tab' => 'technicians', 'edit' => $row->id]) }}">Ubah</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
