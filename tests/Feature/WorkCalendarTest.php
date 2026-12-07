<?php

namespace Tests\Feature;

use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\CompanyHoliday;
use App\Models\CompanyHolidayAuditLog;
use App\Models\CompanySetting;
use App\Models\CompanyWorkSchedule;
use App\Models\User;
use App\Services\WorkCalendarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WorkCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_provisions_the_initial_company_defaults(): void
    {
        $schedule = CompanyWorkSchedule::query()->firstOrFail();

        $this->assertSame([1, 2, 3, 4, 5], $schedule->work_days);
        $this->assertSame('ITCOMM', CompanySetting::getValue('company_name'));
        $this->assertSame('08:30', CompanySetting::getValue('attendance_check_in_time'));
    }

    public function test_default_schedule_uses_monday_through_friday_with_iso_weekdays(): void
    {
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);
        $calendar = app(WorkCalendarService::class);

        $this->assertSame([1, 2, 3, 4, 5], $calendar->scheduleForDate('2026-12-07')['work_days']);
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $workDate) {
            $this->assertTrue($calendar->dayInfo($workDate)['is_workday']);
        }
        $this->assertFalse($calendar->dayInfo('2026-12-05')['is_workday']);
        $this->assertFalse($calendar->dayInfo('2026-12-06')['is_workday']);
    }

    public function test_administrator_can_create_a_future_schedule_version_without_rewriting_history(): void
    {
        $admin = $this->administrator();
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);
        $attendance = $this->attendance($this->employee(), '2026-12-03', true, 15);

        $this->actingAs($admin)->post(route('admin.work-schedules.store'), [
            'effective_from' => '2027-01-01',
            'work_days' => ['1', '2', '3', '4', '5', '6'],
        ])->assertRedirect(route('admin.work-schedules.index'));

        $this->assertSame([1, 2, 3, 4, 5], app(WorkCalendarService::class)->scheduleForDate('2026-12-31')['work_days']);
        $this->assertSame([1, 2, 3, 4, 5, 6], app(WorkCalendarService::class)->scheduleForDate('2027-01-01')['work_days']);
        $this->assertTrue($attendance->fresh()->is_late);
        $this->assertSame(15, $attendance->fresh()->late_minutes);
        $this->assertDatabaseHas('company_work_schedules', ['effective_from' => '2027-01-01 00:00:00', 'created_by_user_id' => $admin->id]);
    }

    public function test_administrator_cannot_create_a_retroactive_schedule_version(): void
    {
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);

        $this->actingAs($this->administrator())->post(route('admin.work-schedules.store'), [
            'effective_from' => '2026-11-01',
            'work_days' => ['1', '2', '3'],
        ])->assertSessionHasErrors('effective_from');
    }

    public function test_administrator_can_open_schedule_and_holiday_management_pages(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('admin.work-schedules.index'))->assertOk()->assertSee('Senin')->assertSee('Jumat');
        $this->actingAs($admin)->get(route('admin.company-holidays.index'))->assertOk()->assertSee('Manajemen hari libur');
        $this->actingAs($admin)->get(route('admin.company-holidays.create'))->assertOk()->assertSee('Tambah hari libur');
    }

    public function test_administrator_can_create_edit_and_delete_company_holidays(): void
    {
        $admin = $this->administrator();
        $payload = [
            'holiday_date' => '2026-12-25',
            'name' => 'Libur Perusahaan',
            'type' => 'company',
            'description' => 'Penutupan kantor',
            'reason' => 'Penutupan kantor akhir tahun',
        ];

        $this->actingAs($admin)->post(route('admin.company-holidays.store'), $payload)
            ->assertRedirect(route('admin.company-holidays.index'));
        $holiday = CompanyHoliday::query()->firstOrFail();
        $this->assertSame($admin->id, $holiday->created_by_user_id);

        $this->actingAs($admin)->put(route('admin.company-holidays.update', $holiday), [
            ...$payload,
            'name' => 'Libur Akhir Tahun',
            'reason' => 'Perubahan jadwal operasional',
        ])->assertRedirect(route('admin.company-holidays.index'));
        $this->assertDatabaseHas('company_holidays', ['id' => $holiday->id, 'name' => 'Libur Akhir Tahun']);

        $this->actingAs($admin)->delete(route('admin.company-holidays.destroy', $holiday), [
            'reason' => 'Duplikasi kalender dihapus',
        ])
            ->assertRedirect(route('admin.company-holidays.index'));
        $this->assertDatabaseMissing('company_holidays', ['id' => $holiday->id]);
        $this->assertSame(3, CompanyHolidayAuditLog::query()->count());
        $createAudit = CompanyHolidayAuditLog::query()->where('action', 'created')->firstOrFail();
        $updateAudit = CompanyHolidayAuditLog::query()->where('action', 'updated')->firstOrFail();
        $deleteAudit = CompanyHolidayAuditLog::query()->where('action', 'deleted')->firstOrFail();
        $this->assertSame($admin->id, $deleteAudit->administrator_user_id);
        $this->assertNull($deleteAudit->company_holiday_id);
        $this->assertSame('2026-12-25', $deleteAudit->holiday_date->toDateString());
        $this->assertSame('Libur Akhir Tahun', $deleteAudit->before_data['name']);
        $this->assertSame('Penutupan kantor akhir tahun', $createAudit->reason);
        $this->assertSame('Libur Perusahaan', $updateAudit->before_data['name']);
        $this->assertSame('Libur Akhir Tahun', $updateAudit->after_data['name']);

        $this->actingAs($admin)->get(route('admin.company-holidays.index'))
            ->assertOk()->assertSee('Riwayat perubahan kalender')->assertSee('Duplikasi kalender dihapus');
    }

    public function test_holiday_creation_and_deletion_require_an_audit_reason(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post(route('admin.company-holidays.store'), [
            'holiday_date' => '2026-12-26',
            'name' => 'Libur Tanpa Alasan',
            'type' => 'company',
        ])->assertSessionHasErrors('reason');

        $holiday = CompanyHoliday::factory()->create(['created_by_user_id' => $admin->id]);
        $this->actingAs($admin)->delete(route('admin.company-holidays.destroy', $holiday))
            ->assertSessionHasErrors('reason');

        $this->assertModelExists($holiday);
        $this->assertSame(0, CompanyHolidayAuditLog::query()->count());
    }

    public function test_duplicate_company_holiday_date_is_rejected(): void
    {
        $admin = $this->administrator();
        CompanyHoliday::factory()->create(['holiday_date' => '2026-12-25', 'created_by_user_id' => $admin->id]);

        $this->actingAs($admin)->post(route('admin.company-holidays.store'), [
            'holiday_date' => '2026-12-25',
            'name' => 'Duplikat',
            'type' => 'national',
            'reason' => 'Uji tanggal duplikat',
        ])->assertSessionHasErrors('holiday_date');
    }

    public function test_employee_cannot_manage_schedule_or_company_holidays(): void
    {
        $employee = $this->employee();

        $this->actingAs($employee)->get(route('admin.work-schedules.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('admin.work-schedules.store'), [])->assertForbidden();
        $this->actingAs($employee)->get(route('admin.company-holidays.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('admin.company-holidays.store'), [])->assertForbidden();
    }

    public function test_calendar_shows_workday_holiday_and_pending_status_without_alpa(): void
    {
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);
        $admin = $this->administrator();
        CompanyHoliday::factory()->create([
            'holiday_date' => '2026-12-25',
            'name' => 'Hari Libur Tes',
            'type' => 'national',
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->get(route('admin.work-calendar', ['month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Belum Presensi')
            ->assertSee('Hari Libur Tes')
            ->assertSee('Akhir pekan')
            ->assertDontSee('Alpa');
    }

    public function test_employee_calendar_only_displays_their_own_attendance(): void
    {
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);
        $employee = $this->employee();
        $otherEmployee = $this->employee();
        $this->attendance($employee, '2026-12-07');
        $this->attendance($otherEmployee, '2026-12-08');

        $this->actingAs($employee)->get(route('employee.work-calendar', ['month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Hadir')
            ->assertDontSee('On-Site');
    }

    public function test_employee_cannot_record_attendance_on_weekend_or_company_holiday(): void
    {
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);
        $employee = $this->employee();
        CompanyHoliday::factory()->create([
            'holiday_date' => '2026-12-25',
            'name' => 'Libur Tes',
            'created_by_user_id' => $this->administrator()->id,
        ]);

        $this->travelTo(Carbon::parse('2026-12-05 09:00:00', 'Asia/Jakarta'));
        $this->actingAs($employee)->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::Hadir->value])
            ->assertSessionHasErrors('attendance_type');
        $this->assertDatabaseMissing('attendances', ['user_id' => $employee->id, 'attendance_date' => '2026-12-05']);

        $this->travelTo(Carbon::parse('2026-12-25 09:00:00', 'Asia/Jakarta'));
        $this->actingAs($employee)->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::Hadir->value])
            ->assertSessionHasErrors('attendance_type');
        $this->assertDatabaseMissing('attendances', ['user_id' => $employee->id, 'attendance_date' => '2026-12-25']);
    }

    public function test_admin_correction_on_non_workday_does_not_apply_regular_lateness(): void
    {
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);
        $admin = $this->administrator();
        $employee = $this->employee();
        $attendance = $this->attendance($employee, '2026-12-05');

        $this->actingAs($admin)->put(route('admin.attendances.update', $attendance), [
            'user_id' => $employee->id,
            'attendance_date' => '2026-12-05',
            'attendance_type' => AttendanceType::Hadir->value,
            'check_in_time' => '09:30',
            'reason' => 'Koreksi presensi akhir pekan',
        ])->assertRedirect(route('admin.attendances.show', $attendance));

        $this->assertFalse($attendance->fresh()->is_late);
        $this->assertSame(0, $attendance->fresh()->late_minutes);
        $this->assertDatabaseHas('attendance_audit_logs', ['attendance_id' => $attendance->id]);
    }

    public function test_dashboard_counts_workdays_and_does_not_count_unrecorded_on_holiday_as_absence(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 09:00:00', 'Asia/Jakarta'));
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);
        CompanyHoliday::factory()->create([
            'holiday_date' => '2026-12-25',
            'name' => 'Hari Libur Dashboard',
            'created_by_user_id' => $this->administrator()->id,
        ]);

        $response = $this->actingAs($this->administrator())->get(route('admin.dashboard'));
        $response->assertOk()->assertSee('Hari Libur Dashboard')->assertSee('Hari kerja bulan ini');
        $response->assertViewHas('attendanceStats', fn (array $stats): bool => $stats['not_recorded'] === 0);
        $response->assertViewHas('monthWorkSummary', fn (array $summary): bool => $summary['workdays'] === 22 && $summary['non_workdays'] === 9);
    }

    public function test_employee_dashboard_shows_non_workday_and_calendar(): void
    {
        $this->travelTo(Carbon::parse('2026-12-06 09:00:00', 'Asia/Jakarta'));
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);

        $this->actingAs($this->employee())->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Hari non-kerja')
            ->assertSee('Kalender pribadi bulan ini')
            ->assertDontSee('Alpa');
    }

    public function test_report_shows_workday_classification_and_period_summary(): void
    {
        $this->replaceSchedule('2026-01-01', [1, 2, 3, 4, 5]);
        $employee = $this->employee();
        $this->attendance($employee, '2026-12-07');
        CompanyHoliday::factory()->create([
            'holiday_date' => '2026-12-25',
            'name' => 'Libur Laporan',
            'created_by_user_id' => $this->administrator()->id,
        ]);

        $this->actingAs($this->administrator())->get(route('admin.reports.attendances.index', ['month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Status kalender')
            ->assertSee('Hari kerja pada periode')
            ->assertViewHas('workSummary', fn (array $summary): bool => $summary['workdays'] === 22 && $summary['holidays'] === 1 && $summary['weekends'] === 8);
    }

    public function test_changing_check_in_time_preserves_historical_attendance_values(): void
    {
        $admin = $this->administrator();
        $attendance = $this->attendance($this->employee(), '2026-12-03', true, 15);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'company_name' => 'ITCOMM',
            'attendance_check_in_time' => '09:00',
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertTrue($attendance->fresh()->is_late);
        $this->assertSame(15, $attendance->fresh()->late_minutes);
    }

    private function replaceSchedule(string $effectiveFrom, array $workDays): CompanyWorkSchedule
    {
        CompanyWorkSchedule::query()->delete();

        return CompanyWorkSchedule::query()->create([
            'effective_from' => $effectiveFrom,
            'work_days' => $workDays,
            'created_by_user_id' => null,
        ]);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => UserRole::Administrator->value]);
    }

    private function employee(): User
    {
        return User::factory()->create(['role' => UserRole::Employee->value]);
    }

    private function attendance(User $employee, string $date, bool $isLate = false, int $lateMinutes = 0): Attendance
    {
        $checkInAt = Carbon::parse($date.' 08:45:00', 'Asia/Jakarta');

        return Attendance::query()->create([
            'user_id' => $employee->id,
            'attendance_date' => $date,
            'attendance_type' => AttendanceType::Hadir,
            'check_in_at' => $checkInAt,
            'recorded_at' => $checkInAt,
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'recorded_by_user_id' => $employee->id,
        ]);
    }
}
