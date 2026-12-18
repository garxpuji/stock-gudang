@extends('layouts.app')

@section('title', 'Edit Pengguna: ' . $user->name)

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <!-- HEADER -->
    <div class="flex items-center justify-between pb-2 border-b border-slate-200">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Edit Data Pengguna</h1>
            <p class="text-sm text-slate-500 mt-1">Perbarui profil, hak akses peran, atau kata sandi akun pengguna.</p>
        </div>
        <a href="{{ route('users.index') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-slate-900">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
            <span>Kembali ke Daftar</span>
        </a>
    </div>

    <!-- FORM -->
    <form method="POST" action="{{ route('users.update', $user) }}" class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-6 sm:p-8 space-y-6">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">

            <!-- Nama Lengkap -->
            <div class="sm:col-span-2">
                <label for="name" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                    Nama Lengkap <span class="text-rose-500">*</span>
                </label>
                <input type="text" name="name" id="name" value="{{ old('name', $user->name) }}" required class="w-full py-2.5 px-3.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
            </div>

            <!-- Email -->
            <div>
                <label for="email" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                    Alamat Email (Login) <span class="text-rose-500">*</span>
                </label>
                <input type="email" name="email" id="email" value="{{ old('email', $user->email) }}" required class="w-full py-2.5 px-3.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 font-mono">
            </div>

            <!-- No. Telepon -->
            <div>
                <label for="phone" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                    No. Handphone / WhatsApp
                </label>
                <input type="text" name="phone" id="phone" value="{{ old('phone', $user->phone) }}" placeholder="Contoh: 081234567890" class="w-full py-2.5 px-3.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 font-mono">
            </div>

            <!-- Role / Peran -->
            <div class="sm:col-span-2">
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">
                    Peran / Hak Akses (Role) <span class="text-rose-500">*</span>
                </label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <!-- Staff Gudang Card -->
                    <label class="relative flex items-start p-4 rounded-xl border border-slate-200 hover:border-sky-500 cursor-pointer transition-colors has-checked:border-sky-600 has-checked:bg-sky-50/40">
                        <input type="radio" name="role" value="staff_gudang" {{ old('role', $user->role) === 'staff_gudang' ? 'checked' : '' }} class="mt-1 text-sky-600 focus:ring-sky-500">
                        <div class="ml-3">
                            <span class="block text-sm font-bold text-slate-900">Staf Gudang</span>
                            <span class="block text-xs text-slate-500 mt-0.5">Mencatat permintaan, menyerahkan barang yang disetujui, serta menangani barang masuk, retur, dan laporan kerusakan.</span>
                        </div>
                    </label>

                    <!-- Admin Gudang Card -->
                    <label class="relative flex items-start p-4 rounded-xl border border-slate-200 hover:border-emerald-500 cursor-pointer transition-colors has-checked:border-emerald-600 has-checked:bg-emerald-50/40">
                        <input type="radio" name="role" value="admin_gudang" {{ old('role', $user->role) === 'admin_gudang' ? 'checked' : '' }} class="mt-1 text-emerald-600 focus:ring-emerald-500">
                        <div class="ml-3">
                            <span class="block text-sm font-bold text-slate-900">Admin Gudang</span>
                            <span class="block text-xs text-slate-500 mt-0.5">Meninjau, menyetujui, atau menolak permintaan. Mengelola master data, stok opname, serta penanganan barang rusak.</span>
                        </div>
                    </label>

                    <!-- Superadmin Card -->
                    <label class="relative flex items-start p-4 rounded-xl border border-slate-200 hover:border-purple-500 cursor-pointer transition-colors has-checked:border-purple-600 has-checked:bg-purple-50/40">
                        <input type="radio" name="role" value="superadmin" {{ old('role', $user->role) === 'superadmin' ? 'checked' : '' }} class="mt-1 text-purple-600 focus:ring-purple-500">
                        <div class="ml-3">
                            <span class="block text-sm font-bold text-slate-900">Superadmin</span>
                            <span class="block text-xs text-slate-500 mt-0.5">Mengelola pengguna dan Telegram serta membantu staf dan admin. Persetujuan harus diberikan oleh pengguna lain.</span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Password Info Box -->
            <div class="sm:col-span-2 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
                <span class="font-bold text-slate-700 block mb-0.5">Ganti Kata Sandi (Opsional):</span>
                <span>Kosongkan formulir kata sandi di bawah jika Anda tidak bermaksud mengubah kata sandi pengguna ini.</span>
            </div>

            <!-- Password Baru -->
            <div>
                <label for="password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                    Kata Sandi Baru
                </label>
                <input type="password" name="password" id="password" placeholder="Minimal 10 karakter (huruf & angka)..." class="w-full py-2.5 px-3.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
            </div>

            <!-- Konfirmasi Password Baru -->
            <div>
                <label for="password_confirmation" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                    Ulangi Kata Sandi Baru
                </label>
                <input type="password" name="password_confirmation" id="password_confirmation" placeholder="Ulangi kata sandi baru..." class="w-full py-2.5 px-3.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
            </div>

            <!-- Konfirmasi Kata Sandi Superadmin -->
            <div class="sm:col-span-2">
                <label for="current_password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                    Konfirmasi Kata Sandi Superadmin Anda
                </label>
                <input type="password" name="current_password" id="current_password" autocomplete="current-password" class="w-full py-2.5 px-3.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                <p class="mt-1 text-xs text-slate-600">Wajib diisi jika mengubah email, peran, status aktif, atau kata sandi.</p>
            </div>

            <!-- Status Aktif Toggle -->
            <div class="sm:col-span-2 pt-2 border-t border-slate-100">
                <label class="inline-flex items-center gap-3 cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $user->is_active ? '1' : '0') == '1' ? 'checked' : '' }} class="w-4 h-4 text-emerald-600 rounded-sm focus:ring-emerald-500 border-slate-300">
                    <div>
                        <span class="text-sm font-semibold text-slate-900 block">Status Akun Aktif</span>
                        <span class="text-xs text-slate-500 block">Bila dinonaktifkan, pengguna ini tidak akan dapat login ke aplikasi.</span>
                    </div>
                </label>
            </div>

        </div>

        <!-- BUTTONS -->
        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
            <a href="{{ route('users.index') }}" class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 font-semibold text-sm transition-colors cursor-pointer">
                Batal
            </a>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white font-semibold text-sm shadow-xs transition-colors cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                <span>Perbarui Data Pengguna</span>
            </button>
        </div>
    </form>

</div>
@endsection
