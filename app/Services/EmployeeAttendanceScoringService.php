<?php

namespace App\Services;

use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class EmployeeAttendanceScoringService
{
    private const BENEFIT_CRITERIA = ['C1', 'C2'];

    private const COST_CRITERIA = ['C3', 'C4'];

    public function __construct(private WorkCalendarService $calendar) {}

    /**
     * @return array{
     *   alternatives: array<int, array<string, mixed>>,
     *   calendar_snapshot: array<int, array<string, mixed>>,
     *   period_workdays: int,
     *   period_holidays: int,
     *   period_start: string,
     *   period_end: string
     * }
     */
    public function collect(int $month, int $year): array
    {
        $periodStart = CarbonImmutable::create($year, $month, 1, 0, 0, 0, config('app.timezone'))->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();
        $dates = [];

        for ($date = $periodStart; $date <= $periodEnd; $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        $dayStatuses = $this->calendar->dayStatuses($dates);
        $calendarSnapshot = [];

        foreach ($dates as $date) {
            $status = $dayStatuses[$date];
            $calendarSnapshot[] = [
                'date' => $date,
                'is_workday' => $status['is_workday'],
                'is_weekend' => $status['is_weekend'],
                'holiday' => $status['holiday'] === null ? null : [
                    'name' => $status['holiday']->name,
                    'type' => $status['holiday']->type,
                ],
                'schedule_effective_from' => $status['effective_from'],
                'schedule_work_days' => $status['work_days'],
            ];
        }

        $employees = User::query()
            ->where('role', UserRole::Employee->value)
            ->whereDate('created_at', '<=', $periodEnd->toDateString())
            ->whereHas('employeeProfile', fn ($query) => $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $periodEnd->toDateString()))
            ->with('employeeProfile.department')
            ->orderBy('name')
            ->get();
        $attendanceMetrics = $this->attendanceMetrics($periodStart->toDateString(), $periodEnd->toDateString());
        $alternatives = [];

        foreach ($employees as $employee) {
            $profile = $employee->employeeProfile;
            $hireDate = $profile->hire_date?->toDateString();
            $accountDate = $employee->created_at->timezone(config('app.timezone'))->toDateString();
            $employmentStart = max($periodStart->toDateString(), $hireDate ?? $accountDate);
            $employeeCalendarDays = collect($calendarSnapshot)
                ->filter(fn (array $day): bool => $day['date'] >= $employmentStart);
            $workdaysCount = $employeeCalendarDays->where('is_workday', true)->count();
            $holidaysCount = $employeeCalendarDays->whereNotNull('holiday')->count();
            $metrics = $attendanceMetrics->get($employee->id);
            $attendanceCount = (int) ($metrics->attendance_count ?? 0);
            $lateMinutes = (int) ($metrics->late_minutes ?? 0);

            $alternatives[] = [
                'user_id' => $employee->id,
                'employee_number' => $profile->employee_number,
                'employee_name' => $employee->name,
                'department_name' => $profile->department?->name,
                'position' => $profile->position,
                'hire_date' => $hireDate,
                'status' => $attendanceCount > 0 ? 'ranked' : 'insufficient_data',
                'workdays_count' => $workdaysCount,
                'holidays_count' => $holidaysCount,
                'attendance_count' => $attendanceCount,
                'late_events' => (int) ($metrics->late_events ?? 0),
                'late_minutes' => $lateMinutes,
                'raw_criteria' => [
                    'C1' => (int) ($metrics->hadir_count ?? 0),
                    'C2' => (int) ($metrics->on_site_count ?? 0),
                    'C3' => (int) ($metrics->sakit_count ?? 0),
                    'C4' => $lateMinutes,
                ],
            ];
        }

        $periodWorkdays = collect($calendarSnapshot)->where('is_workday', true)->count();
        $periodHolidays = collect($calendarSnapshot)->whereNotNull('holiday')->count();

        return [
            'alternatives' => $alternatives,
            'calendar_snapshot' => $calendarSnapshot,
            'period_workdays' => $periodWorkdays,
            'period_holidays' => $periodHolidays,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $alternatives
     * @param  array<string, float>  $weights
     * @return array<int, array<string, mixed>>
     */
    public function score(array $alternatives, array $weights): array
    {
        foreach (AhpCalculationService::CRITERIA as $criterion) {
            if (! array_key_exists($criterion, $weights)) {
                throw new InvalidArgumentException('Bobot seluruh kriteria wajib tersedia.');
            }
        }

        $rankedAlternatives = array_values(array_filter(
            $alternatives,
            fn (array $alternative): bool => $alternative['status'] === 'ranked',
        ));

        if ($rankedAlternatives === []) {
            return $alternatives;
        }

        $maximumValues = [];

        foreach (AhpCalculationService::CRITERIA as $criterion) {
            $maximumValues[$criterion] = max(array_map(
                fn (array $alternative): float => (float) $alternative['raw_criteria'][$criterion],
                $rankedAlternatives,
            ));
        }

        foreach ($alternatives as &$alternative) {
            if ($alternative['status'] !== 'ranked') {
                $alternative['normalized_values'] = null;
                $alternative['weighted_contributions'] = null;
                $alternative['final_score'] = null;

                continue;
            }

            $normalizedValues = [];
            $weightedContributions = [];

            foreach (AhpCalculationService::CRITERIA as $criterion) {
                $value = (float) $alternative['raw_criteria'][$criterion];
                $maximum = $maximumValues[$criterion];

                $normalized = $maximum === 0.0
                    ? 1.0
                    : (in_array($criterion, self::BENEFIT_CRITERIA, true)
                        ? $value / $maximum
                        : 1 - ($value / $maximum));

                $normalized = max(0.0, min(1.0, $normalized));
                $normalizedValues[$criterion] = $normalized;
                $weightedContributions[$criterion] = $weights[$criterion] * $normalized;
            }

            $alternative['normalized_values'] = $normalizedValues;
            $alternative['weighted_contributions'] = $weightedContributions;
            $alternative['final_score'] = array_sum($weightedContributions) * 100;
        }
        unset($alternative);

        return $alternatives;
    }

    /** @return Collection<int, object> */
    private function attendanceMetrics(string $periodStart, string $periodEnd): Collection
    {
        return Attendance::query()
            ->join('employee_profiles', 'employee_profiles.user_id', '=', 'attendances.user_id')
            ->join('users', 'users.id', '=', 'attendances.user_id')
            ->where('users.role', UserRole::Employee->value)
            ->whereBetween('attendances.attendance_date', [$periodStart, $periodEnd])
            ->where(function ($query): void {
                $query->whereNull('employee_profiles.hire_date')
                    ->orWhereColumn('attendances.attendance_date', '>=', 'employee_profiles.hire_date');
            })
            ->select('attendances.user_id')
            ->selectRaw('COUNT(*) as attendance_count')
            ->selectRaw('SUM(CASE WHEN attendances.attendance_type = ? THEN 1 ELSE 0 END) as hadir_count', [AttendanceType::Hadir->value])
            ->selectRaw('SUM(CASE WHEN attendances.attendance_type = ? THEN 1 ELSE 0 END) as on_site_count', [AttendanceType::OnSite->value])
            ->selectRaw('SUM(CASE WHEN attendances.attendance_type = ? THEN 1 ELSE 0 END) as sakit_count', [AttendanceType::Sakit->value])
            ->selectRaw('SUM(CASE WHEN attendances.is_late = 1 AND attendances.attendance_type != ? THEN 1 ELSE 0 END) as late_events', [AttendanceType::Sakit->value])
            ->selectRaw('SUM(CASE WHEN attendances.is_late = 1 AND attendances.attendance_type != ? THEN attendances.late_minutes ELSE 0 END) as late_minutes', [AttendanceType::Sakit->value])
            ->groupBy('attendances.user_id')
            ->get()
            ->keyBy('user_id');
    }
}
