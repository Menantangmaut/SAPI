<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceType;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Department;
use App\Services\MonthlyAttendanceSummaryService;
use App\Services\WorkCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceReportController extends Controller
{
    public function index(Request $request, WorkCalendarService $calendar, MonthlyAttendanceSummaryService $summaries): View
    {
        $filters = $this->validatedFilters($request);
        if ($filters['source'] === 'historical') {
            $historical = $summaries->query($filters)
                ->with(['user', 'sourceImport', 'importRow'])
                ->orderByDesc('year')->orderByDesc('month')->orderBy('employee_name_snapshot')
                ->paginate(25)->withQueryString();

            return view('admin.reports.attendances.index', [
                'source' => 'historical', 'filters' => $filters, 'historicalSummaries' => $historical,
                'departments' => Department::query()->orderBy('name')->get(),
                'periodLabel' => $this->historicalPeriodLabel($filters),
            ]);
        }

        $query = $this->reportQuery($filters);
        $attendances = (clone $query)->latest('attendance_date')->latest('recorded_at')->paginate(25)->withQueryString();
        $dayStatuses = $calendar->dayStatuses($attendances->getCollection()->pluck('attendance_date')->all());
        [$periodStart, $periodEnd] = $this->periodBounds($filters);

        return view('admin.reports.attendances.index', [
            'attendances' => $attendances,
            'source' => 'daily',
            'departments' => Department::query()->orderBy('name')->get(),
            'attendanceTypes' => AttendanceType::cases(),
            'filters' => $filters,
            'dayStatuses' => $dayStatuses,
            'workSummary' => $calendar->periodSummary($periodStart, $periodEnd),
            'summary' => [
                'hadir' => (clone $query)->where('attendance_type', AttendanceType::Hadir->value)->count(),
                'on_site' => (clone $query)->where('attendance_type', AttendanceType::OnSite->value)->count(),
                'sakit' => (clone $query)->where('attendance_type', AttendanceType::Sakit->value)->count(),
                'late' => (clone $query)->where('attendance_type', '!=', AttendanceType::Sakit->value)->where('is_late', true)->count(),
                'late_minutes' => (int) (clone $query)->where('attendance_type', '!=', AttendanceType::Sakit->value)->sum('late_minutes'),
                'employees' => (clone $query)->distinct()->count('user_id'),
            ],
        ]);
    }

    public function export(Request $request, MonthlyAttendanceSummaryService $summaries): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        if ($filters['source'] === 'historical') {
            $filename = isset($filters['month'], $filters['year'])
                ? sprintf('rekap_historis_%04d-%02d.csv', $filters['year'], $filters['month'])
                : 'rekap_historis_'.now(config('app.timezone'))->format('Y-m-d').'.csv';

            return response()->streamDownload(function () use ($filters, $summaries): void {
                $output = fopen('php://output', 'w');
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['Periode', 'Kode Sumber', 'Nama Snapshot', 'Cabang Snapshot', 'Divisi Snapshot', 'Jabatan Snapshot', 'Min.', 'S.', 'PLA.', 'L.', 'A.', 'CT.', 'BT.', 'NA.', 'NO.', 'NI.', 'I.', 'CK.', 'CSH.', 'AM.', 'Jatah', 'Sudah Diambil YTD', 'Sisa Cuti YTD', 'Terlambat YTD', 'Sakit YTD', 'File Sumber', 'Worksheet', 'Status Pemetaan']);

                $summaries->query($filters)->with(['sourceImport', 'importRow'])
                    ->orderBy('year')->orderBy('month')->orderBy('employee_number_source')
                    ->chunk(500, function ($rows) use ($output): void {
                        foreach ($rows as $summary) {
                            $values = [
                                sprintf('%04d-%02d', $summary->year, $summary->month), $summary->employee_number_source,
                                $summary->employee_name_snapshot, $summary->branch_snapshot, $summary->department_snapshot,
                                $summary->position_snapshot, $summary->late_minutes, $summary->sick_count,
                                $summary->early_departure_count, $summary->late_count, $summary->alpha_count,
                                $summary->annual_leave_count, $summary->business_trip_count, $summary->no_attendance_count,
                                $summary->no_clock_out_count, $summary->no_clock_in_count, $summary->permission_count,
                                $summary->special_leave_count, $summary->half_day_leave_count, $summary->manual_attendance_count,
                                $summary->annual_leave_entitlement_snapshot, $summary->annual_leave_taken_ytd,
                                $summary->annual_leave_balance_ytd, $summary->late_ytd_count, $summary->sick_ytd_count,
                                $summary->sourceImport?->original_filename, $summary->importRow?->worksheet_name,
                                $summary->user_id === null ? 'Belum Dipetakan' : 'Terpetakan',
                            ];
                            fputcsv($output, array_map(fn ($value): string => $this->safeCsvCell((string) ($value ?? '')), $values));
                        }
                    });

                fclose($output);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $filename = isset($filters['month'], $filters['year'])
            ? sprintf('laporan_presensi_%04d-%02d.csv', $filters['year'], $filters['month'])
            : 'laporan_presensi_'.now(config('app.timezone'))->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($filters): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Kode Pegawai', 'Nama Pegawai', 'Divisi', 'Jabatan', 'Tanggal', 'Jenis Hari', 'Kategori', 'Waktu Presensi', 'Waktu Pencatatan', 'Status Keterlambatan', 'Menit Keterlambatan', 'Keterangan']);

            $this->reportQuery($filters)->orderBy('attendance_date')->orderBy('id')->chunk(500, function ($attendances) use ($output): void {
                $dayStatuses = app(WorkCalendarService::class)->dayStatuses($attendances->pluck('attendance_date')->all());

                foreach ($attendances as $attendance) {
                    $profile = $attendance->user->employeeProfile;
                    $dayStatus = $dayStatuses[$attendance->attendance_date->toDateString()];
                    $dayType = $dayStatus['holiday']?->name ?? ($dayStatus['is_workday'] ? 'Hari kerja' : ($dayStatus['is_weekend'] ? 'Akhir pekan' : 'Hari non-kerja'));
                    $row = [
                        $profile?->employee_number,
                        $attendance->user->name,
                        $profile?->department?->name,
                        $profile?->position,
                        $attendance->attendance_date->format('Y-m-d'),
                        $dayType,
                        $attendance->attendance_type->label(),
                        $attendance->check_in_at?->timezone(config('app.timezone'))->format('H:i:s'),
                        $attendance->recorded_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                        $attendance->is_late && $attendance->attendance_type !== AttendanceType::Sakit ? 'Terlambat' : 'Tidak terlambat',
                        (string) ($attendance->attendance_type === AttendanceType::Sakit ? 0 : $attendance->late_minutes),
                        $attendance->notes,
                    ];

                    fputcsv($output, array_map(fn ($value): string => $this->safeCsvCell((string) ($value ?? '')), $row));
                }
            });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{source: string, start_date?: string, end_date?: string, month?: int, year?: int, search?: string, department_id?: int, attendance_type?: string, lateness?: string} */
    private function validatedFilters(Request $request): array
    {
        $filters = $request->validate([
            'source' => ['nullable', Rule::in(['daily', 'historical'])],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'search' => ['nullable', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'attendance_type' => ['nullable', Rule::in(array_map(fn (AttendanceType $type): string => $type->value, AttendanceType::cases()))],
            'lateness' => ['nullable', Rule::in(['late', 'ontime'])],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal awal.',
            'department_id.exists' => 'Divisi tidak ditemukan.',
            'attendance_type.in' => 'Kategori presensi tidak valid.',
            'lateness.in' => 'Filter keterlambatan tidak valid.',
        ]) + ['source' => (string) $request->input('source', 'daily')];

        if (in_array($filters['source'], ['daily', 'historical'], true)
            && isset($filters['month']) && ! isset($filters['year'])) {
            $filters['year'] = CarbonImmutable::now(config('app.timezone'))->year;
        }

        return $filters;
    }

    /** @param array<string, mixed> $filters */
    private function historicalPeriodLabel(array $filters): string
    {
        if (isset($filters['month'], $filters['year'])) {
            return CarbonImmutable::create((int) $filters['year'], (int) $filters['month'], 1, 0, 0, 0, config('app.timezone'))
                ->locale('id')->translatedFormat('F Y');
        }

        if (isset($filters['year'])) {
            return 'Seluruh bulan tahun '.$filters['year'];
        }

        return 'Seluruh periode historis';
    }

    /** @param array<string, mixed> $filters */
    private function reportQuery(array $filters): Builder
    {
        return Attendance::query()
            ->with(['user.employeeProfile.department'])
            ->when($filters['start_date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('attendance_date', '>=', $date))
            ->when($filters['end_date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('attendance_date', '<=', $date))
            ->when($filters['month'] ?? null, fn (Builder $query, int $month) => $query->whereMonth('attendance_date', $month))
            ->when($filters['year'] ?? null, fn (Builder $query, int $year) => $query->whereYear('attendance_date', $year))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->whereHas('user', function (Builder $userQuery) use ($search): void {
                    $userQuery->where(function (Builder $nested) use ($search): void {
                        $nested->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhereHas('employeeProfile', fn (Builder $profileQuery) => $profileQuery->where('employee_number', 'like', "%{$search}%"));
                    });
                });
            })
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $departmentId) => $query->whereHas('user.employeeProfile', fn (Builder $profileQuery) => $profileQuery->where('department_id', $departmentId)))
            ->when($filters['attendance_type'] ?? null, fn (Builder $query, string $type) => $query->where('attendance_type', $type))
            ->when(($filters['lateness'] ?? null) === 'late', fn (Builder $query) => $query->where('attendance_type', '!=', AttendanceType::Sakit->value)->where('is_late', true))
            ->when(($filters['lateness'] ?? null) === 'ontime', fn (Builder $query) => $query->where(function (Builder $nested): void {
                $nested->where('attendance_type', AttendanceType::Sakit->value)->orWhere('is_late', false);
            }));
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: string}
     */
    private function periodBounds(array $filters): array
    {
        $today = CarbonImmutable::now(config('app.timezone'));
        $start = $today->startOfMonth();
        $end = $today->endOfMonth();

        if (! isset($filters['year']) && ! isset($filters['month']) && (isset($filters['start_date']) || isset($filters['end_date']))) {
            $anchor = CarbonImmutable::parse($filters['start_date'] ?? $filters['end_date'], config('app.timezone'));
            $start = $anchor->startOfMonth();
            $end = (isset($filters['end_date']) ? CarbonImmutable::parse($filters['end_date'], config('app.timezone')) : $anchor)->endOfMonth();
        }

        if (isset($filters['year'])) {
            $yearStart = CarbonImmutable::create((int) $filters['year'], 1, 1, 0, 0, 0, config('app.timezone'));
            $start = $yearStart;
            $end = $yearStart->endOfYear();
        }

        if (isset($filters['month'])) {
            $monthStart = CarbonImmutable::create(
                (int) ($filters['year'] ?? $today->year),
                (int) $filters['month'],
                1,
                0,
                0,
                0,
                config('app.timezone'),
            );
            $start = $monthStart;
            $end = $monthStart->endOfMonth();
        }

        if (isset($filters['start_date'])) {
            $start = max($start, CarbonImmutable::parse($filters['start_date'], config('app.timezone')));
        }

        if (isset($filters['end_date'])) {
            $end = min($end, CarbonImmutable::parse($filters['end_date'], config('app.timezone')));
        }

        return [$start->toDateString(), $end->toDateString()];
    }
}
