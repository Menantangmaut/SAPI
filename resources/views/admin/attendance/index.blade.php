@component('layouts.dashboard', ['title' => 'Manajemen Presensi', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-6"><p class="text-sm text-slate-500"><a href="{{ route('admin.dashboard') }}">Dashboard</a> / Presensi</p><h2 class="mt-2 text-2xl font-semibold">Manajemen presensi</h2><p class="mt-1 text-sm text-slate-500">Lihat catatan presensi dan lakukan koreksi yang tercatat di audit log.</p></div>
    @if ($errors->any())<div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <form method="GET" action="{{ route('admin.attendances.index') }}" class="grid gap-3 border-b border-slate-100 p-4 sm:grid-cols-2 xl:grid-cols-4">
            <label class="text-xs font-medium text-slate-600">Cari pegawai<input name="search" value="{{ request('search') }}" placeholder="Nama, email, atau kode" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-xs font-medium text-slate-600">Tanggal<input type="date" name="date" value="{{ request('date') }}" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-xs font-medium text-slate-600">Bulan<select name="month" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"><option value="">Semua bulan</option>@foreach (range(1, 12) as $month)<option value="{{ $month }}" @selected(request('month') == $month)>{{ \Illuminate\Support\Carbon::create()->locale('id')->month($month)->translatedFormat('F') }}</option>@endforeach</select></label>
            <label class="text-xs font-medium text-slate-600">Tahun<input type="number" min="2000" max="2100" name="year" value="{{ request('year') }}" placeholder="Semua tahun" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"></label>
            <label class="text-xs font-medium text-slate-600">Divisi<select name="department_id" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"><option value="">Semua divisi</option>@foreach ($departments as $department)<option value="{{ $department->id }}" @selected(request('department_id') == $department->id)>{{ $department->name }}</option>@endforeach</select></label>
            <label class="text-xs font-medium text-slate-600">Kategori<select name="attendance_type" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"><option value="">Semua kategori</option>@foreach ($attendanceTypes as $type)<option value="{{ $type->value }}" @selected(request('attendance_type') === $type->value)>{{ $type->label() }}</option>@endforeach</select></label>
            <label class="text-xs font-medium text-slate-600">Keterlambatan<select name="lateness" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm"><option value="">Semua</option><option value="late" @selected(request('lateness') === 'late')>Terlambat</option><option value="ontime" @selected(request('lateness') === 'ontime')>Tidak terlambat</option></select></label>
            <div class="flex items-end gap-2"><button class="flex-1 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white">Filter</button><a href="{{ route('admin.attendances.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Reset</a></div>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[850px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3.5">Pegawai</th><th class="px-5 py-3.5">Tanggal</th><th class="px-5 py-3.5">Kategori</th><th class="px-5 py-3.5">Waktu</th><th class="px-5 py-3.5">Status</th><th class="px-5 py-3.5 text-right">Aksi</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($attendances as $attendance)
                        <tr>
                            <td class="px-5 py-4"><p class="font-semibold">{{ $attendance->user->name }}</p><p class="mt-0.5 text-xs text-slate-500">{{ $attendance->user->employeeProfile?->employee_number ?? $attendance->user->email }}</p></td>
                            <td class="px-5 py-4">{{ $attendance->attendance_date->format('d/m/Y') }}</td>
                            <td class="px-5 py-4">{{ $attendance->attendance_type->label() }}</td>
                            <td class="px-5 py-4">{{ $attendance->recorded_at->format('H:i') }} WIB</td>
                            <td class="px-5 py-4">@if ($attendance->is_late)<span class="rounded-full bg-orange-50 px-2.5 py-1 text-xs font-semibold text-orange-800">Terlambat {{ $attendance->late_minutes }} menit</span>@elseif ($attendance->attendance_type !== \App\Enums\AttendanceType::Sakit)<span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800">Tepat waktu</span>@else<span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">Sakit</span>@endif</td>
                            <td class="px-5 py-4 text-right"><a class="font-medium text-blue-700" href="{{ route('admin.attendances.show', $attendance) }}">Detail</a><span class="px-2 text-slate-300">·</span><a class="font-medium text-slate-700" href="{{ route('admin.attendances.edit', $attendance) }}">Koreksi</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-12 text-center text-sm text-slate-500">Belum ada data presensi untuk filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $attendances->links() }}</div>
    </section>
@endcomponent
