<div id="select-search" hidden class="no-print fixed z-[100] flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl text-sm text-slate-800">
    <div class="relative shrink-0 border-b border-slate-100 p-2">
        <svg class="absolute left-5 top-1/2 size-4 -translate-y-1/2 text-slate-500 pointer-events-none" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <circle cx="10.5" cy="10.5" r="6.5" stroke-width="2"/>
            <path d="m16 16 4 4" stroke-width="2" stroke-linecap="round"/>
        </svg>
        <input type="search" role="combobox" aria-controls="select-results" aria-expanded="true" aria-autocomplete="list"
               autocomplete="off" spellcheck="false" class="w-full min-h-10 pl-9 pr-2 rounded-lg text-base sm:text-sm bg-slate-50 border border-slate-200 focus:outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-100">
    </div>
    <div id="select-results" role="listbox" aria-label="Hasil pencarian" class="overflow-y-auto overscroll-contain p-1 empty:hidden"></div>
    <p role="status" hidden class="px-4 py-5 text-center text-slate-600">Tidak ada pilihan yang cocok.</p>
</div>
