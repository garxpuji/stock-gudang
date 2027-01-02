@php
    $descriptions = [
        'staff_gudang' => 'Mencatat permintaan, menyerahkan barang, menerima retur dan memeriksa kondisi barang.',
        'admin_gudang' => 'Meninjau permintaan, mengatur limit, mengelola stok dan membaca hasil audit.',
        'auditor' => 'Memeriksa bukti dan stok fisik, mencatat temuan dan mengusulkan koreksi.',
        'supervisor' => 'Meninjau temuan, memutuskan koreksi dan menutup periode audit.',
        'manajemen' => 'Melihat saldo dan hasil audit serta mengekspor laporan tanpa mengubah data.',
        'admin_integrasi' => 'Memetakan akun teknisi dari aplikasi sumber tanpa mengubah saldo atau limit.',
        'superadmin' => 'Mengelola pengguna, integrasi, transaksi gudang dan audit. Tidak boleh menyetujui usulan sendiri.',
    ];
@endphp
<fieldset class="sm:col-span-2 min-w-0">
    <legend class="text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">
        Peran pengguna <span class="text-rose-700" aria-hidden="true">*</span>
    </legend>
    <div class="divide-y divide-slate-200 rounded-xl border border-slate-200 overflow-hidden">
        @foreach (\App\Models\User::ROLE_LABELS as $role => $label)
            <label class="flex items-start gap-3 px-4 py-3 min-h-11 cursor-pointer hover:bg-slate-50 has-checked:bg-emerald-50 focus-within:ring-2 focus-within:ring-inset focus-within:ring-emerald-700">
                <input type="radio" name="role" value="{{ $role }}" required @checked(old('role', $selectedRole) === $role) class="mt-0.5 accent-emerald-700">
                <span class="grid gap-0.5 sm:grid-cols-[9rem_1fr] sm:gap-3">
                    <span class="text-sm font-semibold text-slate-900">{{ $label }}</span>
                    <span class="text-sm text-slate-600">{{ $descriptions[$role] }}</span>
                </span>
            </label>
        @endforeach
    </div>
</fieldset>
