@extends('layouts.app')

@section('title', 'Permintaan Barang')

@section('content')
@php
    $recipientType = old('recipient_type', $stockRequest->recipient_type?->value ?? 'TEKNISI');
    $selectedTeamId = (int) old('technician_team_id', $stockRequest->technician_team_id);
    $selectedPerson = old('picked_up_by', $stockRequest->picked_up_by);
    $employee = $recipientType === 'KARYAWAN';
    $initialRows = array_values((array) old('items', $rows));
    $productDetails = $products->mapWithKeys(fn ($p) => [$p->id => [
        'unit' => $p->unit->abbreviation,
        'serial' => $p->has_serial_number,
        'personal' => $personalProducts->has($p->id),
    ]]);
@endphp
<div class="max-w-3xl mx-auto space-y-5" x-data="requestForm(@js($recipientType), @js($initialRows))">

    <!-- HEADER -->
    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">{{ $stockRequest->exists ? 'Edit '.$stockRequest->code : 'Buat Permintaan Barang' }}</h1>
            <p class="text-sm text-slate-600 mt-0.5">Catat permintaan atas nama teknisi atau karyawan. Nomor seri dipilih saat serah terima.</p>
        </div>
        <a href="{{ route('stock-requests.index') }}" class="inline-flex items-center px-3 py-2 min-h-[44px] text-sm font-semibold text-slate-700 hover:text-slate-900 rounded-lg hover:bg-slate-100">
            Daftar permintaan
        </a>
    </div>

    <p class="text-sm text-slate-600">
        Untuk meminjamkan peralatan dengan kode aset, catat serah terima di
        <a href="{{ route('tools.index') }}" class="font-semibold text-emerald-800 underline underline-offset-2">Inventaris Alat</a>.
    </p>

    <form method="POST" action="{{ $stockRequest->exists ? route('stock-requests.update', $stockRequest) : route('stock-requests.store') }}" class="space-y-5">
        @csrf
        @if($stockRequest->exists)
            @method('PUT')
        @endif

        <!-- KARTU 1: SIAPA YANG MENGAMBIL -->
        <div class="bg-white rounded-xl border border-slate-200 p-5 sm:p-6 space-y-4">
            <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-2.5">1. Data Pemohon</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- Tipe Penerima -->
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Pihak Penerima <span class="text-rose-600">*</span></label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex items-center gap-2.5 p-3 min-h-[44px] rounded-xl border cursor-pointer transition-colors" :class="recipientType === 'TEKNISI' ? 'border-emerald-600 bg-emerald-50/50 text-emerald-950 font-semibold' : 'border-slate-200 bg-white text-slate-700'">
                            <input type="radio" name="recipient_type" value="TEKNISI" x-model="recipientType" class="w-4 h-4 text-emerald-600 focus:ring-emerald-500">
                            <span class="text-sm">Teknisi Lapangan</span>
                        </label>

                        <label class="flex items-center gap-2.5 p-3 min-h-[44px] rounded-xl border cursor-pointer transition-colors" :class="recipientType === 'KARYAWAN' ? 'border-emerald-600 bg-emerald-50/50 text-emerald-950 font-semibold' : 'border-slate-200 bg-white text-slate-700'">
                            <input type="radio" name="recipient_type" value="KARYAWAN" x-model="recipientType" class="w-4 h-4 text-emerald-600 focus:ring-emerald-500">
                            <span class="text-sm">Karyawan Internal</span>
                        </label>
                    </div>
                </div>

                <fieldset x-show="recipientType === 'TEKNISI'" :disabled="recipientType !== 'TEKNISI'" class="sm:col-span-2 min-w-0 space-y-2">
                    <label for="technician" class="block text-xs font-bold text-slate-700">Nama pengambil <span class="text-rose-600">*</span></label>
                    <select id="technician" name="picked_up_by" required class="request-input"
                            data-search-placeholder="Cari nama, kode, atau tim teknisi…"
                            x-init="updateTeam($el)" @change="updateTeam($el)" @disabled($teams->isEmpty())>
                        <option value="">Pilih pengambil dari tim aktif</option>
                        @foreach($teams as $team)
                            @foreach($team->pickupNames() as $name)
                                <option value="{{ $name }}" data-team-id="{{ $team->id }}" data-team="{{ $team->name }}" data-phone="{{ $team->phone }}"
                                    @selected(!$employee && $selectedTeamId === $team->id && $selectedPerson === $name)>
                                    {{ $name }} · {{ $team->code }} — {{ $team->name }} ({{ $loop->first ? 'Koordinator' : 'Anggota' }})
                                </option>
                            @endforeach
                        @endforeach
                    </select>
                    <input type="hidden" name="technician_team_id" :value="team.id">
                    @if($teams->isEmpty())
                        <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                            Belum ada tim teknisi aktif. Minta admin mendaftarkan pengambil di Master Tim Teknisi sebelum membuat permintaan.
                            @if(auth()->user()->isAdminGudang())
                                <a class="font-semibold underline" href="{{ route('technician-teams.create') }}">Tambah tim teknisi</a>
                            @endif
                        </p>
                    @else
                        <div x-show="team.id" x-cloak class="grid sm:grid-cols-2 gap-2 bg-emerald-50 rounded-xl px-4 py-3 text-sm text-emerald-950">
                            <div><span class="text-xs text-emerald-800 block">Tim teknisi</span><strong x-text="team.name"></strong></div>
                            <div><span class="text-xs text-emerald-800 block">Telepon tim</span><span x-text="team.phone || 'Belum diisi'"></span></div>
                        </div>
                        <p x-show="!team.id" class="text-xs text-slate-600">
                            @if($stockRequest->exists && !$employee && $selectedPerson)
                                Pengambil sebelumnya tidak tersedia. Pilih ulang dari tim aktif.
                            @endif
                            Nama belum ada? Minta admin memperbarui Master Tim Teknisi.
                        </p>
                    @endif
                </fieldset>

                <fieldset x-cloak x-show="recipientType === 'KARYAWAN'" :disabled="recipientType !== 'KARYAWAN'" class="sm:col-span-2 grid sm:grid-cols-2 gap-4 min-w-0">
                    <div>
                        <label for="picked_up_by" class="block text-xs font-bold text-slate-700 mb-1">Nama karyawan <span class="text-rose-600">*</span></label>
                        <input name="picked_up_by" id="picked_up_by" required value="{{ $employee ? $selectedPerson : '' }}" class="request-input" placeholder="Nama pengambil">
                    </div>
                    <div>
                        <label for="recipient_department_or_team" class="block text-xs font-bold text-slate-700 mb-1">Divisi <span class="text-rose-600">*</span></label>
                        <input name="recipient_department_or_team" id="recipient_department_or_team" required value="{{ $employee ? old('recipient_department_or_team', $stockRequest->recipient_department_or_team) : '' }}" class="request-input" placeholder="Misal NOC">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="recipient_phone" class="block text-xs font-bold text-slate-700 mb-1">Telepon karyawan (opsional)</label>
                        <input type="tel" name="recipient_phone" id="recipient_phone" value="{{ $employee ? old('recipient_phone', $stockRequest->recipient_phone) : '' }}" class="request-input">
                    </div>
                </fieldset>

                <!-- Tujuan Keperluan -->
                <div class="sm:col-span-2">
                    <label for="purpose" class="block text-xs font-bold text-slate-700 mb-1">
                        Keperluan Pemakaian <span class="text-rose-600">*</span>
                    </label>
                    <input type="text" name="purpose" id="purpose" value="{{ old('purpose', $stockRequest->purpose) }}" placeholder="Misal: Pasang Baru Pelanggan atau Perbaikan Kabel" required class="w-full py-2.5 px-3.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500 min-h-[44px]">
                    <div class="flex flex-wrap gap-1.5 mt-2">
                        <button type="button" @click="document.getElementById('purpose').value = 'Pasang Baru (PSB) Pelanggan FTTH'" class="text-xs bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 min-h-[36px] rounded-lg cursor-pointer">PSB Pelanggan</button>
                        <button type="button" @click="document.getElementById('purpose').value = 'Perbaikan Gangguan Jaringan'" class="text-xs bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 min-h-[36px] rounded-lg cursor-pointer">Perbaikan Gangguan</button>
                    </div>
                </div>
            </div>

            <!-- KOLOM OPSIONAL (DILIPAT AGAR FORM TETAP RINGKAS) -->
            <details class="pt-2 border-t border-slate-100 group" @if(old('reference_ticket_no', $stockRequest->reference_ticket_no) || old('keterangan_pengeluaran', $stockRequest->keterangan_pengeluaran)) open @endif>
                <summary class="text-xs font-semibold text-emerald-700 hover:text-emerald-800 cursor-pointer py-2 select-none list-none flex items-center gap-1.5">
                    <svg class="w-4 h-4 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                    <span>Isi detail tambahan (No. SPK/Tiket, Catatan)</span>
                </summary>
                <div class="grid grid-cols-1 gap-4 pt-3">
                    <div>
                        <label for="reference_ticket_no" class="block text-xs font-semibold text-slate-700 mb-1">No. SPK / Tiket</label>
                        <input type="text" name="reference_ticket_no" id="reference_ticket_no" value="{{ old('reference_ticket_no', $stockRequest->reference_ticket_no) }}" placeholder="Nomor tiket / SPK" class="w-full py-2 px-3 text-sm bg-slate-50 border border-slate-200 rounded-xl font-mono min-h-[44px]">
                    </div>
                    <div>
                        <label for="keterangan_pengeluaran" class="block text-xs font-semibold text-slate-700 mb-1">Catatan Tambahan</label>
                        <input type="text" name="keterangan_pengeluaran" id="keterangan_pengeluaran" value="{{ old('keterangan_pengeluaran', $stockRequest->keterangan_pengeluaran) }}" placeholder="Catatan kelengkapan adaptor atau kondisi fisik" class="w-full py-2 px-3 text-sm bg-slate-50 border border-slate-200 rounded-xl min-h-[44px]">
                    </div>
                </div>
            </details>
        </div>

        <!-- Barang permintaan -->
        <div class="bg-white rounded-xl border border-slate-200 p-5 sm:p-6 space-y-4">
            <div class="flex items-center justify-between pb-2.5 border-b border-slate-100">
                <h2 class="text-base font-bold text-slate-900">2. Barang yang Diminta</h2>
                <button type="button" @click="addItem()" class="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-semibold text-xs border border-emerald-200 min-h-[44px] cursor-pointer">
                    <span>+ Tambah Barang</span>
                </button>
            </div>

            <div class="space-y-3">
                <template x-for="(item, index) in items" :key="index">
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/60 space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                            <!-- Pilih Barang -->
                            <div class="sm:col-span-8">
                                <label :for="'product-' + index" class="block text-xs font-semibold text-slate-700 mb-1">Pilih Barang <span class="text-rose-600">*</span></label>
                                <select data-search-placeholder="Cari nama barang atau SKU…" :id="'product-' + index" :name="'items[' + index + '][product_id]'" x-model="item.product_id" required class="w-full py-2.5 px-3 text-sm bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 min-h-[44px]">
                                    <option value="">-- Pilih Barang --</option>
                                    @foreach($products as $p)
                                    <option value="{{ $p->id }}">
                                        {{ $p->sku }} · {{ $p->name }} (bebas {{ $p->available_stock }} {{ $p->unit->abbreviation }})
                                    </option>
                                    @endforeach
                                </select>
                                <p x-show="recipientType === 'TEKNISI' && products[item.product_id]?.personal" x-cloak role="alert" class="mt-2 text-sm text-rose-800">Barang ini memiliki batas pribadi. Minta teknisi mengajukannya dari Form PSB atau Central Ticketing.</p>
                            </div>

                            <!-- Jumlah -->
                            <div class="sm:col-span-3">
                                <label :for="'qty-' + index" class="block text-xs font-semibold text-slate-700 mb-1">
                                    Jumlah <span x-text="products[item.product_id] ? '(' + products[item.product_id].unit + ')' : ''"></span> <span class="text-rose-600">*</span>
                                </label>
                                <input :id="'qty-' + index" type="number" :step="products[item.product_id]?.serial ? 1 : 0.01" :min="products[item.product_id]?.serial ? 1 : 0.01" :name="'items[' + index + '][qty]'" x-model="item.qty" required class="w-full py-2.5 px-3 text-sm bg-white border border-slate-200 rounded-xl font-mono font-bold min-h-[44px]">
                            </div>

                            <!-- Hapus Baris -->
                            <div class="sm:col-span-1 flex sm:justify-end sm:pt-6">
                                <button type="button" @click="removeItem(index)" x-show="items.length > 1" class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center text-rose-600 hover:bg-rose-50 rounded-lg text-xs font-semibold px-2 cursor-pointer" title="Hapus Baris">
                                    Hapus
                                </button>
                            </div>
                        </div>

                        <input type="text" :name="'items[' + index + '][notes]'" x-model="item.notes" maxlength="255" placeholder="Catatan barang (opsional)" aria-label="Catatan barang" class="w-full py-2 px-3 text-sm bg-white border border-slate-200 rounded-xl">
                    </div>
                </template>
            </div>
        </div>

        <fieldset :disabled="recipientType === 'TEKNISI' && (!team.id || items.some(item => products[item.product_id]?.personal))" class="flex flex-wrap justify-end gap-3 disabled:opacity-50">
            <button type="submit" name="intent" value="draft" class="request-secondary">Simpan draft</button>
            <button type="submit" name="intent" value="submit" class="request-primary">Kirim ke admin</button>
        </fieldset>
    </form>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
    function requestForm(recipientType, rows) {
        const row = (item = {}) => ({
            product_id: String(item.product_id ?? ''),
            qty: item.qty ?? 1,
            notes: item.notes ?? '',
        });
        return {
            recipientType,
            team: {},
            updateTeam(select) {
                const data = select.selectedOptions[0]?.dataset;
                this.team = { id: data?.teamId ?? '', name: data?.team ?? '', phone: data?.phone ?? '' };
            },
            products: @js($productDetails),
            items: rows.length ? rows.map(row) : [row()],
            addItem() { this.items.push(row()); },
            removeItem(index) {
                if (this.items.length > 1) this.items.splice(index, 1);
            }
        };
    }
</script>
@endpush
@endsection
