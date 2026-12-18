<!DOCTYPE html>
<html lang="id" class="bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Gayuh Media Informatika</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-gayuhnet.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-slate-50 text-slate-900 antialiased selection:bg-emerald-700 selection:text-white">
    <main class="min-h-dvh flex items-center justify-center px-4 py-8 sm:p-6">
        <div class="w-full max-w-sm bg-white border border-slate-200 rounded-2xl p-6 sm:p-8 space-y-6">
            <div class="text-center space-y-4">
                <img
                    src="{{ asset('images/logo-gayuhnet.png') }}"
                    alt="Logo Gayuhnet - Gayuh Media Informatika"
                    width="129"
                    height="112"
                    fetchpriority="high"
                    decoding="sync"
                    class="mx-auto h-28 w-auto object-contain"
                >
                <h1 class="text-lg font-semibold text-slate-900 tracking-tight">Masuk</h1>
            </div>

            @if($errors->any())
                <div role="alert" class="flex items-start gap-2.5 p-3 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-lg">
                    <svg class="w-5 h-5 text-rose-700 shrink-0 mt-0.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form
                method="POST"
                action="{{ route('login') }}"
                class="space-y-4"
                x-data="{ submitting: false }"
                @submit="submitting = true"
                @pageshow.window="submitting = false"
            >
                @csrf

                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700 mb-1.5">Email</label>
                    <input
                        type="email"
                        name="email"
                        id="email"
                        value="{{ is_string(old('email')) ? old('email') : '' }}"
                        placeholder="nama@gayuhmedia.id"
                        autocomplete="username"
                        inputmode="email"
                        required
                        autofocus
                        @if($errors->has('email')) aria-invalid="true" @endif
                        class="w-full min-h-[44px] px-3.5 py-2.5 text-base sm:text-sm text-slate-900 bg-white border border-slate-500 rounded-lg placeholder:text-slate-500 focus:outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700"
                    >
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700 mb-1.5">Kata Sandi</label>
                    <input
                        type="password"
                        name="password"
                        id="password"
                        placeholder="Masukkan kata sandi"
                        autocomplete="current-password"
                        required
                        @if($errors->has('password')) aria-invalid="true" @endif
                        class="w-full min-h-[44px] px-3.5 py-2.5 text-base sm:text-sm text-slate-900 bg-white border border-slate-500 rounded-lg placeholder:text-slate-500 focus:outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700"
                    >
                </div>

                <label for="remember" class="inline-flex items-center gap-2.5 min-h-[44px] text-sm text-slate-700 select-none">
                    <input
                        type="checkbox"
                        id="remember"
                        name="remember"
                        value="1"
                        @checked(old('remember'))
                        class="w-4 h-4 rounded border-slate-500 accent-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
                    >
                    <span>Ingat saya</span>
                </label>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="w-full min-h-[44px] px-4 py-2.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 disabled:opacity-60 text-white font-semibold text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700 focus-visible:ring-offset-2"
                >
                    <span x-show="!submitting">Masuk</span>
                    <span x-show="submitting" x-cloak>Memproses...</span>
                </button>
            </form>
        </div>
    </main>
</body>
</html>
