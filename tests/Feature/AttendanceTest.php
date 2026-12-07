<?php

namespace Tests\Feature;

use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\AttendanceAuditLog;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_record_hadir_using_server_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:15:00', 'Asia/Jakarta'));
        $employee = $this->employee('Pegawai Hadir');

        $this->actingAs($employee)->post(route('employee.attendance.store'), [
            'attendance_type' => AttendanceType::Hadir->value,
            'attendance_date' => '2026-12-04',
            'check_in_at' => '2026-12-03 10:00:00',
            'check_in_time' => '10:00',
        ])->assertRedirect(route('employee.attendance.show'));

        $this->actingAs($employee)
            ->get(route('employee.attendance.show'))
            ->assertOk()
            ->assertSee('Presensi hari ini sudah tercatat')
            ->assertSee('08:15 WIB');

        $attendance = Attendance::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertSame('2026-12-03', $attendance->attendance_date->toDateString());
        $this->assertSame('2026-12-03 08:15:00', $attendance->check_in_at->format('Y-m-d H:i:s'));
        $this->assertSame($employee->id, $attendance->recorded_by_user_id);
        $this->assertFalse($attendance->is_late);
    }

    public function test_employee_can_record_on_site_attendance(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:20:00', 'Asia/Jakarta'));
        $employee = $this->employee('Pegawai On Site');

        $this->actingAs($employee)
            ->get(route('employee.attendance.show'))
            ->assertOk()
            ->assertSee('Pilih kategori presensi')
            ->assertSee('On-Site');

        $this->actingAs($employee)
            ->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::OnSite->value])
            ->assertRedirect(route('employee.attendance.show'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $employee->id,
            'attendance_type' => AttendanceType::OnSite->value,
            'is_late' => false,
        ]);
    }

    public function test_employee_can_record_sick_leave_without_a_check_in_time_or_lateness(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 09:45:00', 'Asia/Jakarta'));
        $employee = $this->employee('Pegawai Sakit');

        $this->actingAs($employee)
            ->post(route('employee.attendance.store'), [
                'attendance_type' => AttendanceType::Sakit->value,
                'check_in_at' => '2026-12-03 08:00:00',
            ])
            ->assertRedirect(route('employee.attendance.show'));

        $attendance = Attendance::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertNull($attendance->check_in_at);
        $this->assertFalse($attendance->is_late);
        $this->assertSame(0, $attendance->late_minutes);
        $this->assertSame('2026-12-03 09:45:00', $attendance->recorded_at->format('Y-m-d H:i:s'));
    }

    public function test_employee_cannot_record_attendance_twice_on_the_same_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:15:00', 'Asia/Jakarta'));
        $employee = $this->employee('Pegawai Duplikat');

        $this->actingAs($employee)->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::Hadir->value]);
        $this->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::OnSite->value])
            ->assertSessionHasErrors('attendance_type');

        $this->assertSame(1, Attendance::query()->where('user_id', $employee->id)->count());
    }

    public function test_attendance_before_the_standard_time_is_not_late(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:29:59', 'Asia/Jakarta'));
        $employee = $this->employee('Datang Sebelum');

        $this->actingAs($employee)->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::Hadir->value]);

        $attendance = Attendance::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertFalse($attendance->is_late);
        $this->assertSame(0, $attendance->late_minutes);
    }

    public function test_attendance_exactly_at_the_standard_time_is_not_late(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:30:00', 'Asia/Jakarta'));
        $employee = $this->employee('Datang Tepat');

        $this->actingAs($employee)->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::Hadir->value]);

        $attendance = Attendance::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertFalse($attendance->is_late);
        $this->assertSame(0, $attendance->late_minutes);
    }

    public function test_attendance_after_the_standard_time_is_late(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:31:00', 'Asia/Jakarta'));
        $employee = $this->employee('Datang Terlambat');

        $this->actingAs($employee)->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::Hadir->value]);

        $attendance = Attendance::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertTrue($attendance->is_late);
        $this->assertSame(1, $attendance->late_minutes);
    }

    public function test_employee_history_only_contains_the_signed_in_users_records(): void
    {
        $employee = $this->employee('Pemilik Riwayat');
        $otherEmployee = $this->employee('Bukan Pemilik');
        $this->attendance($employee, '2026-12-03', AttendanceType::Hadir);
        $this->attendance($otherEmployee, '2026-12-03', AttendanceType::Sakit);

        $this->actingAs($employee)
            ->get(route('employee.attendance.history', ['month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Pemilik Riwayat')
            ->assertDontSee('Bukan Pemilik');
    }

    public function test_employee_cannot_access_administrator_attendance_management(): void
    {
        $employee = $this->employee('Pegawai Biasa');

        $this->actingAs($employee)->get(route('admin.attendances.index'))->assertForbidden();
    }

    public function test_administrator_can_view_all_attendances(): void
    {
        $administrator = $this->administrator();
        $employeeOne = $this->employee('Pegawai Satu');
        $employeeTwo = $this->employee('Pegawai Dua');
        $this->attendance($employeeOne, '2026-12-03', AttendanceType::Hadir);
        $this->attendance($employeeTwo, '2026-12-03', AttendanceType::OnSite);

        $this->actingAs($administrator)
            ->get(route('admin.attendances.index'))
            ->assertOk()
            ->assertSee('Pegawai Satu')
            ->assertSee('Pegawai Dua');
    }

    public function test_administrator_can_filter_attendance_by_employee_department_date_category_and_lateness(): void
    {
        $administrator = $this->administrator();
        $matchingEmployee = $this->employee('Filter Cocok');
        $otherEmployee = $this->employee('Filter Tidak Cocok');
        $otherDepartment = Department::query()->create(['name' => 'Keuangan']);
        $otherEmployee->employeeProfile()->update(['department_id' => $otherDepartment->id]);
        $this->attendance($matchingEmployee, '2026-12-03', AttendanceType::OnSite, '08:45');
        $this->attendance($otherEmployee, '2026-12-03', AttendanceType::Hadir, '08:15');

        $this->actingAs($administrator)
            ->get(route('admin.attendances.index', [
                'search' => 'Filter Cocok',
                'date' => '2026-12-03',
                'month' => 12,
                'year' => 2026,
                'department_id' => $matchingEmployee->employeeProfile->department_id,
                'attendance_type' => AttendanceType::OnSite->value,
                'lateness' => 'late',
            ]))
            ->assertOk()
            ->assertSee('Filter Cocok')
            ->assertDontSee('Filter Tidak Cocok');
    }

    public function test_administrator_correction_records_before_and_after_values_and_reason(): void
    {
        $administrator = $this->administrator();
        $employee = $this->employee('Pegawai Koreksi');
        $attendance = $this->attendance($employee, '2026-12-03', AttendanceType::Hadir, '08:15');

        $this->actingAs($administrator)
            ->get(route('admin.attendances.edit', $attendance))
            ->assertOk()
            ->assertSee('Alasan koreksi');

        $this->actingAs($administrator)->put(route('admin.attendances.update', $attendance), [
            'user_id' => $employee->id,
            'attendance_date' => '2026-12-03',
            'attendance_type' => AttendanceType::OnSite->value,
            'check_in_time' => '08:45',
            'notes' => 'Perangkat kantor',
            'reason' => 'Verifikasi buku pencatatan kantor',
        ])->assertRedirect(route('admin.attendances.show', $attendance));

        $attendance->refresh();
        $audit = AttendanceAuditLog::query()->where('attendance_id', $attendance->id)->firstOrFail();
        $this->assertSame(AttendanceType::Hadir->value, $audit->before_data['attendance_type']);
        $this->assertSame(AttendanceType::OnSite->value, $audit->after_data['attendance_type']);
        $this->assertSame('Verifikasi buku pencatatan kantor', $audit->reason);
        $this->assertSame($administrator->id, $audit->admin_user_id);
        $this->assertTrue($attendance->is_late);
        $this->assertSame(15, $attendance->late_minutes);

        $this->actingAs($administrator)
            ->get(route('admin.attendances.show', $attendance))
            ->assertOk()
            ->assertSee('Verifikasi buku pencatatan kantor')
            ->assertSee('Sebelum')
            ->assertSee('Sesudah');
    }

    public function test_administrator_cannot_correct_attendance_without_reason(): void
    {
        $administrator = $this->administrator();
        $employee = $this->employee('Pegawai Tanpa Alasan');
        $attendance = $this->attendance($employee, '2026-12-03', AttendanceType::Hadir);

        $this->actingAs($administrator)
            ->put(route('admin.attendances.update', $attendance), [
                'user_id' => $employee->id,
                'attendance_date' => '2026-12-03',
                'attendance_type' => AttendanceType::Hadir->value,
                'check_in_time' => '08:00',
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, AttendanceAuditLog::query()->count());
    }

    public function test_deactivated_employee_cannot_record_attendance_and_existing_history_remains(): void
    {
        $administrator = $this->administrator();
        $employee = $this->employee('Pegawai Nonaktif');
        $attendance = $this->attendance($employee, '2026-12-03', AttendanceType::Hadir);

        $this->actingAs($administrator)->patch(route('admin.employees.status', $employee));
        $this->actingAs($employee)->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::Hadir->value])->assertForbidden();

        $this->assertDatabaseHas('attendances', ['id' => $attendance->id, 'user_id' => $employee->id]);
    }

    public function test_administrator_dashboard_counts_only_active_employees_and_their_attendances(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));
        $administrator = $this->administrator();
        $hadirEmployee = $this->employee('Dashboard Hadir');
        $onSiteEmployee = $this->employee('Dashboard On Site');
        $sickEmployee = $this->employee('Dashboard Sakit');
        $this->employee('Dashboard Kosong');
        $inactiveEmployee = $this->employee('Dashboard Nonaktif');
        $inactiveEmployee->update(['is_active' => false]);
        $this->attendance($hadirEmployee, '2026-12-03', AttendanceType::Hadir, '08:45');
        $this->attendance($onSiteEmployee, '2026-12-03', AttendanceType::OnSite, '08:15');
        $this->attendance($sickEmployee, '2026-12-03', AttendanceType::Sakit, null);
        $this->attendance($inactiveEmployee, '2026-12-03', AttendanceType::Hadir, '08:10');

        $response = $this->actingAs($administrator)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pegawai aktif')
            ->assertSee('4')
            ->assertSee('Belum presensi')
            ->assertSee('1');

        $response->assertViewHas('attendanceStats', fn (array $stats): bool => $stats === [
            'recorded' => 3,
            'hadir' => 1,
            'on_site' => 1,
            'sakit' => 1,
            'late' => 1,
            'not_recorded' => 1,
        ]);
    }

    public function test_employee_dashboard_shows_database_backed_attendance_status(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:40:00', 'Asia/Jakarta'));
        $employee = $this->employee('Pegawai Dashboard');
        $this->actingAs($employee)->post(route('employee.attendance.store'), [
            'attendance_type' => AttendanceType::Hadir->value,
        ])->assertRedirect(route('employee.attendance.show'));

        $this->assertTrue(Attendance::query()->where('user_id', $employee->id)->whereDate('attendance_date', '2026-12-03')->exists());

        $this->actingAs($employee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Hadir')
            ->assertSee('Terlambat 10 menit');
    }

    private function employee(string $name): User
    {
        $employee = User::factory()->create(['name' => $name, 'role' => UserRole::Employee->value]);
        $department = Department::query()->firstOrCreate(['name' => 'Operasional']);

        EmployeeProfile::query()->create([
            'user_id' => $employee->id,
            'employee_number' => 'EMP-'.$employee->id,
            'department_id' => $department->id,
            'employment_status' => 'tetap',
        ]);

        return $employee;
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => UserRole::Administrator->value]);
    }

    private function attendance(User $employee, string $date, AttendanceType $type, ?string $time = '08:15'): Attendance
    {
        $checkInAt = $time === null ? null : Carbon::parse($date.' '.$time, 'Asia/Jakarta');
        $lateMinutes = $checkInAt === null ? 0 : Attendance::lateMinutesFor($checkInAt, $date, '08:30');

        return Attendance::query()->create([
            'user_id' => $employee->id,
            'attendance_date' => $date,
            'attendance_type' => $type,
            'check_in_at' => $checkInAt,
            'recorded_at' => $checkInAt ?? Carbon::parse($date.' 09:00', 'Asia/Jakarta'),
            'is_late' => $lateMinutes > 0,
            'late_minutes' => $lateMinutes,
            'recorded_by_user_id' => $employee->id,
        ]);
    }
}
