<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\CompanySetting;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use App\Services\MonthlyAttendanceSummaryService;
use App\Services\WorkCalendarService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function administrator(Request $request, WorkCalendarService $calendar, MonthlyAttendanceSummaryService $summaries): View
    {
        $historicalPeriods = $summaries->availablePeriods();
        $fallbackPeriod = $historicalPeriods->first() ?? [
            'month' => now(config('app.timezone'))->month,
            'year' => now(config('app.timezone'))->year,
        ];
        $historicalFilters = $request->validate([
            'historical_month' => ['nullable', 'integer', 'between:1,12'],
            'historical_year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
        $historicalMonth = (int) ($historicalFilters['historical_month'] ?? $fallbackPeriod['month']);
        $historicalYear = (int) ($historicalFilters['historical_year'] ?? $fallbackPeriod['year']);
        $today = now(config('app.timezone'))->locale('id');
        $attendanceDate = $today->toDateString();
        $todayAttendances = Attendance::query()->whereDate('attendance_date', $attendanceDate);
        $activeAttendances = (clone $todayAttendances)->whereHas('user', fn (Builder $query) => $query->where('is_active', true));
        $attendanceCounts = (clone $activeAttendances)
            ->selectRaw('attendance_type, COUNT(*) as total')
            ->groupBy('attendance_type')
            ->pluck('total', 'attendance_type');
        $activeEmployeeCount = User::query()
            ->where('role', UserRole::Employee->value)
            ->where('is_active', true)
            ->count();
        $employeeQuery = User::query()->where('role', UserRole::Employee->value);
        $totalEmployeeCount = (clone $employeeQuery)->count();
        $inactiveEmployeeCount = (clone $employeeQuery)->where('is_active', false)->whereNotNull('activated_at')->count();
        $pendingActivationCount = (clone $employeeQuery)->where('is_active', false)->whereNull('activated_at')->count();
        $recordedEmployeeCount = (clone $activeAttendances)->count();
        $todayWorkday = $calendar->dayInfo($attendanceDate);
        $monthCalendar = $calendar->month($today->year, $today->month);

        return view('dashboard.administrator', [
            'employeeCount' => User::query()->where('role', UserRole::Employee->value)->count(),
            'totalEmployeeCount' => $totalEmployeeCount,
            'activeEmployeeCount' => $activeEmployeeCount,
            'inactiveEmployeeCount' => $inactiveEmployeeCount,
            'pendingActivationCount' => $pendingActivationCount,
            'employeesWithHistoricalData' => (clone $employeeQuery)->whereHas('monthlyAttendanceSummaries')->count(),
            'historicalRowCount' => MonthlyAttendanceSummary::query()->count(),
            'historicalPeriodCount' => $historicalPeriods->count(),
            'attendanceStats' => [
                'recorded' => min($recordedEmployeeCount, $activeEmployeeCount),
                'hadir' => (int) ($attendanceCounts[AttendanceType::Hadir->value] ?? 0),
                'on_site' => (int) ($attendanceCounts[AttendanceType::OnSite->value] ?? 0),
                'sakit' => (int) ($attendanceCounts[AttendanceType::Sakit->value] ?? 0),
                'late' => (clone $activeAttendances)->where('is_late', true)->count(),
                'not_recorded' => $todayWorkday['is_workday'] ? max(0, $activeEmployeeCount - $recordedEmployeeCount) : 0,
            ],
            'recentAttendances' => (clone $todayAttendances)
                ->with(['user.employeeProfile'])
                ->latest('created_at')
                ->limit(8)
                ->get(),
            'today' => $today,
            'cutoffTime' => CompanySetting::getValue('attendance_check_in_time', '08:30'),
            'companyName' => CompanySetting::getValue('company_name', config('app.name', 'SAPI')),
            'todayWorkday' => $todayWorkday,
            'monthWorkSummary' => ['workdays' => $monthCalendar['workdays'], 'non_workdays' => $monthCalendar['non_workdays']],
            'historicalPeriod' => ['month' => $historicalMonth, 'year' => $historicalYear],
            'historicalPeriods' => $historicalPeriods,
            'historicalSummary' => $summaries->periodStatistics($historicalYear, $historicalMonth),
        ]);
    }

    public function employee(WorkCalendarService $calendar, MonthlyAttendanceSummaryService $summaries): View
    {
        $employee = auth()->user();
        Gate::authorize('view', $employee);
        $today = now(config('app.timezone'))->locale('id');
        $attendance = Attendance::query()
            ->where('user_id', $employee->id)
            ->whereDate('attendance_date', $today->toDateString())
            ->first();
        $monthSummary = Attendance::query()
            ->where('user_id', $employee->id)
            ->whereYear('attendance_date', $today->year)
            ->whereMonth('attendance_date', $today->month)
            ->selectRaw('COUNT(*) as total, COUNT(CASE WHEN is_late = ? THEN 1 END) as late_count', [true])
            ->first();
        if ($attendance !== null) {
            Gate::authorize('view', $attendance);
        }
        $historicalSummaries = $summaries->employeeHistory($employee);

        foreach ($historicalSummaries as $historicalSummary) {
            Gate::authorize('view', $historicalSummary);
        }

        return view('dashboard.employee', [
            'employee' => $employee->load('employeeProfile.department'),
            'attendance' => $attendance,
            'monthSummary' => $monthSummary,
            'today' => $today,
            'cutoffTime' => CompanySetting::getValue('attendance_check_in_time', '08:30'),
            'todayWorkday' => $calendar->dayInfo($today->toDateString(), $employee),
            'workCalendar' => $calendar->month($today->year, $today->month, $employee),
            'historicalSummaries' => $historicalSummaries,
        ]);
    }
}
