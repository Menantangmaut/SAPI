@component('layouts.dashboard', ['title' => 'Riwayat Presensi', 'roleLabel' => 'Pegawai', 'dashboardRoute' => route('employee.dashboard')])
    <div class="mb-6">
        <p class="text-sm text-slate-500"><a href="{{ route('employee.dashboard') }}">Dashboard</a> / <a href="{{ route('employee.attendance.show') }}">Presensi</a> / Riwayat</p>
        <h2 class="mt-2 text-2xl font-semibold">Riwayat presensi</h2>
        <p class="mt-1 text-sm text-slate-500">Riwayat pribadi Anda berdasarkan catatan yang tersimpan.</p>
    </div>

    <section class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([['Hadir', $summary->hadir_count, 'bg-emerald-50 text-emerald-800'], ['On-Site', $summary->on_site_count, 'bg-blue-50 text-blue-800'], ['Sakit', $summary->sakit_count, 'bg-slate-100 text-slate-700'], ['Terlambat', $summary->late_count, 'bg-orange-50 text-orange-800']] as [$label, $count, $classes])
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-2xl font-semibold">{{ number_format((int) $count, 0, ',', '.') }}</p>
                <span class="mt-2 inline-block rounded-full px-2.5 py-1 text-xs font-medium {{ $classes }}">{{ $label }} · {{ $month }}/{{ $year }}</span>
            </article>
        @endforeach
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <form method="GET" action="{{ route('employee.attendance.history') }}" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-end">
            <label class="text-xs font-medium text-slate-600">Bulan<select name="month" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">@foreach (range(1, 12) as $monthOption)<option value="{{ $monthOption }}" @selected($month === $monthOption)>{{ \Illuminate\Support\Carbon::create()->locale('id')->month($monthOption)->translatedFormat('F') }}</option>@endforeach</select></label>
            <label class="text-xs font-medium text-slate-600">Tahun<select name="year" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">@foreach ($years as $yearOption)<option value="{{ $yearOption }}" @selected($year === $yearOption)>{{ $yearOption }}</option>@endforeach</select></label>
            <button class="rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white">Tampilkan</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[700px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3.5">Tanggal</th><th class="px-5 py-3.5">Kategori</th><th class="px-5 py-3.5">Waktu pencatatan</th><th class="px-5 py-3.5">Status</th><th class="px-5 py-3.5">Keterangan</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($attendances as $attendance)
                        <tr>
                            <td class="px-5 py-4">{{ $attendance->attendance_date->locale('id')->translatedFormat('d F Y') }}</td>
                            <td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $attendance->attendance_type->value === 'HADIR' ? 'bg-emerald-50 text-emerald-700' : ($attendance->attendance_type->value === 'ON-SITE' ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-700') }}">{{ $attendance->attendance_type->label() }}</span></td>
                            <td class="px-5 py-4">{{ $attendance->recorded_at->format('H:i') }} WIB</td>
                            <td class="px-5 py-4">@if ($attendance->is_late)<span class="font-medium text-orange-700">Terlambat {{ $attendance->late_minutes }} menit</span>@elseif ($attendance->attendance_type !== \App\Enums\AttendanceType::Sakit)<span class="text-emerald-700">Tepat waktu</span>@else<span class="text-slate-500">—</span>@endif</td>
                            <td class="max-w-xs whitespace-pre-line text-slate-600">{{ $attendance->notes ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-12 text-center"><p class="font-medium text-slate-700">Belum ada riwayat pada periode ini</p><p class="mt-1 text-sm text-slate-500">Data presensi akan ditampilkan di halaman ini.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $attendances->links() }}</div>
    </section>
@endcomponent
