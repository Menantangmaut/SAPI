<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSummaryImport;
use App\Models\AttendanceSummaryImportRow;
use App\Models\User;
use App\Services\AttendanceSummaryImportService;
use App\Services\ManualMonthlyAttendanceSummaryService;
use App\Services\MonthlyAttendanceSummaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AttendanceSummaryImportController extends Controller
{
    private const MAX_FILE_SIZE_KB = 10240;

    private const MAX_ARCHIVE_ENTRIES = 1000;

    private const MAX_EXPANDED_ARCHIVE_BYTES = 52428800;

    private const MAX_ARCHIVE_ENTRY_BYTES = 26214400;

    /** @var array<string, string> */
    private const MANUAL_METRICS = [
        'late_minutes' => 'Min. · Total menit terlambat',
        'sick_count' => 'S · Sakit',
        'early_departure_count' => 'PLA · Pulang lebih awal',
        'late_count' => 'L · Terlambat',
        'alpha_count' => 'A · Alpha',
        'annual_leave_count' => 'CT · Cuti tahunan',
        'business_trip_count' => 'BT · Perjalanan dinas',
        'no_attendance_count' => 'NA · Tidak hadir',
        'no_clock_out_count' => 'NO · Tidak check-out',
        'no_clock_in_count' => 'NI · Tidak check-in',
        'permission_count' => 'I · Izin',
        'special_leave_count' => 'CK · Cuti khusus',
        'half_day_leave_count' => 'CSH · Setengah hari cuti',
        'manual_attendance_count' => 'AM · Presensi manual',
    ];

    /** @var array<string, string> */
    private const MANUAL_ACCUMULATIONS = [
        'annual_leave_entitlement_snapshot' => 'JATAH cuti',
        'annual_leave_taken_source' => 'SUDAH DIAMBIL · Snapshot sumber',
        'annual_leave_balance_source' => 'SISA CUTI · Snapshot sumber',
        'late_ytd_source' => 'TERLAMBAT · Snapshot sumber tahun berjalan',
        'sick_ytd_source' => 'SAKIT · Snapshot sumber tahun berjalan',
    ];

    public function createManual(): View
    {
        $employees = User::query()
            ->where('role', UserRole::Employee->value)
            ->whereHas('employeeProfile')
            ->with('employeeProfile')
            ->orderBy('name')
            ->get();

        return view('admin.attendance-summaries.manual-create', [
            'employees' => $employees,
            'metrics' => self::MANUAL_METRICS,
            'accumulations' => self::MANUAL_ACCUMULATIONS,
            'currentYear' => now(config('app.timezone'))->year,
            'currentMonth' => now(config('app.timezone'))->month,
        ]);
    }

    public function storeManual(Request $request, ManualMonthlyAttendanceSummaryService $summaries): RedirectResponse
    {
        $metricRules = [];
        foreach (array_keys(self::MANUAL_METRICS) as $field) {
            $metricRules['metrics.'.$field] = $field === 'late_minutes'
                ? ['present', 'nullable', 'integer', 'min:0', 'max:4294967295']
                : ['present', 'nullable', 'numeric', 'min:0', 'max:999999.99'];
        }

        $accumulationRules = [];
        foreach (array_keys(self::MANUAL_ACCUMULATIONS) as $field) {
            $accumulationRules['accumulations.'.$field] = ['present', 'nullable', 'numeric', 'min:0', 'max:999999.99'];
        }

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Employee->value)],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'metrics' => ['required', 'array:'.implode(',', array_keys(self::MANUAL_METRICS))],
            'accumulations' => ['required', 'array:'.implode(',', array_keys(self::MANUAL_ACCUMULATIONS))],
            ...$metricRules,
            ...$accumulationRules,
        ], [
            'user_id.exists' => 'Pilih akun pegawai yang valid.',
            'month.between' => 'Bulan harus antara Januari dan Desember.',
            'year.between' => 'Tahun harus antara 2000 dan 2100.',
            '*.min' => 'Nilai rekap tidak boleh negatif.',
        ]);

        $summary = $summaries->create($validated);

        return redirect()->route('admin.attendance-summaries.index', [
            'month' => $summary->month,
            'year' => $summary->year,
        ])->with('status', 'Rekap manual '.$summary->employee_number_source.' untuk '.sprintf('%02d/%d', $summary->month, $summary->year).' berhasil disimpan.');
    }

    public function index(Request $request, MonthlyAttendanceSummaryService $summaries): View
    {
        $filters = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $historicalPeriods = $summaries->availablePeriods();

        return view('admin.attendance-summaries.index', [
            'summaries' => $summaries->query($filters)
                ->with(['user.employeeProfile.department', 'sourceImport.rows', 'importRow'])
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->orderBy('employee_name_snapshot')
                ->paginate(25, ['*'], 'summaries_page'),
            'filters' => $filters,
            'historicalYears' => $historicalPeriods->pluck('year')->unique()->values(),
            'imports' => AttendanceSummaryImport::query()
                ->with('uploadedBy')
                ->withCount('rows')
                ->latest()
                ->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('admin.attendance-summaries.create');
    }

    public function store(Request $request, AttendanceSummaryImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'workbook' => ['required', 'file', 'mimes:xlsx', 'max:'.self::MAX_FILE_SIZE_KB],
        ], [
            'workbook.required' => 'Pilih file Excel yang akan diimpor.',
            'workbook.mimes' => 'File harus berformat XLSX.',
            'workbook.max' => 'Ukuran file maksimal 10 MB.',
        ]);

        $file = $validated['workbook'];
        $mimeType = $file->getMimeType();

        if (! in_array($mimeType, [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
        ], true)) {
            return back()->withErrors(['workbook' => 'Tipe konten file tidak dikenali sebagai XLSX.'])->withInput();
        }

        if (! extension_loaded('zip') || ! class_exists(\ZipArchive::class)) {
            return back()->withErrors(['workbook' => 'Ekstensi ZIP belum aktif pada proses PHP web. Muat ulang worker PHP/Laragon lalu coba kembali.'])->withInput();
        }

        if (! $this->isSafeXlsxArchive($file->getRealPath())) {
            return back()->withErrors(['workbook' => 'Struktur workbook tidak valid atau ukuran konten di dalam arsip terlalu besar.'])->withInput();
        }

        $originalFilename = mb_substr(basename($file->getClientOriginalName()), 0, 255);
        $storedFilename = bin2hex(random_bytes(24)).'.xlsx';
        $storedPath = $file->storeAs('attendance-summary-imports', $storedFilename, 'local');

        if ($storedPath === false) {
            return back()->withErrors(['workbook' => 'File tidak dapat disimpan secara aman.']);
        }

        $absolutePath = Storage::disk('local')->path($storedPath);

        try {
            $fileHash = hash_file('sha256', $absolutePath);
            if ($fileHash === false) {
                throw new RuntimeException('File yang disimpan tidak dapat diverifikasi.');
            }

            $batch = $importer->stage($absolutePath, $storedPath, $originalFilename, $fileHash, $request->user());
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPath);

            $message = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'File tidak dapat diproses. Periksa workbook dan coba kembali.';

            return back()->withErrors(['workbook' => $message]);
        }

        return redirect()->route('admin.attendance-summaries.imports.show', $batch)
            ->with('status', 'Workbook berhasil dianalisis. Tinjau preview sebelum mengonfirmasi import.');
    }

    public function show(AttendanceSummaryImport $import): View
    {
        $import->load(['uploadedBy', 'rows.mappedUser.employeeProfile.department', 'rows.monthlySummary', 'rows.mappedBy']);
        $rows = $import->rows;
        $needsMapping = $import->status === 'preview' || $rows->contains(fn (AttendanceSummaryImportRow $row): bool => in_array($row->validation_status, ['unmapped', 'imported_unmapped'], true)
            || collect($row->validation_messages ?? [])->contains(fn (string $message): bool => str_contains($message, 'periksa pemetaan kode')));
        $sourceCodes = $rows->pluck('employee_number_source')->filter()->unique()->values();
        $mappingCandidates = $needsMapping
            ? User::query()
                ->where('role', UserRole::Employee->value)
                ->whereHas('employeeProfile', fn ($query) => $query->whereIn('employee_number', $sourceCodes))
                ->with('employeeProfile.department')
                ->orderBy('name')
                ->get()
                ->groupBy(fn (User $user): string => (string) $user->employeeProfile?->employee_number)
            : collect();
        $duplicates = $rows->where('validation_status', 'duplicate')->count();
        $invalid = $rows->where('validation_status', 'invalid')->count();
        $unmapped = $rows->where('validation_status', 'unmapped')->count();
        $warning = $rows->filter(fn (AttendanceSummaryImportRow $row): bool => ($row->validation_messages ?? []) !== [])->count();
        $changedProfiles = $rows
            ->filter(fn (AttendanceSummaryImportRow $row): bool => $row->employee_number_source !== null)
            ->groupBy('employee_number_source')
            ->filter(function ($employeeRows): bool {
                return $employeeRows->pluck('parsed_data.department_snapshot')->filter()->unique()->count() > 1
                    || $employeeRows->pluck('parsed_data.position_snapshot')->filter()->unique()->count() > 1;
            })
            ->count();

        return view('admin.attendance-summaries.show', [
            'import' => $import,
            'rows' => $rows,
            'mappingCandidates' => $mappingCandidates,
            'previewCounts' => [
                'employees' => $rows->count(),
                'matched' => $rows->filter(fn (AttendanceSummaryImportRow $row): bool => $mappingCandidates->has($row->employee_number_source))->count(),
                'unmapped' => $unmapped,
                'empty_values' => collect($import->worksheet_summary['worksheets'] ?? [])->sum('empty_values_count'),
                'explicit_zeros' => collect($import->worksheet_summary['worksheets'] ?? [])->sum('explicit_zero_count'),
                'duplicates' => $duplicates,
                'warnings' => $warning,
                'invalid' => $invalid,
                'changed_profiles' => $changedProfiles,
            ],
        ]);
    }

    public function map(Request $request, AttendanceSummaryImport $import, AttendanceSummaryImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'mappings' => ['nullable', 'array'],
            'mappings.*' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Employee->value)],
            'confirm_mapping' => ['required', 'accepted'],
        ]);

        $importer->saveMappings($import, $validated['mappings'] ?? [], $request->user());

        return redirect()->route('admin.attendance-summaries.imports.show', $import)
            ->with('status', 'Pemetaan pegawai berhasil disimpan.');
    }

    public function confirm(AttendanceSummaryImport $import, AttendanceSummaryImportService $importer): RedirectResponse
    {
        $completedImport = $importer->confirm($import);

        return redirect()->route('admin.attendance-summaries.imports.show', $completedImport)
            ->with('status', 'Import selesai. Periksa jumlah data berhasil, gagal, dan dilewati.');
    }

    private function isSafeXlsxArchive(string|false $path): bool
    {
        if (! is_string($path) || ! is_file($path) || is_link($path)) {
            return false;
        }

        $resolvedPath = realpath($path);
        if ($resolvedPath === false || ! is_readable($resolvedPath)) {
            return false;
        }

        $archive = new \ZipArchive;
        if ($archive->open($resolvedPath, \ZipArchive::CHECKCONS) !== true) {
            return false;
        }

        try {
            if ($archive->numFiles === 0 || $archive->numFiles > self::MAX_ARCHIVE_ENTRIES
                || $archive->locateName('[Content_Types].xml') === false
                || $archive->locateName('xl/workbook.xml') === false) {
                return false;
            }

            $seenNames = [];
            $expandedSize = 0;
            $actualExpandedSize = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $stat = $archive->statIndex($index);
                if ($stat === false || ! isset($stat['name'], $stat['size'], $stat['comp_size'])) {
                    return false;
                }

                $name = $stat['name'];
                $entrySize = (int) $stat['size'];
                $compressedSize = (int) $stat['comp_size'];
                if (! is_string($name) || ! $this->isSafeArchiveEntryName($name) || isset($seenNames[$name])
                    || $entrySize < 0 || $entrySize > self::MAX_ARCHIVE_ENTRY_BYTES
                    || $compressedSize < 0 || ($entrySize > 0 && $compressedSize === 0)) {
                    return false;
                }

                $operatingSystem = 0;
                $externalAttributes = 0;
                if ($archive->getExternalAttributesIndex($index, $operatingSystem, $externalAttributes)
                    && $operatingSystem === \ZipArchive::OPSYS_UNIX
                    && (($externalAttributes >> 16) & 0170000) === 0120000) {
                    return false;
                }

                $seenNames[$name] = true;
                $expandedSize += $entrySize;
                if ($expandedSize > self::MAX_EXPANDED_ARCHIVE_BYTES) {
                    return false;
                }

                if (str_ends_with($name, '/')) {
                    if ($entrySize !== 0) {
                        return false;
                    }

                    continue;
                }

                $stream = $archive->getStream($name);
                if ($stream === false) {
                    return false;
                }

                $actualEntrySize = 0;
                try {
                    while (! feof($stream)) {
                        $chunk = fread($stream, 8192);
                        if ($chunk === false || ($chunk === '' && ! feof($stream))) {
                            return false;
                        }

                        $chunkSize = strlen($chunk);
                        $actualEntrySize += $chunkSize;
                        $actualExpandedSize += $chunkSize;

                        if ($actualEntrySize > self::MAX_ARCHIVE_ENTRY_BYTES
                            || $actualExpandedSize > self::MAX_EXPANDED_ARCHIVE_BYTES) {
                            return false;
                        }
                    }
                } finally {
                    fclose($stream);
                }

                if ($actualEntrySize !== $entrySize) {
                    return false;
                }
            }

            return $this->isValidXmlEntry($archive, '[Content_Types].xml')
                && $this->isValidXmlEntry($archive, 'xl/workbook.xml');
        } finally {
            $archive->close();
        }
    }

    private function isSafeArchiveEntryName(string $name): bool
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\')
            || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
            return false;
        }

        $segments = explode('/', rtrim($name, '/'));

        return ! in_array('..', $segments, true) && ! in_array('.', $segments, true);
    }

    private function isValidXmlEntry(\ZipArchive $archive, string $name): bool
    {
        $contents = $archive->getFromName($name);
        if (! is_string($contents)) {
            return false;
        }

        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            return simplexml_load_string($contents, options: LIBXML_NONET | LIBXML_COMPACT) !== false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }
}
