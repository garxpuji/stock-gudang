@extends('layouts.app')

@section('title', 'Detail Peralatan ' . $tool->asset_code)

@section('content')
<div class="space-y-6" x-data="{ assignOpen: false, returnOpen: false }" @keydown.window.escape="assignOpen = false; returnOpen = false">

    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
            <a href="{{ route('tools.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-emerald-800 mb-2 py-1">
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                <span>Kembali ke Inventaris Peralatan</span>
            </a>

            <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-xs font-bold bg-slate-100 text-slate-800 px-2.5 py-1 rounded-md border border-slate-300">{{ $tool->asset_code }}</span>
                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border {{ $tool->status->badge() }}">
                    {{ $tool->status->label() }}
                </span>
                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border {{ $tool->condition->badge() }}">
                    {{ $tool->condition->label() }}
                </span>
            </div>

            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight mt-2">{{ $tool->name }}</h1>
            <p class="text-sm text-slate-600 mt-0.5">
                {{ $tool->category->label() }}
                @if($tool->brand || $tool->model)
                &bull; {{ trim(($tool->brand ?? '').' '.($tool->model ?? '')) }}
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(!in_array($tool->status->value, ['LOST', 'RETIRED'], true))
            <button type="button" @click="assignOpen = !assignOpen; returnOpen = false" class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-sm transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2">
                <span>{{ $tool->current_team_id ? 'Mutasi ke Tim Lain' : 'Serahkan ke Tim' }}</span>
            </button>
            @endif

            @if($tool->current_team_id)
            <button type="button" @click="returnOpen = !returnOpen; assignOpen = false" class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 min-h-[44px] rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 font-semibold text-sm transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700">
                <span>Kembalikan ke Gudang</span>
            </button>
            @endif

            @if(Auth::user()?->isAdminGudang())
            <a href="{{ route('tools.edit', $tool) }}" class="inline-flex items-center justify-center px-4 py-2.5 min-h-[44px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-sm transition-colors">
                Ubah Data
            </a>
            @endif
        </div>
    </div>

    <div x-show="assignOpen" x-cloak class="bg-white p-5 rounded-xl border-2 border-emerald-700 space-y-4">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-base font-bold text-slate-900">{{ $tool->current_team_id ? 'Mutasi Peralatan ke Tim Lain' : 'Penyerahan Peralatan ke Tim Teknisi' }}</h2>
            <button type="button" @click="assignOpen = false" class="p-2 min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 cursor-pointer" aria-label="Tutup Form">
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <form method="POST" action="{{ route('tools.assign', $tool) }}" x-data="{ submitting: false }" @submit="submitting = true" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            @csrf
            <div>
                <label for="assign_team_id" class="block text-xs font-bold text-slate-700 mb-1.5">Tim Penerima <span class="text-rose-700">*</span></label>
                <select id="assign_team_id" name="technician_team_id" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                    <option value="">Pilih Tim Teknisi...</option>
                    @foreach($teams as $team)
                        @if($team->id !== $tool->current_team_id)
                        <option value="{{ $team->id }}">{{ $team->code }} - {{ $team->name }} ({{ $team->leader_name }})</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div>
                <label for="assign_condition" class="block text-xs font-bold text-slate-700 mb-1.5">Kondisi Saat Serah Terima <span class="text-rose-700">*</span></label>
                <select id="assign_condition" name="condition_at_handover" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                    @foreach($conditions as $cond)
                    <option value="{{ $cond->value }}" @selected($tool->condition->value === $cond->value)>{{ $cond->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="assign_recipient" class="block text-xs font-bold text-slate-700 mb-1.5">Nama Penerima di Lapangan</label>
                <input id="assign_recipient" type="text" name="recipient_name" placeholder="Kosongkan untuk koordinator tim" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div>
                <label for="assign_notes" class="block text-xs font-bold text-slate-700 mb-1.5">Catatan Serah Terima</label>
                <input id="assign_notes" type="text" name="notes" placeholder="Kelengkapan koper, baterai, aksesoris..." class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div class="sm:col-span-2 flex justify-end gap-2">
                <button type="button" @click="assignOpen = false" class="px-4 py-2.5 min-h-[44px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-sm cursor-pointer">Batal</button>
                <button type="submit" :disabled="submitting" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:opacity-60 text-white font-semibold text-sm cursor-pointer">
                    <span x-show="!submitting">Proses Serah Terima</span>
                    <span x-show="submitting" x-cloak>Menyimpan...</span>
                </button>
            </div>
        </form>
    </div>

    @if($tool->current_team_id)
    <div x-show="returnOpen" x-cloak class="bg-white p-5 rounded-xl border-2 border-slate-700 space-y-4">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-base font-bold text-slate-900">Pengembalian Peralatan ke Gudang</h2>
            <button type="button" @click="returnOpen = false" class="p-2 min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 cursor-pointer" aria-label="Tutup Form">
                <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <form method="POST" action="{{ route('tools.return', $tool) }}" x-data="{ submitting: false }" @submit="submitting = true" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            @csrf
            <div>
                <label for="return_condition" class="block text-xs font-bold text-slate-700 mb-1.5">Kondisi Saat Diterima Gudang <span class="text-rose-700">*</span></label>
                <select id="return_condition" name="condition_at_handover" required class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
                    @foreach($conditions as $cond)
                    <option value="{{ $cond->value }}" @selected($tool->condition->value === $cond->value)>{{ $cond->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="return_recipient" class="block text-xs font-bold text-slate-700 mb-1.5">Diserahkan Oleh</label>
                <input id="return_recipient" type="text" name="recipient_name" value="{{ $tool->currentTeam?->leader_name }}" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div class="sm:col-span-2">
                <label for="return_notes" class="block text-xs font-bold text-slate-700 mb-1.5">Catatan Pengembalian</label>
                <input id="return_notes" type="text" name="notes" placeholder="Alasan pengembalian atau temuan fisik saat dicek di loket" class="w-full px-3.5 py-2.5 min-h-[44px] text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-700">
            </div>

            <div class="sm:col-span-2 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <label class="inline-flex items-center gap-2.5 min-h-[44px] cursor-pointer">
                    <input type="checkbox" name="send_to_maintenance" value="1" class="w-4 h-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-700">
                    <span class="text-sm font-medium text-slate-800">Tandai langsung masuk status Sedang Service / Kalibrasi</span>
                </label>

                <div class="flex items-center gap-2">
                    <button type="button" @click="returnOpen = false" class="px-4 py-2.5 min-h-[44px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-sm cursor-pointer">Batal</button>
                    <button type="submit" :disabled="submitting" class="px-5 py-2.5 min-h-[44px] rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-60 text-white font-semibold text-sm cursor-pointer">
                        <span x-show="!submitting">Catat Pengembalian</span>
                        <span x-show="submitting" x-cloak>Menyimpan...</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="bg-white p-5 rounded-xl border border-slate-200 space-y-3">
            <h2 class="text-sm font-bold text-slate-900 pb-2 border-b border-slate-100">Informasi Aset</h2>
            <dl class="space-y-2.5 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-600">Tim Pemegang</dt>
                    <dd class="font-semibold text-slate-900 text-right">{{ $tool->currentTeam?->name ?? 'Gudang Utama' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-600">Serial Number</dt>
                    <dd class="font-mono text-slate-900 text-right">{{ $tool->serial_number ?: '-' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-600">Tanggal Beli</dt>
                    <dd class="text-slate-900 text-right">{{ $tool->purchase_date?->translatedFormat('d M Y') ?? '-' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-600">Harga Perolehan</dt>
                    <dd class="font-semibold text-slate-900 text-right">Rp {{ number_format((float) $tool->purchase_price, 0, ',', '.') }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-600">Jadwal Kalibrasi</dt>
                    <dd class="text-right {{ $tool->isCalibrationOverdue() ? 'font-bold text-rose-800' : 'text-slate-900' }}">
                        {{ $tool->calibration_due_at?->translatedFormat('d M Y') ?? '-' }}
                    </dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-600">Audit Terakhir</dt>
                    <dd class="text-slate-900 text-right">{{ $tool->last_audited_at?->translatedFormat('d M Y, H:i') ?? 'Belum pernah' }}</dd>
                </div>
            </dl>
            @if($tool->notes)
            <div class="pt-3 border-t border-slate-100 text-xs text-slate-700">
                <span class="font-bold text-slate-800 block mb-1">Catatan Kelengkapan</span>
                <p>{{ $tool->notes }}</p>
            </div>
            @endif
        </div>

        <div class="lg:col-span-2 space-y-5">
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">Riwayat Serah Terima (BAST)</h2>
                    <span class="text-xs font-semibold text-slate-600">{{ $tool->assignments->count() }} catatan</span>
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse($tool->assignments as $asg)
                    <div class="p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-slate-900">{{ $asg->assignment_code }}</span>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold border {{ $asg->action_type->badge() }}">
                                    {{ $asg->action_type->label() }}
                                </span>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold border {{ $asg->condition_at_handover->badge() }}">
                                    {{ $asg->condition_at_handover->shortLabel() }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-700">
                                @if($asg->action_type->value === 'TRANSFER')
                                    Dari <strong>{{ $asg->fromTeam?->name ?? '-' }}</strong> ke <strong>{{ $asg->team?->name ?? '-' }}</strong>
                                @elseif($asg->action_type->value === 'RETURN')
                                    Dikembalikan dari <strong>{{ $asg->fromTeam?->name ?? '-' }}</strong> ke Gudang
                                @else
                                    Diserahkan dari Gudang ke <strong>{{ $asg->team?->name ?? '-' }}</strong>
                                @endif
                                @if($asg->recipient_name)
                                    (Penerima: {{ $asg->recipient_name }})
                                @endif
                            </p>
                            @if($asg->notes)
                            <p class="text-xs text-slate-600">{{ $asg->notes }}</p>
                            @endif
                            <p class="text-[11px] text-slate-600">{{ $asg->assigned_at->translatedFormat('d M Y, H:i') }} oleh {{ $asg->operator?->name ?? 'Admin' }}</p>
                        </div>

                        <a href="{{ route('tool-assignments.print', $asg) }}" target="_blank" class="inline-flex items-center justify-center px-3 py-2 min-h-[44px] rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-xs shrink-0 transition-colors">
                            Cetak BAST
                        </a>
                    </div>
                    @empty
                    <div class="p-6 text-center text-sm text-slate-600">
                        Belum ada riwayat serah terima. Gunakan tombol Serahkan ke Tim untuk menugaskan peralatan ini.
                    </div>
                    @endforelse
                </div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">Riwayat Audit Fisik</h2>
                    @if($tool->current_team_id)
                    <a href="{{ route('tool-audits.create', ['team_id' => $tool->current_team_id]) }}" class="text-xs font-semibold text-emerald-800 hover:underline py-1">
                        Audit Tim Ini
                    </a>
                    @endif
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse($tool->auditItems as $item)
                    <div class="p-4 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('tool-audits.show', $item->audit) }}" class="font-mono text-xs font-bold text-emerald-800 hover:underline">
                                    {{ $item->audit->audit_code }}
                                </a>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold border {{ $item->presence_status->badge() }}">
                                    {{ $item->presence_status->label() }}
                                </span>
                                @if($item->condition_status)
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold border {{ $item->condition_status->badge() }}">
                                    {{ $item->condition_status->shortLabel() }}
                                </span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-700">Tim: <strong>{{ $item->audit->team?->name }}</strong> &bull; {{ $item->audit->audited_at->translatedFormat('d M Y, H:i') }} oleh {{ $item->audit->auditor?->name }}</p>
                            @if($item->technical_notes)
                            <p class="text-xs text-slate-600">{{ $item->technical_notes }}</p>
                            @endif
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            @if($item->photo_proof)
                            <a href="{{ route('tool-audits.items.photo', $item) }}" target="_blank" class="inline-flex items-center px-3 py-2 min-h-[44px] rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-semibold text-xs">
                                Lihat Foto
                            </a>
                            @endif
                            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold border {{ $item->followup_status->badge() }}">
                                {{ $item->followup_status->label() }}
                            </span>
                        </div>
                    </div>
                    @empty
                    <div class="p-6 text-center text-sm text-slate-600">
                        Peralatan ini belum pernah masuk sesi audit.
                    </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

</div>
@endsection
