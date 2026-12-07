<?php

namespace Tests\Feature;

use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SystemSettingsAndReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_view_settings_and_employee_is_forbidden(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertSee('08:30');
        $this->actingAs($this->employee('No Access'))->get(route('admin.settings.edit'))->assertForbidden();
    }

    public function test_administrator_can_change_cutoff_and_invalid_time_is_rejected(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'company_name' => 'ITCOMM',
            'attendance_check_in_time' => '09:00',
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('09:00', CompanySetting::getValue('attendance_check_in_time'));
        $this->assertSame('ITCOMM', CompanySetting::getValue('company_name'));
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'company_name' => 'ITCOMM',
            'attendance_check_in_time' => '25:90',
        ])->assertSessionHasErrors('attendance_check_in_time');
    }

    public function test_changed_cutoff_applies_to_new_attendance_without_changing_history(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:45:00', 'Asia/Jakarta'));
        $employee = $this->employee('Cutoff Test');
        $old = $this->attendance($employee, '2026-12-02', AttendanceType::Hadir, '08:45', true, 15);
        $admin = $this->administrator();

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'company_name' => 'SAPI',
            'attendance_check_in_time' => '09:00',
        ]);
        $this->actingAs($employee)->post(route('employee.attendance.store'), ['attendance_type' => AttendanceType::Hadir->value]);

        $this->assertTrue($old->fresh()->is_late);
        $this->assertSame(15, $old->fresh()->late_minutes);
        $new = Attendance::query()->where('user_id', $employee->id)->whereDate('attendance_date', '2026-12-03')->firstOrFail();
        $this->assertFalse($new->is_late);
        $this->assertSame(0, $new->late_minutes);
    }

    public function test_report_filtering_and_statistics_follow_database_records(): void
    {
        $admin = $this->administrator();
        $ops = Department::query()->create(['name' => 'Operasional']);
        $finance = Department::query()->create(['name' => 'Keuangan']);
        $employee = $this->employee('Laporan Satu', $ops);
        $other = $this->employee('Laporan Dua', $finance);
        $this->attendance($employee, '2026-12-03', AttendanceType::Hadir, '08:45', true, 15);
        $this->attendance($employee, '2026-12-04', AttendanceType::Sakit, null, false, 0);
        $this->attendance($other, '2026-11-03', AttendanceType::OnSite, '08:15', false, 0);

        $this->actingAs($admin)->get(route('admin.reports.attendances.index', [
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'month' => 12, 'year' => 2026,
            'search' => 'Laporan Satu', 'department_id' => $ops->id,
        ]))->assertOk()->assertSee('Laporan Satu')->assertDontSee('Laporan Dua')
            ->assertViewHas('summary', fn (array $summary): bool => $summary === [
                'hadir' => 1, 'on_site' => 0, 'sakit' => 1, 'late' => 1, 'late_minutes' => 15, 'employees' => 1,
            ]);

        $this->actingAs($admin)->get(route('admin.reports.attendances.index', ['attendance_type' => AttendanceType::OnSite->value]))
            ->assertOk()->assertSee('Laporan Dua')->assertDontSee('Laporan Satu');
        $this->actingAs($admin)->get(route('admin.reports.attendances.index', ['department_id' => $ops->id]))
            ->assertOk()->assertSee('Laporan Satu')->assertDontSee('Laporan Dua');
        $this->actingAs($admin)->get(route('admin.reports.attendances.index', ['lateness' => 'late']))
            ->assertOk()->assertSee('Laporan Satu')->assertDontSee('Laporan Dua');
    }

    public function test_month_filter_without_year_uses_the_same_default_year_for_rows_and_calendar_summary(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00', 'Asia/Jakarta'));
        $admin = $this->administrator();
        $currentYearEmployee = $this->employee('Tahun Berjalan');
        $previousYearEmployee = $this->employee('Tahun Sebelumnya');
        $this->attendance($currentYearEmployee, '2026-12-03', AttendanceType::Hadir, '08:30', false, 0);
        $this->attendance($previousYearEmployee, '2025-12-03', AttendanceType::Hadir, '08:30', false, 0);

        $this->actingAs($admin)
            ->get(route('admin.reports.attendances.index', ['month' => 12]))
            ->assertOk()
            ->assertViewHas('attendances', fn ($attendances): bool => $attendances->total() === 1
                && $attendances->getCollection()->first()->user_id === $currentYearEmployee->id)
            ->assertViewHas('summary', fn (array $summary): bool => $summary['hadir'] === 1)
            ->assertViewHas('workSummary', fn (array $summary): bool => $summary['workdays'] === 23);
    }

    public function test_administrator_can_upload_and_replace_company_logo_safely(): void
    {
        Storage::fake('public');
        $admin = $this->administrator();
        $firstLogo = UploadedFile::fake()->image('logo.png');

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'company_name' => 'ITCOMM',
            'attendance_check_in_time' => '08:30',
            'logo' => $firstLogo,
        ])->assertRedirect(route('admin.settings.edit'));
        $oldPath = CompanySetting::getValue('company_logo_path');
        Storage::disk('public')->assertExists($oldPath);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'company_name' => 'ITCOMM',
            'attendance_check_in_time' => '08:30',
            'logo' => UploadedFile::fake()->image('replacement.webp'),
        ])->assertRedirect(route('admin.settings.edit'));

        $newPath = CompanySetting::getValue('company_logo_path');
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'company_name' => 'ITCOMM',
            'attendance_check_in_time' => '08:30',
            'logo' => UploadedFile::fake()->create('malware.exe', 1, 'application/x-msdownload'),
        ])->assertSessionHasErrors('logo');
        $this->assertSame($newPath, CompanySetting::getValue('company_logo_path'));
    }

    public function test_csv_download_follows_filters_and_prevents_formula_injection(): void
    {
        $admin = $this->administrator();
        $employee = $this->employee('=2+2');
        $other = $this->employee('Tidak Masuk CSV');
        $this->attendance($employee, '2026-12-03', AttendanceType::Hadir, '08:45', true, 15);
        $this->attendance($other, '2026-11-03', AttendanceType::Hadir, '08:15', false, 0);

        $response = $this->actingAs($admin)->get(route('admin.reports.attendances.export', ['month' => 12, 'year' => 2026]));
        $response->assertOk()->assertDownload('laporan_presensi_2026-12.csv');
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=2+2", $csv);
        $this->assertStringNotContainsString('Tidak Masuk CSV', $csv);
        $this->actingAs($this->employee('Pegawai'))->get(route('admin.reports.attendances.export'))->assertForbidden();
    }

    public function test_admin_dashboard_includes_settings_and_employee_dashboard_uses_cutoff(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:00:00', 'Asia/Jakarta'));
        CompanySetting::query()->updateOrCreate(['setting_key' => 'attendance_check_in_time'], ['value' => '09:00']);
        $this->actingAs($this->administrator())->get(route('admin.dashboard'))->assertOk()->assertSee('Pengaturan')->assertSee('Laporan presensi');
        $this->actingAs($this->employee('Profil Jam'))->get(route('employee.dashboard'))->assertOk()->assertSee('09:00 WIB');
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => UserRole::Administrator->value]);
    }

    private function employee(string $name, ?Department $department = null): User
    {
        $employee = User::factory()->create(['name' => $name, 'role' => UserRole::Employee->value]);
        $department ??= Department::query()->firstOrCreate(['name' => 'Operasional']);

        EmployeeProfile::query()->create([
            'user_id' => $employee->id,
            'employee_number' => 'EMP-'.$employee->id,
            'department_id' => $department->id,
            'position' => 'Staf',
            'employment_status' => 'tetap',
        ]);

        return $employee;
    }

    private function attendance(User $employee, string $date, AttendanceType $type, ?string $time, bool $late, int $lateMinutes): Attendance
    {
        $checkInAt = $time === null ? null : Carbon::parse($date.' '.$time, 'Asia/Jakarta');

        return Attendance::query()->create([
            'user_id' => $employee->id,
            'attendance_date' => $date,
            'attendance_type' => $type,
            'check_in_at' => $checkInAt,
            'recorded_at' => $checkInAt ?? Carbon::parse($date.' 09:00', 'Asia/Jakarta'),
            'is_late' => $late,
            'late_minutes' => $lateMinutes,
            'recorded_by_user_id' => $employee->id,
        ]);
    }
}
