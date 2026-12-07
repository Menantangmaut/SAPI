<?php

namespace App\Http\Controllers\Employee;

use App\Enums\AttendanceType;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\WorkCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AttendanceController extends Controller
{
    public function show(Request $request, WorkCalendarService $calendar): View
    {
        $today = now(config('app.timezone'))->locale('id');
        $attendance = Attendance::query()
            ->where('user_id', $request->user()->id)
            ->whereDate('attendance_date', $today->toDateString())
            ->first();

        if ($attendance !== null) {
            Gate::authorize('view', $attendance);
        }

        return view('employee.attendance.show', [
            'employee' => $request->user()->load('employeeProfile'),
            'attendance' => $attendance,
            'serverNow' => $today,
            'cutoffTime' => CompanySetting::getValue('attendance_check_in_time', '08:30'),
            'attendanceTypes' => AttendanceType::cases(),
            'workdayInfo' => $calendar->dayInfo($today->toDateString(), $request->user()),
        ]);
    }

    public function store(Request $request, WorkCalendarService $calendar): RedirectResponse
    {
        $validated = $request->validate([
            'attendance_type' => ['required', Rule::in(array_column(AttendanceType::cases(), 'value'))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'attendance_type.required' => 'Pilih kategori presensi.',
            'attendance_type.in' => 'Kategori presensi tidak valid.',
            'notes.max' => 'Keterangan maksimal 1.000 karakter.',
        ]);

        $employee = $request->user();
        $attendanceDate = null;

        try {
            $attendance = DB::transaction(function () use ($employee, $validated, $calendar, &$attendanceDate): Attendance {
                $lockedEmployee = User::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
                abort_unless($lockedEmployee->isActive(), 403);

                $serverNow = now(config('app.timezone'));
                $attendanceDate = $serverNow->toDateString();

                if (! $calendar->dayInfo($attendanceDate, $employee)['is_workday']) {
                    throw ValidationException::withMessages([
                        'attendance_type' => 'Presensi mandiri tidak tersedia karena hari ini bukan hari kerja atau termasuk hari libur.',
                    ]);
                }

                if (Attendance::query()->where('user_id', $employee->id)->whereDate('attendance_date', $attendanceDate)->exists()) {
                    throw ValidationException::withMessages([
                        'attendance_type' => 'Presensi hari ini sudah tercatat.',
                    ]);
                }

                $type = AttendanceType::from($validated['attendance_type']);
                $checkInAt = $type === AttendanceType::Sakit ? null : $serverNow;
                $lateMinutes = $checkInAt === null ? 0 : Attendance::lateMinutesFor(
                    $checkInAt,
                    $attendanceDate,
                    CompanySetting::getValue('attendance_check_in_time', '08:30'),
                );

                return Attendance::query()->create([
                    'user_id' => $employee->id,
                    'attendance_date' => $attendanceDate,
                    'attendance_type' => $type,
                    'check_in_at' => $checkInAt,
                    'recorded_at' => $serverNow,
                    'is_late' => $lateMinutes > 0,
                    'late_minutes' => $lateMinutes,
                    'notes' => $validated['notes'] ?? null,
                    'recorded_by_user_id' => $employee->id,
                ]);
            });
        } catch (Throwable $exception) {
            if ($attendanceDate !== null && Attendance::query()
                ->where('user_id', $employee->id)
                ->whereDate('attendance_date', $attendanceDate)
                ->exists()) {
                throw ValidationException::withMessages([
                    'attendance_type' => 'Presensi hari ini sudah tercatat.',
                ]);
            }

            throw $exception;
        }

        return redirect()->route('employee.attendance.show')->with('attendance_result', [
            'type' => $attendance->attendance_type->label(),
            'recorded_at' => $attendance->recorded_at->format('H:i'),
            'is_late' => $attendance->is_late,
            'late_minutes' => $attendance->late_minutes,
        ]);
    }

    public function history(Request $request): View
    {
        $currentDate = now(config('app.timezone'))->locale('id');
        $validated = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ], [
            'month.between' => 'Bulan harus antara 1 dan 12.',
            'year.between' => 'Tahun tidak valid.',
        ]);
        $month = (int) ($validated['month'] ?? $currentDate->month);
        $year = (int) ($validated['year'] ?? $currentDate->year);
        $attendanceQuery = Attendance::query()
            ->where('user_id', $request->user()->id)
            ->whereYear('attendance_date', $year)
            ->whereMonth('attendance_date', $month);
        $summary = (clone $attendanceQuery)
            ->selectRaw('COUNT(CASE WHEN attendance_type = ? THEN 1 END) as hadir_count', [AttendanceType::Hadir->value])
            ->selectRaw('COUNT(CASE WHEN attendance_type = ? THEN 1 END) as on_site_count', [AttendanceType::OnSite->value])
            ->selectRaw('COUNT(CASE WHEN attendance_type = ? THEN 1 END) as sakit_count', [AttendanceType::Sakit->value])
            ->selectRaw('COUNT(CASE WHEN is_late = ? THEN 1 END) as late_count', [true])
            ->first();

        $attendances = $attendanceQuery->latest('attendance_date')->paginate(15)->withQueryString();

        foreach ($attendances as $attendance) {
            Gate::authorize('view', $attendance);
        }

        return view('employee.attendance.history', [
            'attendances' => $attendances,
            'summary' => $summary,
            'month' => $month,
            'year' => $year,
            'years' => range(max(2000, $currentDate->year - 3), $currentDate->year + 1),
        ]);
    }
}
