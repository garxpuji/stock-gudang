<header>
    <h1>@yield('title')</h1>
    @if (auth()->user()->canViewFieldInventory())
        <nav aria-label="Barang lapangan" class="field-tabs mt-3">
            @foreach (['field.index' => 'Saldo pribadi', 'field.journal' => 'Jurnal barang', 'field.reports' => 'Pemakaian', 'field.recoveries' => 'Retur dan tarikan', 'field-audits.index' => 'Pemeriksaan fisik'] as $route => $label)
                <a href="{{ route($route) }}" @if(request()->routeIs($route) || ($route === 'field-audits.index' && request()->routeIs('field-audits.show'))) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif
</header>
