<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\CompanyHoliday;
use App\Models\CompanyWorkSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class WorkCalendarService
{
    /** @return array<string, array{is_workday: bool, is_weekend: bool, holiday: ?CompanyHoliday, effective_from: ?string, work_days: array<int, int>}> */
    public function dayStatuses(array $dates): array
    {
        $dates = collect($dates)
            ->map(fn (mixed $date): string => CarbonImmutable::parse(
                $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (string) $date,
                config('app.timezone'),
            )->toDateString())
            ->unique()
            ->sort()
            ->values();

        if ($dates->isEmpty()) {
            return [];
        }

        $schedules = CompanyWorkSchedule::query()
            ->whereDate('effective_from', '<=', $dates->last())
            ->orderBy('effective_from')
            ->get();
        $holidays = CompanyHoliday::query()
            ->whereIn('holiday_date', $dates)
            ->get()
            ->keyBy(fn (CompanyHoliday $holiday): string => $holiday->holiday_date->toDateString());
        $scheduleIndex = 0;
        $effectiveSchedule = null;
        $statuses = [];

        foreach ($dates as $date) {
            $calendarDate = CarbonImmutable::parse($date, config('app.timezone'));

            while (isset($schedules[$scheduleIndex]) && $schedules[$scheduleIndex]->effective_from->toDateString() <= $date) {
                $effectiveSchedule = $schedules[$scheduleIndex];
                $scheduleIndex++;
            }

            $holiday = $holidays->get($date);
            $statuses[$date] = [
                'is_workday' => $holiday === null && in_array($calendarDate->dayOfWeekIso, $effectiveSchedule?->work_days ?? [1, 2, 3, 4, 5], true),
                'is_weekend' => $calendarDate->isWeekend(),
                'holiday' => $holiday,
                'effective_from' => $effectiveSchedule?->effective_from->toDateString(),
                'work_days' => $effectiveSchedule?->work_days ?? [1, 2, 3, 4, 5],
            ];
        }

        return $statuses;
    }

    /** @return array{date: CarbonImmutable, is_workday: bool, is_weekend: bool, holiday: ?CompanyHoliday, attendance_count: int, attendance: ?Attendance, status: string} */
    public function dayInfo(string $date, ?User $employee = null): array
    {
        $calendarDate = CarbonImmutable::parse($date, config('app.timezone'))->startOfDay();
        $schedule = $this->scheduleForDate($calendarDate);
        $holiday = CompanyHoliday::query()->whereDate('holiday_date', $date)->first();
        $attendanceQuery = Attendance::query()->whereDate('attendance_date', $date);

        if ($employee !== null) {
            $attendanceQuery->whereBelongsTo($employee);
        }

        $attendances = $attendanceQuery->get();
        $isWeekend = $calendarDate->isWeekend();
        $isWorkday = in_array($calendarDate->dayOfWeekIso, $schedule['work_days'], true) && $holiday === null;
        $status = $holiday !== null
            ? 'holiday'
            : ($attendances->isNotEmpty() ? 'attended' : (! $isWorkday ? 'non_workday' : 'pending'));

        return [
            'date' => $calendarDate,
            'is_workday' => $isWorkday,
            'is_weekend' => $isWeekend,
            'holiday' => $holiday,
            'attendance_count' => $attendances->count(),
            'attendance' => $employee !== null ? $attendances->first() : null,
            'status' => $status,
        ];
    }

    /** @return array{work_days: array<int>, effective_from: ?CarbonImmutable, schedule: ?CompanyWorkSchedule} */
    public function scheduleForDate(CarbonImmutable|string $date): array
    {
        $calendarDate = $date instanceof CarbonImmutable
            ? $date
            : CarbonImmutable::parse($date, config('app.timezone'));
        $schedule = CompanyWorkSchedule::query()
            ->whereDate('effective_from', '<=', $calendarDate->toDateString())
            ->latest('effective_from')
            ->first();

        return [
            'work_days' => $schedule?->work_days ?? [1, 2, 3, 4, 5],
            'effective_from' => $schedule?->effective_from?->toImmutable(),
            'schedule' => $schedule,
        ];
    }

    /** @return array{cells: array<int, array<string, mixed>|null>, days: Collection<int, array<string, mixed>>, workdays: int, holidays: int, weekends: int, non_workdays: int} */
    public function month(int $year, int $month, ?User $employee = null): array
    {
        $firstDay = CarbonImmutable::create($year, $month, 1, 0, 0, 0, config('app.timezone'));
        $lastDay = $firstDay->endOfMonth();
        $scheduleVersions = CompanyWorkSchedule::query()
            ->whereDate('effective_from', '<=', $lastDay->toDateString())
            ->orderBy('effective_from')
            ->get();
        $holidays = CompanyHoliday::query()
            ->whereBetween('holiday_date', [$firstDay->toDateString(), $lastDay->toDateString()])
            ->get()
            ->keyBy(fn (CompanyHoliday $holiday): string => $holiday->holiday_date->toDateString());
        $attendanceQuery = Attendance::query()
            ->whereBetween('attendance_date', [$firstDay->toDateString(), $lastDay->toDateString()]);

        if ($employee !== null) {
            $attendanceQuery->whereBelongsTo($employee);
        }

        $attendanceByDate = $attendanceQuery->get()->groupBy(fn (Attendance $attendance): string => $attendance->attendance_date->toDateString());
        $days = collect();
        $workdayCount = 0;
        $weekendCount = 0;
        $nonWorkdayCount = 0;
        $scheduleIndex = 0;
        $effectiveSchedule = null;

        for ($day = $firstDay; $day <= $lastDay; $day = $day->addDay()) {
            while (isset($scheduleVersions[$scheduleIndex]) && $scheduleVersions[$scheduleIndex]->effective_from->toDateString() <= $day->toDateString()) {
                $effectiveSchedule = $scheduleVersions[$scheduleIndex];
                $scheduleIndex++;
            }

            $holiday = $holidays->get($day->toDateString());
            $isWeekend = $day->isWeekend();
            $workDays = $effectiveSchedule?->work_days ?? [1, 2, 3, 4, 5];
            $isWorkday = in_array($day->dayOfWeekIso, $workDays, true) && $holiday === null;
            $dayAttendances = $attendanceByDate->get($day->toDateString(), collect());
            $status = $holiday !== null
                ? 'holiday'
                : ($dayAttendances->isNotEmpty() ? 'attended' : (! $isWorkday ? 'non_workday' : 'pending'));

            if ($isWorkday) {
                $workdayCount++;
            }

            if ($isWeekend) {
                $weekendCount++;
            }

            if (! $isWorkday) {
                $nonWorkdayCount++;
            }

            $days->push([
                'date' => $day,
                'is_workday' => $isWorkday,
                'is_weekend' => $isWeekend,
                'holiday' => $holiday,
                'attendance_count' => $dayAttendances->count(),
                'attendance' => $employee !== null ? $dayAttendances->first() : null,
                'status' => $status,
            ]);
        }

        $leadingCells = array_fill(0, $firstDay->dayOfWeekIso - 1, null);
        $cells = [...$leadingCells, ...$days->all()];
        $cells = array_pad($cells, (int) (ceil(count($cells) / 7) * 7), null);

        return [
            'cells' => $cells,
            'days' => $days,
            'workdays' => $workdayCount,
            'holidays' => $holidays->count(),
            'weekends' => $weekendCount,
            'non_workdays' => $nonWorkdayCount,
        ];
    }

    /** @return array{workdays: int, holidays: int, weekends: int, non_workdays: int} */
    public function periodSummary(string $startDate, string $endDate): array
    {
        $start = CarbonImmutable::parse($startDate, config('app.timezone'))->startOfDay();
        $end = CarbonImmutable::parse($endDate, config('app.timezone'))->startOfDay();
        $schedules = CompanyWorkSchedule::query()
            ->whereDate('effective_from', '<=', $end->toDateString())
            ->orderBy('effective_from')
            ->get();
        $holidays = CompanyHoliday::query()
            ->whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->keyBy(fn (CompanyHoliday $holiday): string => $holiday->holiday_date->toDateString());
        $scheduleIndex = 0;
        $effectiveSchedule = null;
        $workdayCount = 0;
        $weekendCount = 0;
        $nonWorkdayCount = 0;

        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            while (isset($schedules[$scheduleIndex]) && $schedules[$scheduleIndex]->effective_from->toDateString() <= $day->toDateString()) {
                $effectiveSchedule = $schedules[$scheduleIndex];
                $scheduleIndex++;
            }

            if ($day->isWeekend()) {
                $weekendCount++;
            }

            $workDays = $effectiveSchedule?->work_days ?? [1, 2, 3, 4, 5];

            if ($holidays->has($day->toDateString()) || ! in_array($day->dayOfWeekIso, $workDays, true)) {
                $nonWorkdayCount++;

                continue;
            }

            $workdayCount++;
        }

        return ['workdays' => $workdayCount, 'holidays' => $holidays->count(), 'weekends' => $weekendCount, 'non_workdays' => $nonWorkdayCount];
    }
}
