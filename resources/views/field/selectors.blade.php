<label>Teknisi
    <select name="technician"><option value="">Semua teknisi</option>
        @foreach($technicians as $t)<option value="{{ $t->id }}" @selected(request('technician') == $t->id)>{{ $t->code }} · {{ $t->name }}</option>@endforeach
    </select>
</label>
<label>Tim saat ini
    <select name="team"><option value="">Semua tim</option>
        @foreach($teams as $team)<option value="{{ $team->id }}" @selected(request('team') == $team->id)>{{ $team->name }}</option>@endforeach
    </select>
</label>
<label>Produk
    <select name="product"><option value="">Semua produk</option>
        @foreach($products as $p)<option value="{{ $p->id }}" @selected(request('product') == $p->id)>{{ $p->sku }} · {{ $p->name }}</option>@endforeach
    </select>
</label>
