@component('layouts.dashboard', ['title' => 'Akun Pegawai', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="text-sm text-slate-500">Manajemen Pegawai / Akun Pegawai</p>
            <h2 class="mt-2 text-2xl font-semibold">Pembuatan Akun Pegawai</h2>
            <p class="mt-1 text-sm text-slate-500">Roster menggunakan kode persis dan snapshot terbaru dari workbook historis.</p>
        </div>
        <form method="POST" action="{{ route('admin.employee-accounts.provision') }}" onsubmit="return confirm('Buat akun untuk seluruh kode yang belum terdaftar? Password sementara hanya ditampilkan satu kali.');">
            @csrf
            <button class="rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-semibold text-white">Buat akun yang belum tersedia</button>
        </form>
    </div>

    @if (session('status'))<div role="status" class="mb-5 rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">{{ session('status') }}</div>@endif
    @if ($errors->any())<div role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>@endif
    @if (session('mapping_review'))<div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm"><p class="font-semibold">Kode atau periode perlu ditinjau manual</p><ul class="mt-2 list-inside list-disc">@foreach (session('mapping_review') as $item)<li>{{ $item }}</li>@endforeach</ul></div>@endif

    <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="border-b border-slate-100 px-5 py-4"><h3 class="font-semibold">Roster sumber ({{ count($roster) }} kode)</h3><p class="mt-1 text-sm text-slate-500">Nama, cabang, divisi, dan jabatan berasal dari catatan terbaru untuk setiap kode.</p></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[1100px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Cabang</th><th class="px-4 py-3">Divisi</th><th class="px-4 py-3">Jabatan</th><th class="px-4 py-3">Histori</th><th class="px-4 py-3">Pemetaan</th><th class="px-4 py-3">Akun</th></tr></thead>
            <tbody class="divide-y divide-slate-100">@foreach ($roster as $entry)
                <tr><td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ $entry['employee_number'] }}</td><td class="px-4 py-3 font-medium">{{ $entry['name'] ?? '—' }}</td><td class="px-4 py-3">{{ $entry['branch'] ?? '—' }}</td><td class="px-4 py-3">{{ $entry['department'] ?? '—' }}</td><td class="px-4 py-3">{{ $entry['position'] ?? '—' }}</td><td class="px-4 py-3">{{ $entry['historical_count'] }} rekap / {{ $entry['workbook_month_count'] }} bulan</td><td class="px-4 py-3">{{ $entry['unmapped_count'] === 0 && $entry['historical_count'] > 0 ? 'Terpetakan' : ($entry['historical_count'] === 0 ? 'Belum diimpor' : $entry['unmapped_count'].' belum dipetakan') }}</td><td class="px-4 py-3">{{ str_replace('_', ' ', ucfirst($entry['account_status'])) }}</td></tr>
            @endforeach</tbody>
        </table></div>
    </section>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5">
        <h3 class="font-semibold">Pemetaan rekap historis</h3>
        <p class="mt-1 text-sm text-slate-600">{{ $roster->sum('unmapped_count') }} rekap belum terhubung. Sistem hanya memetakan jika employee number sama persis; snapshot workbook tidak diubah.</p>
        @if ($roster->sum('unmapped_count') > 0)
            <form method="POST" action="{{ route('admin.employee-accounts.map-historical') }}" class="mt-4" onsubmit="return confirm('Petakan semua kode yang cocok persis? Konflik periode akan dilewati untuk tinjauan manual.');">
                @csrf
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm_mapping" value="1" required class="mt-1 rounded border-slate-300"><span>Saya sudah meninjau roster dan mengonfirmasi pemetaan berdasarkan kode exact.</span></label>
                <button class="mt-3 rounded-lg border border-slate-400 px-4 py-2 text-sm font-semibold">Petakan kode yang cocok persis</button>
            </form>
        @endif
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="border-b border-slate-100 px-5 py-4"><h3 class="font-semibold">Akun pegawai ({{ $employees->count() }})</h3><p class="mt-1 text-sm text-slate-500">Akun baru menunggu aktivasi admin dan wajib mengganti password sementara.</p></div>
        @if ($employees->contains(fn ($employee) => ! $employee->is_active))
            <form method="POST" action="{{ route('admin.employee-accounts.activate') }}" class="border-b border-slate-100 p-4">
                @csrf
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><p class="text-sm text-slate-600">Pilih akun yang sudah ditinjau dan boleh diaktifkan.</p><button class="rounded-lg bg-neutral-900 px-3 py-2 text-sm font-semibold text-white">Aktifkan pilihan</button></div>
                <div class="flex flex-wrap gap-x-5 gap-y-2">@foreach ($employees->where('is_active', false) as $employee)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="user_ids[]" value="{{ $employee->id }}" class="rounded border-slate-300"><span>{{ $employee->employeeProfile?->employee_number }} · {{ $employee->name }} ({{ $employee->activated_at ? 'nonaktif' : 'menunggu aktivasi' }})</span></label>@endforeach</div>
            </form>
        @endif
        <div class="overflow-x-auto"><table class="w-full min-w-[850px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3">Kode / Nama</th><th class="px-4 py-3">Status akun</th><th class="px-4 py-3">Rekap</th><th class="px-4 py-3">Aksi</th></tr></thead><tbody class="divide-y divide-slate-100">
            @forelse ($employees as $employee)
                <tr><td class="px-4 py-3"><a class="font-semibold underline" href="{{ route('admin.employees.show', $employee) }}">{{ $employee->employeeProfile?->employee_number }} · {{ $employee->name }}</a></td><td class="px-4 py-3">{{ $employee->is_active ? 'Aktif' : ($employee->activated_at ? 'Nonaktif' : 'Menunggu aktivasi') }}{{ $employee->must_change_password ? ' · wajib ganti password' : '' }}</td><td class="px-4 py-3">{{ $employee->monthly_attendance_summaries_count }}</td><td class="px-4 py-3"><form method="POST" action="{{ route('admin.employee-accounts.reset-password') }}" onsubmit="return confirm('Reset password akun ini? Password sementara baru hanya ditampilkan satu kali.');">@csrf<input type="hidden" name="user_id" value="{{ $employee->id }}"><button class="text-sm font-semibold underline">Reset password</button></form></td></tr>
            @empty<tr><td colspan="4" class="px-5 py-8 text-center text-sm text-slate-500">Belum ada akun pegawai.</td></tr>@endforelse
        </tbody></table></div>
    </section>
@endcomponent
