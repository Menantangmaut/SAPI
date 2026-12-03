<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Masuk · SAPI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <main class="grid min-h-screen lg:grid-cols-[1.05fr_.95fr]">
        <section class="relative hidden overflow-hidden bg-[#101d35] px-12 py-10 text-white lg:flex lg:flex-col lg:justify-between xl:px-20">
            <div class="absolute -right-28 top-28 size-96 rounded-full border border-white/10"></div>
            <div class="absolute -right-10 top-48 size-60 rounded-full border border-white/10"></div>
            <a href="{{ route('login') }}" class="relative flex items-center gap-3 font-semibold tracking-wide">
                <span class="grid size-11 place-items-center rounded-xl bg-blue-500 text-sm font-bold">SA</span>
                <span class="text-lg">SAPI<span class="ml-2 text-sm font-normal text-slate-300">Sistem Absensi Pegawai Indonesia</span></span>
            </a>
            <div class="relative max-w-xl pb-16">
                <p class="mb-5 text-xs font-semibold uppercase tracking-[.22em] text-blue-300">Presensi, lebih terkelola</p>
                <h1 class="text-4xl font-semibold leading-tight tracking-tight xl:text-5xl">Fondasi kerja yang tertib dimulai dari kehadiran.</h1>
                <p class="mt-6 max-w-lg text-base leading-7 text-slate-300">Satu ruang kerja untuk mengelola data pegawai dan membangun pencatatan kehadiran yang lebih terstruktur.</p>
                <div class="mt-10 flex items-center gap-3 text-sm text-slate-300">
                    <span class="grid size-9 place-items-center rounded-full border border-white/15 text-blue-300" aria-hidden="true">✓</span>
                    Akses aman berdasarkan peran pengguna
                </div>
            </div>
            <p class="relative text-xs text-slate-400">SAPI · Sistem Absensi Pegawai Indonesia</p>
        </section>

        <section class="flex min-h-screen items-center justify-center px-5 py-12 sm:px-10">
            <div class="w-full max-w-md">
                <a href="{{ route('login') }}" class="mb-14 inline-flex items-center gap-3 font-semibold lg:hidden">
                    <span class="grid size-10 place-items-center rounded-xl bg-[#101d35] text-sm text-white">SA</span>
                    <span>SAPI <span class="block text-xs font-normal text-slate-500">Sistem Absensi Pegawai Indonesia</span></span>
                </a>
                <div class="mb-9">
                    <p class="text-sm font-medium text-blue-700">Selamat datang kembali</p>
                    <h2 class="mt-2 text-3xl font-semibold tracking-tight">Masuk ke akun Anda</h2>
                    <p class="mt-3 text-sm leading-6 text-slate-500">Gunakan email dan kata sandi yang diberikan administrator.</p>
                </div>

                @if (session('status'))
                    <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
                    @csrf
                    <div>
                        <label for="email" class="mb-2 block text-sm font-medium text-slate-700">Alamat email</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10" placeholder="nama@perusahaan.com" aria-describedby="email-error">
                        @error('email') <p id="email-error" class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <label for="password" class="text-sm font-medium text-slate-700">Kata sandi</label>
                        </div>
                        <input id="password" name="password" type="password" autocomplete="current-password" required class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none transition focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10" placeholder="Masukkan kata sandi">
                        @error('password') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <label class="flex items-center gap-2.5 text-sm text-slate-600">
                        <input type="checkbox" name="remember" value="1" class="size-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        Ingat saya di perangkat ini
                    </label>
                    <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-xl bg-blue-700 px-4 py-3.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-700/20">
                        Masuk ke SAPI <span aria-hidden="true">→</span>
                    </button>
                </form>
                <p class="mt-8 border-t border-slate-200 pt-6 text-center text-xs leading-5 text-slate-500">Akun pegawai dibuat dan dikelola oleh administrator. Registrasi mandiri tidak tersedia.</p>
            </div>
        </section>
    </main>
</body>
</html>
