<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $title }} · SAPI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <div class="min-h-screen lg:flex">
        <div id="sidebar-overlay" class="fixed inset-0 z-30 hidden bg-neutral-950/45 opacity-0 transition-opacity duration-200 ease-out lg:hidden" data-sidebar-close></div>
        <aside id="app-sidebar" class="fixed inset-y-0 left-0 z-40 flex w-[270px] -translate-x-full flex-col bg-[#171717] text-white transition-transform duration-200 ease-out lg:static lg:translate-x-0">
            <a href="{{ $dashboardRoute }}" class="flex h-[78px] items-center gap-3 border-b border-white/10 px-6">
                <span class="grid size-10 place-items-center rounded-xl bg-neutral-700 text-xs font-bold">SA</span>
                <span class="font-semibold tracking-wide">SAPI <span class="mt-0.5 block text-[10px] font-normal tracking-[.15em] text-slate-400">WORKFORCE SYSTEM</span></span>
            </a>
            <div class="px-4 pt-7">
                <p class="px-3 text-[10px] font-semibold uppercase tracking-[.18em] text-slate-500">Menu utama</p>
                <a href="{{ $dashboardRoute }}" data-nav-link class="mt-3 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">
                    <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="5" rx="1.5"/><rect x="13.5" y="12.5" width="7" height="8" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/></svg>
                    Dashboard
                </a>
                @if (auth()->user()->role === 'administrator')
                    <a href="{{ route('admin.employees.index') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 5.2a3.5 3.5 0 0 1 0 6.7M18 14a5 5 0 0 1 3 4.6V20"/></svg>
                        Manajemen pegawai
                    </a>
                    <a href="{{ route('admin.employee-accounts.index') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Akun pegawai</a>
                    <a href="{{ route('admin.attendances.index') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3.5" y="5" width="17" height="16" rx="2"/><path d="M8 3v4M16 3v4M3.5 10h17M8 14h3M8 17h6"/></svg>
                        Manajemen presensi
                    </a>
                    <a href="{{ route('admin.reports.attendances.index') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Laporan presensi</a>
                    <a href="{{ route('admin.attendance-summaries.index') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Rekap absensi bulanan</a>
                    <a href="{{ route('admin.settings.edit') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Pengaturan sistem</a>
                    <a href="{{ route('admin.work-schedules.index') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Jadwal Kerja</a>
                    <a href="{{ route('admin.company-holidays.index') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Manajemen Hari Libur</a>
                    <a href="{{ route('admin.work-calendar') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Kalender Kerja</a>
                    <a href="{{ route('admin.rankings.index') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Peringkat Presensi Pegawai</a>
                @else
                    <a href="{{ route('employee.profile.show') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4 21v-1a8 8 0 0 1 16 0v1"/></svg>
                        Profil saya
                    </a>
                    <a href="{{ route('employee.attendance.show') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.5 2"/></svg>
                        Presensi hari ini
                    </a>
                    <a href="{{ route('employee.attendance.history') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="4" y="4" width="16" height="17" rx="2"/><path d="M8 8h8M8 12h8M8 16h5M8 2v4M16 2v4"/></svg>
                        Riwayat presensi
                    </a>
                    <a href="{{ route('employee.work-calendar') }}" data-nav-link class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-white/5 hover:text-white">Kalender kerja</a>
                @endif
            </div>
            <div class="mt-auto border-t border-white/10 p-4">
                <div class="flex items-center gap-3 rounded-xl bg-white/5 p-3">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-neutral-800 text-xs font-semibold text-slate-200">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ auth()->user()->name }}</span><span class="mt-0.5 block text-xs text-slate-400">{{ $roleLabel }}</span></span>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="mt-2">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-sm text-slate-300 transition hover:bg-white/5 hover:text-white">
                        <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg>
                        Keluar
                    </button>
                </form>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-20 flex h-[78px] items-center justify-between border-b border-slate-200 bg-white/95 px-5 backdrop-blur sm:px-8">
                <div class="flex items-center gap-3">
                    <button type="button" class="grid size-10 place-items-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-100 active:scale-[.97] lg:hidden" aria-label="Buka menu" aria-expanded="false" data-sidebar-toggle>
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <div><p class="text-xs text-slate-500">Ruang kerja /</p><h1 class="mt-0.5 text-sm font-semibold text-slate-800">{{ $title }}</h1></div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="hidden text-right sm:block"><span class="block text-sm font-medium">{{ auth()->user()->name }}</span><span class="block text-xs text-slate-500">{{ $roleLabel }}</span></span>
                    <span class="grid size-9 place-items-center rounded-full bg-slate-200 text-sm font-semibold text-slate-800">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                </div>
            </header>
            <main class="mx-auto w-full max-w-[1440px] p-5 sm:p-8 xl:p-10">{{ $slot }}</main>
        </div>
    </div>
</body>
</html>
