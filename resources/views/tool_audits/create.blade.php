@extends('layouts.app')

@section('title', 'Catat Audit Peralatan Teknisi')

@section('content')
<div class="max-w-5xl space-y-5"
    x-data="toolAuditForm({
        selectedTeamId: '{{ old('technician_team_id', $selectedTeam?->id ?? '') }}',
        initialTools: @js($initialTools),
        endpointTemplate: '{{ route('tool-audits.team-tools', ['technicianTeam' => '__TEAM__']) }}'
    })">

    <div class="pb-3 border-b border-slate-200">
        <a href="{{ route('tool-audits.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-emerald-800 mb-2 py-1">
            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
            </svg>
            <span>Kembali ke Daftar Audit</span>
        </a>
        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Form Audit Peralatan Tim Teknisi</h1>
        <p class="text-sm text-slate-600 mt-0.5">Pilih tim untuk memuat seluruh peralatan yang dipegang. Foto bukti wajib diunggah untuk alat yang rusak atau perlu perawatan.</p>
    </div>

    <form method="POST" action="{{ route('tool-audits.store') }}" enctype="multipart/form-data" @submit="submitting = true" class="space-y-5">
        @csrf

        <div class="bg-white p-5 rounded-xl border border-slate-200 space-y-4">
            <h2 class="text-sm font-bold text-slate-900">Informasi Sesi Audit</h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="technician_team_id" class="block text-xs font-bold text-slate-700 mb-1.5">Tim Teknisi <span class="text-rose-700">*</span></label>
                    <select id="technician_team_id" name="technician_team_id" x-model="selectedTeamId" @change="loadTeamTools()" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                        <option value="">Pilih Tim Teknisi...</option>
                        @foreach($teams as $team)
                        <option value="{{ $team->id }}">{{ $team->code }} - {{ $team->name }} ({{ $team->held_tools_count }} alat)</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="audit_type" class="block text-xs font-bold text-slate-700 mb-1.5">Jenis Audit <span class="text-rose-700">*</span></label>
                    <select id="audit_type" name="audit_type" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                        @foreach($auditTypes as $type)
                        <option value="{{ $type->value }}" @selected(old('audit_type', 'MONTHLY') === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="audited_at" class="block text-xs font-bold text-slate-700 mb-1.5">Waktu Pemeriksaan</label>
                    <input id="audited_at" type="datetime-local" name="audited_at" value="{{ old('audited_at', now()->format('Y-m-d\TH:i')) }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                </div>
            </div>

            <div>
                <label for="summary_notes" class="block text-xs font-bold text-slate-700 mb-1.5">Ringkasan Umum Audit (Opsional)</label>
                <textarea id="summary_notes" name="summary_notes" rows="2" placeholder="Catatan umum kondisi kendaraan, tas kerja, atau kelengkapan tim" class="w-full px-3.5 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">{{ old('summary_notes') }}</textarea>
            </div>
        </div>

        <div x-show="loading" x-cloak class="bg-white p-8 rounded-xl border border-slate-200 text-center" role="status" aria-live="polite">
            <div class="inline-flex items-center gap-3 text-sm font-semibold text-slate-700">
                <svg class="w-5 h-5 animate-spin text-emerald-700" aria-hidden="true" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span>Memuat daftar peralatan milik tim...</span>
            </div>
        </div>

        <div x-show="fetchError !== ''" x-cloak class="bg-rose-50 p-5 rounded-xl border border-rose-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3" role="alert">
            <div class="text-sm text-rose-900">
                <strong class="block">Gagal memuat daftar peralatan tim.</strong>
                <span x-text="fetchError"></span>
            </div>
            <button type="button" @click="loadTeamTools()" class="px-4 py-2 min-h-[44px] rounded-lg bg-rose-800 hover:bg-rose-900 text-white font-semibold text-xs cursor-pointer shrink-0">
                Coba Lagi
            </button>
        </div>

        <div x-show="!loading && fetchError === '' && selectedTeamId === ''" class="bg-white p-8 rounded-xl border border-slate-200 text-center space-y-2">
            <p class="text-sm font-semibold text-slate-800">Pilih tim teknisi di atas untuk memulai pemeriksaan.</p>
            <p class="text-xs text-slate-600">Seluruh peralatan yang sedang dipegang oleh tim tersebut akan muncul otomatis sebagai daftar periksa.</p>
        </div>

        <div x-show="!loading && fetchError === '' && selectedTeamId !== '' && items.length === 0" x-cloak class="bg-white p-8 rounded-xl border border-slate-200 text-center space-y-3">
            <p class="text-sm font-semibold text-slate-800">Tim ini belum memegang peralatan aktif.</p>
            <p class="text-xs text-slate-600">Serahkan peralatan terlebih dahulu melalui menu Inventaris Peralatan sebelum melakukan audit untuk tim ini.</p>
            <div>
                <a href="{{ route('tools.index') }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-sm">
                    Buka Inventaris Peralatan
                </a>
            </div>
        </div>

        <div x-show="!loading && items.length > 0" x-cloak class="space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Daftar Periksa Peralatan (<span x-text="items.length"></span> unit)</h2>
                    <p class="text-xs text-slate-600">Status Perlu Perawatan, Rusak Ringan, dan Rusak Berat mewajibkan unggahan foto bukti fisik.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                    <span class="px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200" x-text="goodCount + ' Baik'"></span>
                    <span class="px-2.5 py-1 rounded-md bg-amber-50 text-amber-900 border border-amber-300" x-text="issueCount + ' Bermasalah'"></span>
                    <span class="px-2.5 py-1 rounded-md bg-rose-50 text-rose-800 border border-rose-200" x-text="missingCount + ' Hilang'"></span>
                </div>
            </div>

            <template x-for="(item, index) in items" :key="item.id">
                <div class="bg-white p-4 sm:p-5 rounded-xl border transition-colors space-y-4"
                    :class="item.presence_status === 'MISSING' ? 'border-rose-300 bg-rose-50/20' : (requiresPhoto(item) ? 'border-amber-300 bg-amber-50/20' : 'border-slate-200')">

                    <input type="hidden" :name="`items[${index}][tool_id]`" :value="item.id">

                    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2 pb-3 border-b border-slate-100">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold bg-slate-100 text-slate-800 px-2 py-0.5 rounded border border-slate-300" x-text="item.asset_code"></span>
                                <span class="text-xs font-semibold text-slate-600" x-text="item.category_label"></span>
                                <span x-show="item.calibration_overdue" class="px-2 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-800 border border-rose-200">
                                    Lewat Jadwal Kalibrasi
                                </span>
                            </div>
                            <h3 class="text-base font-bold text-slate-900 mt-1" x-text="item.name"></h3>
                            <p class="text-xs text-slate-600 mt-0.5">
                                <span x-text="item.brand_model || 'Tanpa keterangan model'"></span>
                                <template x-if="item.serial_number">
                                    <span class="font-mono"> &bull; SN: <span x-text="item.serial_number"></span></span>
                                </template>
                            </p>
                        </div>

                        <div class="text-xs text-slate-600 shrink-0">
                            Kondisi terakhir: <strong class="text-slate-900" x-text="item.condition_label"></strong>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label :for="`presence_${index}`" class="block text-xs font-bold text-slate-700 mb-1.5">Keberadaan Fisik <span class="text-rose-700">*</span></label>
                            <select :id="`presence_${index}`" :name="`items[${index}][presence_status]`" x-model="item.presence_status" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-white border border-slate-300 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-700">
                                @foreach($presenceStatuses as $ps)
                                <option value="{{ $ps->value }}">{{ $ps->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div x-show="item.presence_status !== 'MISSING'">
                            <label :for="`condition_${index}`" class="block text-xs font-bold text-slate-700 mb-1.5">Kondisi Alat Saat Dicek <span class="text-rose-700">*</span></label>
                            <select :id="`condition_${index}`" :name="`items[${index}][condition_status]`" x-model="item.condition_status" :required="item.presence_status !== 'MISSING'" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-white border border-slate-300 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-700">
                                @foreach($conditions as $cond)
                                <option value="{{ $cond->value }}">{{ $cond->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label :for="`photo_${index}`" class="flex items-center justify-between text-xs font-bold text-slate-700 mb-1.5">
                                <span>Foto Bukti Kondisi</span>
                                <span x-show="requiresPhoto(item)" class="px-2 py-0.5 rounded bg-rose-100 text-rose-900 border border-rose-300 text-[11px] font-bold">
                                    Wajib Foto
                                </span>
                                <span x-show="!requiresPhoto(item)" class="text-[11px] font-medium text-slate-600">Opsional</span>
                            </label>
                            <input :id="`photo_${index}`" type="file" :name="`items[${index}][photo_proof]`" accept="image/jpeg,image/png,image/webp" :required="requiresPhoto(item)" @change="onFileSelected($event, item)" class="block w-full text-xs text-slate-700 file:mr-3 file:py-2.5 file:px-3.5 file:min-h-[44px] file:rounded-lg file:border file:border-slate-300 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-800 hover:file:bg-slate-200 border border-slate-300 rounded-xl bg-white p-1">
                            <p class="text-[11px] text-slate-600 mt-1">Format JPG, PNG, atau WebP maksimal 4 MB.</p>
                            <div x-show="item.previewUrl" x-cloak class="mt-2">
                                <img :src="item.previewUrl" alt="Pratinjau foto bukti kondisi alat" class="h-24 w-auto rounded-lg border border-slate-300 object-cover">
                            </div>
                        </div>

                        <div>
                            <label :for="`notes_${index}`" class="block text-xs font-bold text-slate-700 mb-1.5">Catatan Teknis</label>
                            <textarea :id="`notes_${index}`" :name="`items[${index}][technical_notes]`" x-model="item.technical_notes" rows="3" placeholder="Contoh: Arc count 2.400, posisi pisau cleaver perlu diputar, atau kronologi kerusakan/hilang" class="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-emerald-700"></textarea>
                        </div>
                    </div>
                </div>
            </template>

            <div class="bg-white p-4 sm:p-5 rounded-xl border border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <p class="text-xs text-slate-700">
                    Menyimpan audit akan langsung memperbarui kondisi alat dan membuka status tindak lanjut untuk setiap temuan bermasalah.
                </p>
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('tool-audits.index') }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-sm">
                        Batal
                    </a>
                    <button type="submit" :disabled="submitting" class="inline-flex items-center justify-center px-5 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:opacity-60 text-white font-semibold text-sm transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
                        <span x-show="!submitting">Simpan Hasil Audit</span>
                        <span x-show="submitting" x-cloak>Menyimpan Hasil Audit...</span>
                    </button>
                </div>
            </div>
        </div>
    </form>

</div>
@endsection

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
function toolAuditForm(config) {
    const mapTool = (t) => ({
        ...t,
        presence_status: 'PRESENT',
        condition_status: t.condition_value || 'GOOD',
        technical_notes: '',
        previewUrl: null,
    });

    return {
        selectedTeamId: config.selectedTeamId || '',
        items: (config.initialTools || []).map(mapTool),
        loading: false,
        fetchError: '',
        submitting: false,

        get goodCount() {
            return this.items.filter(i => i.presence_status === 'PRESENT' && i.condition_status === 'GOOD').length;
        },
        get missingCount() {
            return this.items.filter(i => i.presence_status === 'MISSING').length;
        },
        get issueCount() {
            return this.items.length - this.goodCount - this.missingCount;
        },

        requiresPhoto(item) {
            return item.presence_status !== 'MISSING' && item.condition_status !== 'GOOD';
        },

        onFileSelected(event, item) {
            const file = event.target.files?.[0];
            if (item.previewUrl) {
                URL.revokeObjectURL(item.previewUrl);
                item.previewUrl = null;
            }
            if (file) {
                item.previewUrl = URL.createObjectURL(file);
            }
        },

        async loadTeamTools() {
            this.fetchError = '';
            this.items.forEach(i => {
                if (i.previewUrl) URL.revokeObjectURL(i.previewUrl);
            });

            if (!this.selectedTeamId) {
                this.items = [];
                return;
            }

            this.loading = true;
            try {
                const url = config.endpointTemplate.replace('__TEAM__', encodeURIComponent(this.selectedTeamId));
                const response = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) {
                    throw new Error('Server mengembalikan status ' + response.status);
                }
                const payload = await response.json();
                this.items = (payload.tools || []).map(mapTool);
            } catch (err) {
                this.items = [];
                this.fetchError = err?.message || 'Koneksi terputus saat mengambil data tim.';
            } finally {
                this.loading = false;
            }
        },
    };
}
</script>
@endpush
