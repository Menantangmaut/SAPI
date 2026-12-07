@component('layouts.dashboard', ['title' => 'Preview Import Rekap', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="text-sm text-slate-500"><a href="{{ route('admin.attendance-summaries.index') }}">Rekap absensi bulanan</a> / Preview</p>
            <h2 class="mt-2 text-2xl font-semibold">{{ $import->original_filename }}</h2>
            <p class="mt-1 text-sm text-slate-500">Diunggah {{ $import->created_at->format('d/m/Y H:i') }} oleh {{ $import->uploadedBy->name }} · SHA-256 {{ substr($import->file_hash, 0, 16) }}…</p>
        </div>
        <span class="w-fit rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700">{{ $import->status }}</span>
    </div>

    @if (session('status'))<div role="status" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div role="alert" class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif

    <section aria-label="Ringkasan preview" class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ([['Blok pegawai', $previewCounts['employees']], ['Kandidat dengan kode sama', $previewCounts['matched']], ['Belum dikonfirmasi', $previewCounts['unmapped']], ['Sel kosong', $previewCounts['empty_values']], ['Nol eksplisit', $previewCounts['explicit_zeros']], ['Potensi duplikat', $previewCounts['duplicates']], ['Perubahan divisi / jabatan', $previewCounts['changed_profiles']], ['Peringatan', $previewCounts['warnings']], ['Tidak valid', $previewCounts['invalid']]] as [$label, $value])
            <article class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-sm text-slate-500">{{ $label }}</p><p class="mt-2 text-2xl font-semibold">{{ number_format($value, 0, ',', '.') }}</p></article>
        @endforeach
    </section>

    <section class="mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h3 class="font-semibold">Worksheet dan periode</h3><p class="mt-1 text-sm text-slate-500">Worksheet kosong tidak dibuat menjadi rekap.</p></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[780px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Worksheet</th><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Pegawai</th><th class="px-4 py-3">Sel kosong</th><th class="px-4 py-3">Nol eksplisit</th><th class="px-4 py-3">Catatan</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach (($import->worksheet_summary['worksheets'] ?? []) as $worksheet)
                    <tr><td class="px-4 py-3 font-medium">{{ $worksheet['name'] }}</td><td class="px-4 py-3">{{ $worksheet['period_month'] && $worksheet['period_year'] ? sprintf('%02d/%d', $worksheet['period_month'], $worksheet['period_year']) : 'Tidak terdeteksi' }}</td><td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $worksheet['empty'] ? 'bg-slate-100 text-slate-600' : ($worksheet['employee_count'] > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800') }}">{{ $worksheet['empty'] ? 'Kosong · dilewati' : ($worksheet['employee_count'] > 0 ? 'Data dibaca' : 'Perlu ditinjau') }}</span></td><td class="px-4 py-3">{{ $worksheet['employee_count'] }}</td><td class="px-4 py-3">{{ $worksheet['empty_values_count'] ?? 0 }}</td><td class="px-4 py-3">{{ $worksheet['explicit_zero_count'] ?? 0 }}</td><td class="px-4 py-3 text-xs text-slate-600">{{ implode(' ', $worksheet['warnings'] ?? []) }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
    </section>

    @if ($import->status === 'preview')
        <form method="POST" action="{{ route('admin.attendance-summaries.imports.map', $import) }}" class="mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            @csrf
            @method('PUT')
            <div class="flex flex-col justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center"><div><h3 class="font-semibold">Pemetaan dan validasi pegawai</h3><p class="mt-1 text-sm text-slate-500">Pemetaan hanya tersedia bila employee number profil sama persis dengan kode sumber.</p></div><button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Simpan pemetaan terkonfirmasi</button></div>
            <div class="overflow-x-auto"><table class="w-full min-w-[1350px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Periode / Sheet</th><th class="px-4 py-3">Identitas sumber</th><th class="px-4 py-3">Kode sumber</th><th class="px-4 py-3">Akun SAPI terpilih</th><th class="px-4 py-3">Nilai bulanan Min / S / L / CT / CSH</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Validasi</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        @php
                            $data = $row->parsed_data;
                            $metrics = $data['monthly_metrics'] ?? [];
                            $canMapRow = in_array($row->validation_status, ['unmapped', 'imported_unmapped'], true)
                                || collect($row->validation_messages ?? [])->contains(fn (string $message): bool => str_contains($message, 'periksa pemetaan kode'));
                            $badge = match ($row->validation_status) {
                                'valid', 'imported' => 'bg-emerald-50 text-emerald-700',
                                'unmapped', 'imported_unmapped', 'warning' => 'bg-amber-50 text-amber-800',
                                'duplicate' => 'bg-violet-50 text-violet-800',
                                'invalid' => 'bg-rose-50 text-rose-700',
                                default => 'bg-slate-100 text-slate-700',
                            };
                            $statusLabel = match ($row->validation_status) {
                                'valid' => 'Valid', 'unmapped' => 'Belum Dipetakan', 'warning' => 'Peringatan',
                                'duplicate' => 'Duplikat', 'invalid' => 'Tidak Valid', 'imported' => 'Berhasil',
                                'imported_unmapped' => 'Berhasil · Belum Dipetakan', default => $row->validation_status,
                            };
                            $candidates = $mappingCandidates->get($row->employee_number_source, collect());
                        @endphp
                        <tr class="align-top">
                            <td class="whitespace-nowrap px-4 py-3"><p class="font-medium">{{ sprintf('%02d/%d', $row->month, $row->year) }}</p><p class="mt-0.5 text-xs text-slate-500">{{ $row->worksheet_name }} · baris {{ $row->source_row_number }}</p></td>
                            <td class="px-4 py-3"><p class="font-medium">{{ $data['employee_name_snapshot'] ?? '—' }}</p><p class="mt-1 text-xs text-slate-500">{{ $data['branch_snapshot'] ?? '—' }} · {{ $data['department_snapshot'] ?? '—' }} · {{ $data['position_snapshot'] ?? '—' }}</p></td>
                            <td class="px-4 py-3 font-mono text-xs">{{ $row->employee_number_source ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($canMapRow)
                                    <select name="mappings[{{ $row->id }}]" class="w-80 rounded-lg border border-slate-300 px-2.5 py-2 text-sm"><option value="">Belum dipetakan</option>@foreach ($candidates as $employee)<option value="{{ $employee->id }}" @selected((string) $row->mapped_user_id === (string) $employee->id)>{{ $employee->name }} · {{ $employee->employeeProfile->employee_number }} · {{ $employee->employeeProfile->department?->name ?? 'Tanpa divisi' }} · {{ $employee->employeeProfile->position ?? 'Tanpa jabatan' }}</option>@endforeach</select>
                                    @if ($candidates->isEmpty())<p class="mt-1 text-xs text-amber-800">Belum ada profil dengan kode yang cocok persis.</p>@endif
                                @else
                                    <p>{{ $row->mappedUser?->name ?? 'Belum dipetakan' }}</p>
                                    @if ($row->mappedUser)<p class="mt-1 text-xs text-slate-500">{{ $row->mappedUser->employeeProfile?->employee_number ?? 'Tanpa kode' }} · {{ $row->mappedUser->employeeProfile?->department?->name ?? 'Tanpa divisi' }} · {{ $row->mappedUser->employeeProfile?->position ?? 'Tanpa jabatan' }}</p>@endif
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ $metrics['late_minutes'] ?? '—' }} / {{ $metrics['sick_count'] ?? '—' }} / {{ $metrics['late_count'] ?? '—' }} / {{ $metrics['annual_leave_count'] ?? '—' }} / {{ $metrics['half_day_leave_count'] ?? '—' }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $badge }}">{{ $statusLabel }}</span></td>
                            <td class="max-w-sm px-4 py-3 text-xs text-slate-600">
                                {{ implode(' ', $row->validation_messages ?? []) ?: '—' }}
                                @if ($row->monthlySummary)
                                    <p class="mt-1">Akumulasi: {{ $row->monthlySummary->cumulative_verification_status }}</p>
                                @endif
                                @if ($row->mapping_history)
                                    <p class="mt-1">{{ count($row->mapping_history) }} perubahan pemetaan tercatat.</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">Tidak ada baris rekap untuk ditampilkan.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <label class="flex items-start gap-2 border-t border-slate-100 px-5 py-4 text-sm text-slate-700"><input type="checkbox" name="confirm_mapping" value="1" required class="mt-0.5 rounded border-slate-300"><span>Saya telah membandingkan identitas sumber dengan akun SAPI yang dipilih dan menyetujui pemetaan ini.</span></label>
        </form>
        <div class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Import akan menyimpan snapshot sumber meskipun pegawai belum dipetakan. Akun tidak dibuat otomatis dan data tidak masuk ke presensi harian.</div>
        <div class="flex flex-col-reverse justify-end gap-2 sm:flex-row"><a href="{{ route('admin.attendance-summaries.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700">Kembali</a><form method="POST" action="{{ route('admin.attendance-summaries.imports.confirm', $import) }}" onsubmit="return confirm('Konfirmasi simpan rekap valid termasuk data yang belum dipetakan? Tidak ada akun atau presensi harian yang dibuat.')">@csrf<button class="rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-neutral-700">Konfirmasi import</button></form></div>
    @else
        <section class="mb-5 grid gap-3 sm:grid-cols-3"><article class="rounded-xl border border-emerald-200 bg-emerald-50 p-4"><p class="text-sm text-emerald-800">Berhasil disimpan</p><p class="mt-2 text-2xl font-semibold text-emerald-950">{{ $import->success_count }}</p></article><article class="rounded-xl border border-rose-200 bg-rose-50 p-4"><p class="text-sm text-rose-800">Gagal validasi</p><p class="mt-2 text-2xl font-semibold text-rose-950">{{ $import->failure_count }}</p></article><article class="rounded-xl border border-violet-200 bg-violet-50 p-4"><p class="text-sm text-violet-800">Dilewati</p><p class="mt-2 text-2xl font-semibold text-violet-950">{{ $import->skipped_count }}</p></article></section>
        @php
            $rowsNeedMapping = $rows->filter(fn ($row): bool => $row->validation_status === 'imported_unmapped'
                || collect($row->validation_messages ?? [])->contains(fn (string $message): bool => str_contains($message, 'periksa pemetaan kode')));
        @endphp
        <form method="POST" action="{{ route('admin.attendance-summaries.imports.map', $import) }}" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            @csrf
            @method('PUT')
            <div class="overflow-x-auto"><table class="w-full min-w-[1250px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Periode / worksheet</th><th class="px-4 py-3">Kode sumber</th><th class="px-4 py-3">Identitas sumber</th><th class="px-4 py-3">Akun SAPI</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Audit / validasi</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($rows as $row)
                        @php $candidates = $mappingCandidates->get($row->employee_number_source, collect()); @endphp
                        <tr class="align-top">
                            <td class="px-4 py-3">{{ sprintf('%02d/%d', $row->month, $row->year) }} · {{ $row->worksheet_name }}</td>
                            <td class="px-4 py-3 font-mono text-xs">{{ $row->employee_number_source ?? '—' }}</td>
                            <td class="px-4 py-3"><p class="font-medium">{{ $row->parsed_data['employee_name_snapshot'] ?? '—' }}</p><p class="mt-1 text-xs text-slate-500">{{ $row->parsed_data['branch_snapshot'] ?? '—' }} · {{ $row->parsed_data['department_snapshot'] ?? '—' }} · {{ $row->parsed_data['position_snapshot'] ?? '—' }}</p></td>
                            <td class="px-4 py-3">
                                @if ($row->validation_status === 'imported_unmapped' && $candidates->isNotEmpty())
                                    <select name="mappings[{{ $row->id }}]" class="w-80 rounded-lg border border-slate-300 px-2.5 py-2 text-sm"><option value="">Belum dipetakan</option>@foreach ($candidates as $employee)<option value="{{ $employee->id }}">{{ $employee->name }} · {{ $employee->employeeProfile->employee_number }} · {{ $employee->employeeProfile->department?->name ?? 'Tanpa divisi' }} · {{ $employee->employeeProfile->position ?? 'Tanpa jabatan' }}</option>@endforeach</select>
                                @elseif ($row->mappedUser)
                                    <p>{{ $row->mappedUser->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $row->mappedUser->employeeProfile?->employee_number ?? 'Tanpa kode' }} · {{ $row->mappedUser->employeeProfile?->department?->name ?? 'Tanpa divisi' }} · {{ $row->mappedUser->employeeProfile?->position ?? 'Tanpa jabatan' }}</p>
                                @else
                                    <p>Belum dipetakan</p>
                                    @if ($row->validation_status === 'imported_unmapped')
                                        <p class="mt-1 text-xs text-amber-800">Belum ada profil dengan kode yang cocok persis.</p>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $row->validation_status }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ implode(' ', $row->validation_messages ?? []) ?: '—' }}
                                @if ($row->mapping_history)
                                    @php $lastMapping = collect($row->mapping_history)->last(); @endphp
                                    <p class="mt-1">{{ count($row->mapping_history) }} perubahan. Terakhir oleh {{ $row->mappedBy?->name ?? 'admin tidak tersedia' }} pada {{ isset($lastMapping['changed_at']) ? \Illuminate\Support\Carbon::parse($lastMapping['changed_at'])->format('d/m/Y H:i') : 'waktu tidak tersedia' }}.</p>
                                @endif
                                @if ($row->monthlySummary)
                                    <p class="mt-1">Akumulasi: {{ $row->monthlySummary->cumulative_verification_status }}</p>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($rowsNeedMapping->isNotEmpty() && $mappingCandidates->isNotEmpty())
                <label class="flex items-start gap-2 border-t border-slate-100 px-5 py-4 text-sm text-slate-700"><input type="checkbox" name="confirm_mapping" value="1" required class="mt-0.5 rounded border-slate-300"><span>Saya telah membandingkan identitas sumber dengan akun SAPI yang dipilih dan menyetujui pemetaan ini.</span></label>
                <div class="flex justify-end border-t border-slate-100 px-5 py-4"><button class="rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-neutral-700">Konfirmasi dan simpan pemetaan</button></div>
            @endif
        </form>
    @endif
@endcomponent
