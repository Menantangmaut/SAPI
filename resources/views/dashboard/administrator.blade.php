@component('layouts.dashboard', ['title' => 'Dashboard', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="text-sm font-medium text-blue-700">Panel administrator</p>
            <h2 class="mt-1.5 text-2xl font-semibold tracking-tight sm:text-[28px]">Selamat datang, {{ auth()->user()->name }}</h2>
            <p class="mt-2 text-sm text-slate-500">Ringkasan pengelolaan sistem kepegawaian Anda.</p>
        </div>
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="size-2 rounded-full bg-emerald-500"></span> Sistem siap digunakan</div>
    </div>

    <section aria-label="Ringkasan" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-200/40">
            <div class="flex items-start justify-between"><div><p class="text-sm text-slate-500">Pegawai aktif</p><p class="mt-4 text-3xl font-semibold tracking-tight">{{ number_format($activeEmployeeCount, 0, ',', '.') }}</p><p class="mt-1 text-xs text-slate-500">Dari {{ number_format($employeeCount, 0, ',', '.') }} akun pegawai</p><a href="{{ route('admin.employees.index') }}" class="mt-4 inline-flex rounded-lg bg-blue-700 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-800">Kelola pegawai</a></div><span class="grid size-11 place-items-center rounded-xl bg-blue-50 text-blue-700"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 5.2a3.5 3.5 0 0 1 0 6.7M18 14a5 5 0 0 1 3 4.6V20"/></svg></span></div>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-200/40"><p class="text-sm text-slate-500">Data presensi</p><p class="mt-4 text-lg font-semibold">Belum tersedia</p><p class="mt-1 text-xs leading-5 text-slate-500">Pencatatan presensi akan disiapkan pada tahap pengembangan berikutnya.</p></article>
        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-200/40 sm:col-span-2 xl:col-span-1"><p class="text-sm text-slate-500">Pemeringkatan AHP</p><p class="mt-4 text-lg font-semibold">Tahap berikutnya</p><p class="mt-1 text-xs leading-5 text-slate-500">Belum ada hasil pemeringkatan karena modul belum dibangun.</p></article>
    </section>

    <section class="mt-6 grid gap-4 xl:grid-cols-[1.3fr_.7fr]">
        <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm shadow-slate-200/40">
            <div class="flex items-start justify-between"><div><h3 class="font-semibold">Aktivitas sistem</h3><p class="mt-1 text-sm text-slate-500">Informasi penggunaan SAPI</p></div><span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-600">Fondasi</span></div>
            <div class="mt-6 flex items-start gap-4 rounded-xl bg-slate-50 p-4"><span class="mt-0.5 grid size-9 shrink-0 place-items-center rounded-lg bg-white text-blue-700 shadow-sm">i</span><p class="text-sm leading-6 text-slate-600">Pengelolaan data pegawai sudah tersedia. Pencatatan presensi akan muncul setelah modul tahap berikutnya dikembangkan.</p></div>
        </article>
        <article class="rounded-2xl border border-slate-200 bg-[#101d35] p-6 text-white shadow-sm"><p class="text-xs font-semibold uppercase tracking-[.16em] text-blue-300">Pengaturan saat ini</p><h3 class="mt-3 text-lg font-semibold">{{ config('app.name') }}</h3><dl class="mt-5 space-y-3 text-sm"><div class="flex justify-between gap-3"><dt class="text-slate-400">Zona waktu</dt><dd class="font-medium">{{ config('app.timezone') }}</dd></div><div class="flex justify-between gap-3"><dt class="text-slate-400">Jam masuk</dt><dd class="font-medium">08.30 WIB</dd></div><div class="flex justify-between gap-3"><dt class="text-slate-400">Versi fondasi</dt><dd class="font-medium">Tahap 1</dd></div></dl></article>
    </section>
@endcomponent
