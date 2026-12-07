@component('layouts.dashboard', ['title' => 'Rekap Absensi Bulanan', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div><p class="text-sm text-slate-500">Dashboard / Rekap absensi</p><h2 class="mt-2 text-2xl font-semibold">Rekap absensi bulanan</h2><p class="mt-1 text-sm text-slate-500">Data historis tersimpan terpisah dari presensi harian. Identitas workbook tetap ditampilkan sampai pemetaan akun dilakukan.</p></div>
        <div class="flex flex-col gap-2 sm:flex-row"><a href="{{ route('admin.attendance-summaries.manual.create') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-800 hover:bg-slate-50">Input manual</a><a href="{{ route('admin.attendance-summaries.imports.create') }}" class="rounded-lg bg-neutral-900 px-4 py-2.5 text-center text-sm font-semibold text-white hover:bg-neutral-700">Import Excel</a></div>
    </div>

    @if (session('status'))<div role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>@endif
    @if (session('error') || $errors->any())<div role="alert" class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') ?? $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('admin.attendance-summaries.export') }}" class="mb-5 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-[1fr_160px_140px_auto] sm:items-end">
        <div><h3 class="text-sm font-semibold text-slate-800">Ekspor ke Excel</h3><p class="mt-1 text-xs text-slate-500">Unduh seluruh rekap bulanan pada satu periode.</p></div>
        <label class="text-xs font-medium text-slate-600">Bulan<select name="month" required class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Pilih bulan</option>@foreach (range(1, 12) as $exportMonth)<option value="{{ $exportMonth }}" @selected((string) request('month', now(config('app.timezone'))->month) === (string) $exportMonth)>{{ \Illuminate\Support\Carbon::create(2026, $exportMonth, 1)->locale('id')->translatedFormat('F') }}</option>@endforeach</select></label>
        <label class="text-xs font-medium text-slate-600">Tahun<input type="number" name="year" min="2000" max="2100" required value="{{ request('year', now(config('app.timezone'))->year) }}" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
        <button class="rounded-lg bg-neutral-900 px-4 py-2 text-sm font-semibold text-white hover:bg-neutral-700">Unduh XLSX</button>
    </form>

    <form method="GET" action="{{ route('admin.attendance-summaries.index') }}" class="mb-5 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-[180px_180px_1fr_auto_auto] lg:items-end">
        <label class="text-xs font-medium text-slate-600">Bulan<select name="month" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Semua bulan</option>@foreach (range(1, 12) as $monthOption)<option value="{{ $monthOption }}" @selected(($filters['month'] ?? '') == $monthOption)>{{ \Illuminate\Support\Carbon::create(2026, $monthOption, 1)->locale('id')->translatedFormat('F') }}</option>@endforeach</select></label>
        <label class="text-xs font-medium text-slate-600">Tahun<select name="year" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Semua tahun</option>@foreach ($historicalYears as $yearOption)<option value="{{ $yearOption }}" @selected(($filters['year'] ?? '') == $yearOption)>{{ $yearOption }}</option>@endforeach</select></label>
        <label class="text-xs font-medium text-slate-600">Cari kode atau identitas sumber<input name="search" value="{{ $filters['search'] ?? '' }}" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Kode, nama, cabang, divisi atau jabatan"></label>
        <button class="rounded-lg bg-neutral-900 px-4 py-2 text-sm font-semibold text-white">Filter</button><a href="{{ route('admin.attendance-summaries.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-center text-sm font-semibold text-slate-700">Reset</a>
    </form>

    <section class="mb-8 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h3 class="font-semibold">Data rekap tersimpan</h3><p class="mt-1 text-sm text-slate-500">{{ number_format($summaries->total(), 0, ',', '.') }} rekap pada halaman ini memakai snapshot sumber; data kosong tetap ditampilkan sebagai tanda pisah.</p></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[1050px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Kode sumber</th><th class="px-4 py-3">Identitas workbook</th><th class="px-4 py-3">Akun SAPI</th><th class="px-4 py-3">Rekap absensi</th><th class="px-4 py-3">Status pemetaan</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($summaries as $summary)
                    @php
                        $metrics = [
                            'Min.' => $summary->late_minutes,
                            'S.' => $summary->sick_count,
                            'PLA.' => $summary->early_departure_count,
                            'L.' => $summary->late_count,
                            'A.' => $summary->alpha_count,
                            'CT.' => $summary->annual_leave_count,
                            'BT.' => $summary->business_trip_count,
                            'NA.' => $summary->no_attendance_count,
                            'NO.' => $summary->no_clock_out_count,
                            'NI.' => $summary->no_clock_in_count,
                            'I.' => $summary->permission_count,
                            'CK.' => $summary->special_leave_count,
                            'CSH.' => $summary->half_day_leave_count,
                            'AM.' => $summary->manual_attendance_count,
                            'Jatah' => $summary->annual_leave_entitlement_snapshot,
                            'Sudah diambil YTD' => $summary->annual_leave_taken_ytd,
                            'Sisa cuti YTD' => $summary->annual_leave_balance_ytd,
                            'Terlambat YTD' => $summary->late_ytd_count,
                            'Sakit YTD' => $summary->sick_ytd_count,
                        ];
                        $sourceAccumulations = [
                            'Jatah sumber' => $summary->source_accumulation_snapshot['annual_leave_entitlement_snapshot'] ?? null,
                            'Sudah diambil sumber' => $summary->source_accumulation_snapshot['annual_leave_taken_source'] ?? null,
                            'Sisa cuti sumber' => $summary->source_accumulation_snapshot['annual_leave_balance_source'] ?? null,
                            'Terlambat sumber' => $summary->source_accumulation_snapshot['late_ytd_source'] ?? null,
                            'Sakit sumber' => $summary->source_accumulation_snapshot['sick_ytd_source'] ?? null,
                        ];
                    @endphp
                    <tr class="align-top">
                        <td class="whitespace-nowrap px-4 py-4"><p class="font-medium">{{ sprintf('%02d/%d', $summary->month, $summary->year) }}</p><p class="mt-1 text-xs text-slate-500">{{ $summary->sourceImport?->original_filename ?? ($summary->source_import_id === null ? 'Input manual' : 'Sumber tidak tersedia') }}</p></td>
                        <td class="px-4 py-4 font-mono text-xs">{{ $summary->employee_number_source }}</td>
                        <td class="px-4 py-4"><p class="font-medium">{{ $summary->employee_name_snapshot }}</p><p class="mt-1 text-xs text-slate-500">{{ $summary->branch_snapshot ?? '—' }} · {{ $summary->department_snapshot ?? '—' }} · {{ $summary->position_snapshot ?? '—' }}</p></td>
                        <td class="px-4 py-4">@if ($summary->user)<p class="font-medium">{{ $summary->user->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $summary->user->employeeProfile?->employee_number ?? 'Tanpa employee number' }} · {{ $summary->user->employeeProfile?->department?->name ?? 'Tanpa divisi' }} · {{ $summary->user->employeeProfile?->position ?? 'Tanpa jabatan' }}</p>@else<span class="text-slate-500">Belum dipetakan</span>@endif</td>
                        <td class="px-4 py-4"><details><summary class="cursor-pointer font-medium text-slate-800">Lihat nilai dan akumulasi</summary><dl class="mt-3 grid min-w-[360px] grid-cols-2 gap-x-5 gap-y-2 text-xs sm:grid-cols-3">@foreach ($metrics as $label => $value)<div class="flex justify-between gap-2"><dt class="text-slate-500">{{ $label }}</dt><dd class="font-mono font-medium">{{ $value === null ? '—' : $value }}</dd></div>@endforeach</dl><p class="mt-3 text-xs font-semibold text-slate-700">Snapshot akumulasi workbook</p><dl class="mt-2 grid min-w-[360px] grid-cols-2 gap-x-5 gap-y-2 text-xs sm:grid-cols-3">@foreach ($sourceAccumulations as $label => $sourceValue)<div class="flex justify-between gap-2"><dt class="text-slate-500">{{ $label }}</dt><dd class="font-mono font-medium">{{ $sourceValue['value'] ?? '—' }}</dd></div>@endforeach</dl><p class="mt-3 text-xs text-slate-500">Verifikasi akumulasi hitung ulang: {{ $summary->cumulative_verification_status }}</p><p class="mt-1 text-xs text-slate-500">Worksheet: {{ $summary->sourceImport?->rows->firstWhere('monthly_attendance_summary_id', $summary->id)?->worksheet_name ?? 'Tidak tersedia' }}</p></details></td>
                        <td class="px-4 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $summary->user_id === null ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' }}">{{ $summary->user_id === null ? 'Belum Dipetakan' : 'Terpetakan' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-12 text-center"><p class="font-medium text-slate-700">Belum ada rekap tersimpan.</p><p class="mt-1 text-sm text-slate-500">Gunakan Import Excel untuk mengunggah workbook dan meninjau datanya.</p></td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="border-t border-slate-100 px-5 py-4">{{ $summaries->links() }}</div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h3 class="font-semibold">Riwayat import</h3></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[760px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">File</th><th class="px-5 py-3">Periode</th><th class="px-5 py-3">Diunggah oleh</th><th class="px-5 py-3">Data</th><th class="px-5 py-3">Status</th><th class="px-5 py-3 text-right">Aksi</th></tr></thead><tbody class="divide-y divide-slate-100">
            @forelse ($imports as $import)
                <tr><td class="px-5 py-4"><p class="font-medium text-slate-900">{{ $import->original_filename }}</p><p class="mt-1 text-xs text-slate-500">{{ $import->created_at->format('d/m/Y H:i') }}</p></td><td class="px-5 py-4">{{ $import->month && $import->year ? sprintf('%02d/%d', $import->month, $import->year) : 'Beberapa periode' }}</td><td class="px-5 py-4">{{ $import->uploadedBy->name }}</td><td class="px-5 py-4">{{ number_format($import->rows_count, 0, ',', '.') }}</td><td class="px-5 py-4"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $import->status }}</span></td><td class="px-5 py-4 text-right"><a href="{{ route('admin.attendance-summaries.imports.show', $import) }}" class="font-semibold text-slate-800 hover:underline">Lihat hasil</a></td></tr>
            @empty
                <tr><td colspan="6" class="px-5 py-12 text-center"><p class="font-medium text-slate-700">Belum ada import rekap.</p><p class="mt-1 text-sm text-slate-500">Pilih file XLSX untuk memulai.</p></td></tr>
            @endforelse
        </tbody></table></div><div class="border-t border-slate-100 px-5 py-4">{{ $imports->links() }}</div>
    </section>
@endcomponent
