@component('layouts.dashboard', ['title' => 'Input Rekap Manual', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-6">
        <p class="text-sm text-slate-500"><a href="{{ route('admin.attendance-summaries.index') }}">Rekap absensi bulanan</a> / Input manual</p>
        <h2 class="mt-2 text-2xl font-semibold">Input rekap absensi bulanan</h2>
        <p class="mt-1 text-sm text-slate-500">Rekap disimpan pada histori bulanan yang sama dengan hasil import dan tidak membuat catatan presensi harian.</p>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <p class="font-semibold">Rekap belum disimpan.</p>
            <ul class="mt-1 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.attendance-summaries.manual.store') }}" class="grid gap-5">
        @csrf
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            <h3 class="font-semibold text-slate-900">Pegawai dan periode</h3>
            <p class="mt-1 text-sm text-slate-500">Satu pegawai hanya dapat memiliki satu rekap pada setiap bulan.</p>
            <div class="mt-5 grid gap-4 sm:grid-cols-3">
                <label class="grid gap-1.5 text-sm font-medium text-slate-700">Pegawai
                    <select name="user_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        <option value="">Pilih pegawai</option>
                        @foreach ($employees as $employee)
                            <option value="{{ $employee->id }}" @selected((string) old('user_id') === (string) $employee->id)>{{ $employee->name }} · {{ $employee->employeeProfile->employee_number }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1.5 text-sm font-medium text-slate-700">Bulan
                    <select name="month" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        @foreach (range(1, 12) as $month)
                            <option value="{{ $month }}" @selected((int) old('month', $currentMonth) === $month)>{{ \Illuminate\Support\Carbon::create(2026, $month, 1)->locale('id')->translatedFormat('F') }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1.5 text-sm font-medium text-slate-700">Tahun
                    <input type="number" name="year" min="2000" max="2100" required value="{{ old('year', $currentYear) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                </label>
            </div>
            <p class="mt-4 rounded-lg bg-slate-50 p-3 text-xs leading-5 text-slate-600">Jika rekap untuk pegawai dan periode ini sudah ada, sistem menolak penyimpanan dan tidak menimpa data lama. Untuk mengoreksi rekap yang ada, gunakan proses koreksi yang terpisah.</p>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            <div>
                <h3 class="font-semibold text-slate-900">Nilai rekap bulanan</h3>
                <p class="mt-1 text-sm text-slate-500">Kosong berarti tidak tersedia; isi 0 bila nilai memang nol. Angka pecahan diperbolehkan selain total menit.</p>
            </div>
            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($metrics as $field => $label)
                    <label class="grid gap-1.5 text-sm font-medium text-slate-700">{{ $label }}
                        <input type="number" name="metrics[{{ $field }}]" min="0" max="{{ $field === 'late_minutes' ? '4294967295' : '999999.99' }}" step="{{ $field === 'late_minutes' ? '1' : '0.01' }}" value="{{ old('metrics.'.$field) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    </label>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            <div>
                <h3 class="font-semibold text-slate-900">Snapshot akumulasi sumber</h3>
                <p class="mt-1 text-sm text-slate-500">Opsional. Nilai yang dimasukkan disimpan sebagai snapshot sumber. Akumulasi tahun berjalan di sistem tetap dihitung dari rekap tiap bulan berdasarkan kode pegawai dan periodenya.</p>
            </div>
            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($accumulations as $field => $label)
                    <label class="grid gap-1.5 text-sm font-medium text-slate-700">{{ $label }}
                        <input type="number" name="accumulations[{{ $field }}]" min="0" max="999999.99" step="0.01" value="{{ old('accumulations.'.$field) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    </label>
                @endforeach
            </div>
        </section>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <a href="{{ route('admin.attendance-summaries.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700">Batal</a>
            <button type="submit" class="rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-neutral-700">Simpan rekap</button>
        </div>
    </form>
@endcomponent
