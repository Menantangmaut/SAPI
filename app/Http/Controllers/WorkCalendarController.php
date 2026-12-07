<?php

namespace App\Http\Controllers;

use App\Services\MonthlyAttendanceSummaryService;
use App\Services\WorkCalendarService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkCalendarController extends Controller
{
    public function administrator(Request $request, WorkCalendarService $calendar, MonthlyAttendanceSummaryService $summaries): View
    {
        [$year, $month] = $this->validatedPeriod($request);

        return view('calendar.index', [
            'calendar' => $calendar->month($year, $month),
            'year' => $year,
            'month' => $month,
            'isEmployeeCalendar' => false,
            'historicalSummaryCount' => $summaries->historicalCount($year, $month),
        ]);
    }

    public function employee(Request $request, WorkCalendarService $calendar, MonthlyAttendanceSummaryService $summaries): View
    {
        [$year, $month] = $this->validatedPeriod($request);
        $employee = $request->user();

        return view('calendar.index', [
            'calendar' => $calendar->month($year, $month, $employee),
            'year' => $year,
            'month' => $month,
            'isEmployeeCalendar' => true,
            'historicalSummaryCount' => $summaries->historicalCount($year, $month, $employee),
        ]);
    }

    /** @return array{0: int, 1: int} */
    private function validatedPeriod(Request $request): array
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ], [
            'year.between' => 'Tahun tidak valid.',
            'month.between' => 'Bulan harus antara 1 dan 12.',
        ]);
        $today = now(config('app.timezone'));

        return [(int) ($validated['year'] ?? $today->year), (int) ($validated['month'] ?? $today->month)];
    }
}
