@component('layouts.dashboard', ['title' => 'Import Rekap Excel', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-6"><p class="text-sm text-slate-500"><a href="{{ route('admin.attendance-summaries.index') }}">Rekap absensi bulanan</a> / Import Excel</p><h2 class="mt-2 text-2xl font-semibold">Import rekap dari Excel</h2><p class="mt-1 text-sm text-slate-500">Workbook dibaca untuk preview. Data belum disimpan sebagai rekap sampai administrator mengonfirmasi.</p></div>
    @if ($errors->any())<div role="alert" class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
    <section class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <form method="POST" action="{{ route('admin.attendance-summaries.imports.store') }}" enctype="multipart/form-data" class="grid gap-5">
            @csrf
            <label class="grid gap-2 text-sm font-medium text-slate-700">File workbook XLSX
                <input type="file" name="workbook" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm file:mr-4 file:rounded-md file:border-0 file:bg-neutral-900 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-white">
                <span class="text-xs font-normal text-slate-500">Maksimal 10 MB. File disimpan pada private storage dan tidak tersedia dari direktori publik.</span>
            </label>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600"><p class="font-semibold text-slate-800">Sebelum mengonfirmasi</p><ul class="mt-2 grid list-disc gap-1 pl-5"><li>Tinjau periode, worksheet kosong, dan nilai yang belum tersedia.</li><li>Petakan kode pegawai yang belum cocok melalui preview.</li><li>Nilai kumulatif formula dihitung ulang dari data bulanan dan formula sumber disimpan sebagai snapshot audit.</li></ul></div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"><a href="{{ route('admin.attendance-summaries.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700">Batal</a><button class="rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-neutral-700">Baca workbook</button></div>
        </form>
    </section>
@endcomponent
