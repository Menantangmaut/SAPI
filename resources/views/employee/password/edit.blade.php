<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Ganti password · SAPI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <main class="mx-auto flex min-h-screen max-w-xl items-center px-5 py-10">
        <section class="w-full rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <p class="text-sm font-semibold">SAPI · Ruang Pegawai</p>
            <h1 class="mt-5 text-2xl font-semibold">Ganti password sementara</h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">Sebelum menggunakan akun, buat password pribadi minimal 12 karakter dengan huruf besar, huruf kecil, dan angka.</p>
            @if ($errors->any())<div role="alert" class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('employee.password.update') }}" class="mt-6 space-y-4">
                @csrf @method('PUT')
                <label class="block text-sm font-medium">Password sementara<input type="password" name="current_password" required autocomplete="current-password" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="block text-sm font-medium">Password baru<input type="password" name="password" required minlength="12" autocomplete="new-password" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="block text-sm font-medium">Konfirmasi password baru<input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"></label>
                <button class="w-full rounded-lg bg-neutral-900 px-4 py-3 text-sm font-semibold text-white">Simpan password baru</button>
            </form>
            <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">@csrf<button class="text-sm font-semibold underline">Keluar</button></form>
        </section>
    </main>
</body>
</html>
