<div class="space-y-1">
    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider px-3 mb-1.5">Menu Utama</div>

    <!-- Dashboard -->
    <a href="{{ route('dashboard') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('dashboard') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('dashboard') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
        </svg>
        <span>Dashboard</span>
    </a>

    <!-- Master Produk -->
    <a href="{{ route('products.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('products.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('products.*') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
        </svg>
        <span>Stok & Katalog Barang</span>
    </a>
</div>

@include('layouts.field-links')

<div class="space-y-1 pt-3">
    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider px-3 mb-1.5">Transaksi Gudang</div>

    <a href="{{ route('stock-requests.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium {{ request()->routeIs('stock-requests.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:bg-slate-100' }}">
        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H6a2 2 0 00-2 2v13a2 2 0 002 2h12a2 2 0 002-2V7a2 2 0 00-2-2h-3M9 3h6v4H9zM8 14l3 3 5-6"/>
        </svg>
        <span>Permintaan Barang</span>
    </a>

    <!-- Barang Keluar -->
    <a href="{{ route('stock-out.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('stock-out.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('stock-out.*') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
        </svg>
        <span class="flex-1">Barang Keluar</span>
    </a>

    <!-- Barang Masuk -->
    <a href="{{ route('stock-in.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('stock-in.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('stock-in.*') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M9 19l3 3m0 0l3-3m-3 3V10"></path>
        </svg>
        <span>Barang Masuk</span>
    </a>

    <!-- Barang Kembali -->
    <a href="{{ route('returns.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('returns.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('returns.*') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16l-4-4m0 0l4-4m-4 4h18M13 8l4-4m0 0l4 4m-4-4v12"></path>
        </svg>
        <span class="flex-1">Barang Kembali (Retur)</span>
    </a>

    <!-- Area Karantina & Barang Rusak -->
    <a href="{{ route('damaged-goods.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('damaged-goods.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('damaged-goods.*') ? 'text-orange-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
        </svg>
        <span class="flex-1">Barang Rusak & RMA</span>
        @if(($pendingDmg ?? 0) > 0)
        <span class="text-xs bg-orange-100 text-orange-800 font-bold px-2 py-0.5 rounded-md border border-orange-200" title="Unit menunggu keputusan di karantina">{{ $pendingDmg }}</span>
        @endif
    </a>
</div>

<div class="space-y-1 pt-3">
    <div class="text-[11px] font-bold text-slate-600 uppercase tracking-wider px-3 mb-1.5">Peralatan Teknisi</div>

    <a href="{{ route('tools.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 {{ request()->routeIs('tools.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('tools.*') ? 'text-emerald-700' : 'text-slate-500' }}" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
        </svg>
        <span class="flex-1">Inventaris Alat</span>
    </a>

    <a href="{{ route('tool-audits.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 {{ request()->routeIs('tool-audits.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('tool-audits.*') ? 'text-emerald-700' : 'text-slate-500' }}" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
        </svg>
        <span class="flex-1">Audit Peralatan</span>
        @if(($pendingToolAuditIssues ?? 0) > 0)
        <span class="text-xs bg-rose-100 text-rose-900 font-bold px-2 py-0.5 rounded-md border border-rose-300" title="Temuan audit menunggu tindak lanjut">{{ $pendingToolAuditIssues }}</span>
        @endif
    </a>
</div>

<div class="space-y-1 pt-3">
    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider px-3 mb-1.5">Audit & Pengaturan</div>

    <!-- Unified Stock Ledger / Kartu Stok -->
    <a href="{{ route('mutations.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('mutations.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('mutations.*') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
        </svg>
        <span>Kartu Stok</span>
    </a>

    @if(Auth::user()?->isAdminGudang())
    <!-- Stok Opname -->
    <a href="{{ route('opname.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('opname.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('opname.*') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
        </svg>
        <span>Stok Opname</span>
    </a>

    <!-- Master Kategori & Satuan & Rak -->
    <a href="{{ route('categories.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 {{ request()->routeIs('categories.*', 'units.*', 'locations.*', 'suppliers.*', 'technician-teams.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('categories.*', 'units.*', 'locations.*', 'suppliers.*', 'technician-teams.*') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
        </svg>
        <span class="flex-1">Master Data</span>
    </a>
    @endif

    @if(Auth::user()?->isSuperAdmin())
    <a href="{{ route('telegram.edit') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium {{ request()->routeIs('telegram.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:bg-slate-100' }}">
        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7Z"/>
        </svg>
        <span>Integrasi Telegram</span>
    </a>
    <a href="{{ route('google-sheets.edit') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium {{ request()->routeIs('google-sheets.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:bg-slate-100' }}">
        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5Zm0 5h16M4 15h16M10 10v10"/>
        </svg>
        <span>Integrasi Google Sheets</span>
    </a>
    <a href="{{ route('document-settings.edit') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium {{ request()->routeIs('document-settings.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:bg-slate-100' }}">
        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8l-5-5Zm0 0v5h5M9 13h6M9 17h4"/>
        </svg>
        <span>Kop & Penanda Tangan</span>
    </a>
    <!-- Kelola Pengguna -->
    <a href="{{ route('users.index') }}" class="flex items-center gap-3 px-3 py-2.5 min-h-[44px] rounded-xl text-sm font-medium transition-colors focus:outline-hidden focus:ring-2 focus:ring-emerald-500 {{ request()->routeIs('users.*') ? 'bg-emerald-50 text-emerald-900 font-semibold border border-emerald-200' : 'text-slate-700 hover:text-slate-900 hover:bg-slate-100' }}">
        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('users.*') ? 'text-emerald-600' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path>
        </svg>
        <span class="flex-1">Kelola Pengguna</span>
        <span class="text-xs bg-slate-100 text-slate-700 font-semibold px-2 py-0.5 rounded-md border border-slate-200">{{ $totalUserCount ?? 0 }}</span>
    </a>
    @endif
</div>
