<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\User;
use App\Services\WorkCalendarService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'date'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'attendance_type' => ['nullable', Rule::in(array_map(fn (AttendanceType $type): string => $type->value, AttendanceType::cases()))],
            'lateness' => ['nullable', Rule::in(['late', 'ontime'])],
        ], [
            'date.date' => 'Tanggal tidak valid.',
            'month.between' => 'Bulan harus antara 1 dan 12.',
            'year.between' => 'Tahun tidak valid.',
            'department_id.exists' => 'Divisi tidak ditemukan.',
            'attendance_type.in' => 'Kategori presensi tidak valid.',
        ]);

        $attendanceQuery = Attendance::query()
            ->with(['user.employeeProfile.department'])
            ->when($validated['search'] ?? null, function (Builder $query, string $search): void {
                $query->whereHas('user', function (Builder $userQuery) use ($search): void {
                    $userQuery->where(function (Builder $nameQuery) use ($search): void {
                        $nameQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhereHas('employeeProfile', fn (Builder $profileQuery) => $profileQuery->where('employee_number', 'like', "%{$search}%"));
                    });
                });
            })
            ->when($validated['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('attendance_date', $date))
            ->when($validated['month'] ?? null, fn (Builder $query, int $month) => $query->whereMonth('attendance_date', $month))
            ->when($validated['year'] ?? null, fn (Builder $query, int $year) => $query->whereYear('attendance_date', $year))
            ->when($validated['department_id'] ?? null, fn (Builder $query, int $departmentId) => $query->whereHas(
                'user.employeeProfile', fn (Builder $profileQuery) => $profileQuery->where('department_id', $departmentId),
            ))
            ->when($validated['attendance_type'] ?? null, fn (Builder $query, string $type) => $query->where('attendance_type', $type))
            ->when(($validated['lateness'] ?? null) === 'late', fn (Builder $query) => $query->where('is_late', true))
            ->when(($validated['lateness'] ?? null) === 'ontime', fn (Builder $query) => $query->where('is_late', false))
            ->latest('attendance_date')
            ->latest('check_in_at');

        return view('admin.attendance.index', [
            'attendances' => $attendanceQuery->paginate(15)->withQueryString(),
            'departments' => Department::query()->orderBy('name')->get(),
            'attendanceTypes' => AttendanceType::cases(),
        ]);
    }

    public function show(Attendance $attendance): View
    {
        return view('admin.attendance.show', [
            'attendance' => $attendance->load(['user.employeeProfile.department', 'recordedBy', 'auditLogs.administrator']),
        ]);
    }

    public function edit(Attendance $attendance): View
    {
        return view('admin.attendance.edit', [
            'attendance' => $attendance->load('user'),
            'employees' => User::query()->where('role', UserRole::Employee->value)->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function update(Request $request, Attendance $attendance, WorkCalendarService $calendar): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', UserRole::Employee->value),
            ],
            'attendance_date' => ['required', 'date'],
            'attendance_type' => ['required', Rule::in(array_map(fn (AttendanceType $type): string => $type->value, AttendanceType::cases()))],
            'check_in_time' => ['nullable', 'date_format:H:i', 'required_unless:attendance_type,'.AttendanceType::Sakit->value],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'user_id.required' => 'Pegawai wajib dipilih.',
            'user_id.exists' => 'Pegawai tidak valid.',
            'attendance_date.required' => 'Tanggal presensi wajib diisi.',
            'attendance_type.required' => 'Kategori presensi wajib dipilih.',
            'attendance_type.in' => 'Kategori presensi tidak valid.',
            'check_in_time.required_unless' => 'Waktu check-in wajib diisi untuk kategori ini.',
            'check_in_time.date_format' => 'Format waktu harus jam dan menit, misalnya 08:30.',
            'reason.required' => 'Alasan koreksi wajib diisi.',
            'reason.min' => 'Alasan koreksi minimal 10 karakter.',
            'reason.max' => 'Alasan koreksi maksimal 1.000 karakter.',
        ]);

        $date = Carbon::parse($validated['attendance_date'], config('app.timezone'))->toDateString();
        $type = AttendanceType::from($validated['attendance_type']);
        $checkInAt = $type === AttendanceType::Sakit
            ? null
            : Carbon::createFromFormat('Y-m-d H:i', $date.' '.$validated['check_in_time'], config('app.timezone'));
        $lateMinutes = $checkInAt === null || ! $calendar->dayInfo($date)['is_workday'] ? 0 : Attendance::lateMinutesFor(
            $checkInAt,
            $date,
            CompanySetting::getValue('attendance_check_in_time', '08:30'),
        );
        $beforeData = null;

        try {
            DB::transaction(function () use ($attendance, $validated, $date, $type, $checkInAt, $lateMinutes, $request, &$beforeData): void {
                $lockedAttendance = Attendance::query()->whereKey($attendance->id)->lockForUpdate()->firstOrFail();
                $duplicateExists = Attendance::query()
                    ->where('user_id', $validated['user_id'])
                    ->whereDate('attendance_date', $date)
                    ->whereKeyNot($lockedAttendance->id)
                    ->exists();

                if ($duplicateExists) {
                    throw ValidationException::withMessages([
                        'attendance_date' => 'Pegawai tersebut sudah memiliki presensi pada tanggal itu.',
                    ]);
                }

                $beforeData = $this->snapshot($lockedAttendance);
                $lockedAttendance->update([
                    'user_id' => $validated['user_id'],
                    'attendance_date' => $date,
                    'attendance_type' => $type,
                    'check_in_at' => $checkInAt,
                    'is_late' => $lateMinutes > 0,
                    'late_minutes' => $lateMinutes,
                    'notes' => $validated['notes'] ?? null,
                ]);

                $lockedAttendance->auditLogs()->create([
                    'admin_user_id' => $request->user()->id,
                    'before_data' => $beforeData,
                    'after_data' => $this->snapshot($lockedAttendance->fresh()),
                    'reason' => $validated['reason'],
                ]);
            });
        } catch (Throwable $exception) {
            $duplicateExists = Attendance::query()
                ->where('user_id', $validated['user_id'])
                ->whereDate('attendance_date', $date)
                ->whereKeyNot($attendance->id)
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'attendance_date' => 'Pegawai tersebut sudah memiliki presensi pada tanggal itu.',
                ]);
            }

            throw $exception;
        }

        return redirect()->route('admin.attendances.show', $attendance)->with('status', 'Koreksi presensi berhasil disimpan dan diaudit.');
    }

    private function snapshot(Attendance $attendance): array
    {
        return [
            'user_id' => $attendance->user_id,
            'recorded_by_user_id' => $attendance->recorded_by_user_id,
            'attendance_date' => $attendance->attendance_date->toDateString(),
            'attendance_type' => $attendance->attendance_type->value,
            'check_in_at' => $attendance->check_in_at?->toIso8601String(),
            'recorded_at' => $attendance->recorded_at->toIso8601String(),
            'is_late' => $attendance->is_late,
            'late_minutes' => $attendance->late_minutes,
            'notes' => $attendance->notes,
        ];
    }
}
