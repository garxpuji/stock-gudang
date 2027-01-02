<section class="field-panel">
    <h2>{{ $record ? 'Ubah limit '.$record->code : 'Tambah kelompok barang' }}</h2>
    @if(!$record && $products->isEmpty())
        <p>Tidak ada SKU yang bisa ditambahkan. Daftarkan produk yang belum memiliki kelompok di master barang.</p>
    @else
        <form class="space-y-4" method="post" action="{{ $record ? route('field-master.groups.update', $record->id) : route('field-master.groups.store') }}">
            @csrf
            @if($record)
                @method('PUT')
            @endif
            <div class="field-grid">
                @unless($record)
                    <label>Kode kelompok
                        <input name="code" maxlength="255" value="{{ old('code') }}" required>
                    </label>
                    <label>Satuan baku
                        <select name="unit_id" required>
                            <option value="">Pilih satuan</option>
                            @foreach($units as $unit)
                                <option value="{{ $unit->id }}" @selected(old('unit_id') == $unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                            @endforeach
                        </select>
                    </label>
                @endunless
                <label>Limit per teknisi @if($record)({{ $units->firstWhere('id', $record->unit_id)->abbreviation }})@endif
                    <input name="limit_qty" type="number" min="0.01" step="0.01" max="9999999999999.99" value="{{ old('limit_qty', $record?->limit_qty) }}" required>
                </label>
                <label>Alasan {{ $record ? 'perubahan' : 'penambahan' }}
                    <input name="reason" maxlength="500" required value="{{ old('reason') }}">
                </label>
            </div>
            @if($products->isNotEmpty())
                <label>{{ $record ? 'Tambah SKU (opsional)' : 'SKU anggota' }}
                    <select name="product_ids[]" multiple size="5" @required(!$record) aria-describedby="member-note">
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" @selected(in_array($product->id, (array) old('product_ids', [])))>{{ $product->sku }} · {{ $product->name }} ({{ $product->abbreviation }})</option>
                        @endforeach
                    </select>
                </label>
                <p id="member-note">Pilih SKU dengan satuan yang sama. Di komputer, tahan Ctrl atau Command untuk memilih beberapa SKU. SKU yang sudah tersimpan tidak dapat dipindah.</p>
            @endif
            <div class="field-actions">
                <button class="field-primary">{{ $record ? 'Simpan perubahan' : 'Tambah kelompok' }}</button>
                @if($record)<a class="field-secondary" href="{{ route('field-master.index', ['tab' => 'groups']) }}">Batal</a>@endif
            </div>
        </form>
    @endif
</section>
<section class="field-panel">
    <h2>Limit per kelompok</h2>
    @if($rows->isEmpty())
        <p>Belum ada kelompok. Tetapkan limit dan pilih SKU sebelum teknisi mengajukan barang.</p>
    @else
        <table class="field-table">
            <thead><tr><th>Kelompok</th><th>Limit per teknisi</th><th>SKU anggota</th><th>Tindakan</th></tr></thead>
            <tbody>
                @foreach($rows as $row)
                    <tr>
                        <td data-label="Kelompok">{{ $row->code }}</td>
                        <td data-label="Limit per teknisi">{{ number_format($row->limit_qty, 2, ',', '.') }} {{ $row->abbreviation }}</td>
                        <td data-label="SKU anggota" class="font-mono-sn">{{ $members->get($row->id, collect())->implode('sku', ', ') }}</td>
                        <td data-label="Tindakan"><a class="field-secondary" aria-label="Ubah limit {{ $row->code }}" href="{{ route('field-master.index', ['tab' => 'groups', 'edit' => $row->id]) }}">Ubah</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
