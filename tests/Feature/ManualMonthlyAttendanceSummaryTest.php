<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\AttendanceSummaryImport;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualMonthlyAttendanceSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_open_manual_summary_form(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);

        $this->actingAs($administrator)
            ->get(route('admin.attendance-summaries.manual.create'))
            ->assertOk()
            ->assertSee('Input rekap absensi bulanan')
            ->assertSee('Snapshot akumulasi sumber');
    }

    public function test_employee_cannot_open_or_submit_manual_summary_form(): void
    {
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        $this->createProfile($employee, '000 17');

        $this->actingAs($employee)
            ->get(route('admin.attendance-summaries.manual.create'))
            ->assertForbidden();

        $this->actingAs($employee)
            ->post(route('admin.attendance-summaries.manual.store'), $this->validInput($employee))
            ->assertForbidden();

        $this->assertDatabaseCount('monthly_attendance_summaries', 0);
    }

    public function test_manual_summary_is_saved_with_period_identity_snapshots_and_no_daily_attendance(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = User::factory()->create(['role' => UserRole::Employee->value, 'name' => 'Nama Saat Ini']);
        $profile = $this->createProfile($employee, '001 07', [
            'branch' => 'Bandung',
            'position' => 'Sales',
        ]);
        $department = Department::query()->create(['name' => 'Penjualan']);
        $profile->update(['department_id' => $department->id]);

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.manual.store'), $this->validInput($employee, [
                'month' => 5,
                'year' => 2026,
                'metrics' => ['late_minutes' => 0, 'sick_count' => null, 'late_count' => 0],
            ]))
            ->assertRedirect(route('admin.attendance-summaries.index', ['month' => 5, 'year' => 2026]))
            ->assertSessionHas('status');

        $summary = MonthlyAttendanceSummary::query()->sole();
        $this->assertSame($employee->id, $summary->user_id);
        $this->assertSame('001 07', $summary->employee_number_source);
        $this->assertSame(5, (int) $summary->month);
        $this->assertSame(2026, (int) $summary->year);
        $this->assertSame('Nama Saat Ini', $summary->employee_name_snapshot);
        $this->assertSame('Bandung', $summary->branch_snapshot);
        $this->assertSame('Penjualan', $summary->department_snapshot);
        $this->assertSame('Sales', $summary->position_snapshot);
        $this->assertSame(0, (int) $summary->late_minutes);
        $this->assertNull($summary->sick_count);
        $this->assertSame(0.0, (float) $summary->late_count);
        $this->assertNull($summary->source_accumulation_snapshot['late_ytd_source']['value']);
        $this->assertNull($summary->source_accumulation_snapshot['late_ytd_source']['formula']);
        $this->assertNull($summary->source_import_id);
        $this->assertSame(0, Attendance::query()->count());
    }

    public function test_existing_employee_period_cannot_be_duplicated_or_overwritten(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        $this->createProfile($employee, '001 08');
        $import = AttendanceSummaryImport::factory()->create([
            'uploaded_by_user_id' => $administrator->id,
            'status' => 'completed',
        ]);
        $existing = MonthlyAttendanceSummary::factory()->create([
            'user_id' => $employee->id,
            'employee_number_source' => '001 08',
            'month' => 4,
            'year' => 2026,
            'late_minutes' => 12,
            'employee_name_snapshot' => 'Snapshot lama',
            'source_import_id' => $import->id,
        ]);

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.manual.store'), $this->validInput($employee, [
                'month' => 4,
                'year' => 2026,
                'metrics' => ['late_minutes' => 99],
            ]))
            ->assertSessionHasErrors('period');

        $this->assertDatabaseCount('monthly_attendance_summaries', 1);
        $this->assertSame(12, $existing->fresh()->late_minutes);
        $this->assertSame('Snapshot lama', $existing->fresh()->employee_name_snapshot);
        $this->assertSame('completed', $import->fresh()->status);
        $this->assertSame(1, MonthlyAttendanceSummary::query()->where('source_import_id', $import->id)->count());
    }

    public function test_negative_values_are_rejected_without_saving(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        $this->createProfile($employee, '001 09');

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.manual.store'), $this->validInput($employee, [
                'metrics' => ['late_minutes' => -1],
            ]))
            ->assertSessionHasErrors('metrics.late_minutes');

        $this->assertDatabaseCount('monthly_attendance_summaries', 0);
    }

    public function test_manual_summary_appears_in_monthly_list_and_historical_report(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = User::factory()->create(['role' => UserRole::Employee->value, 'name' => 'Pegawai Manual']);
        $this->createProfile($employee, '001 10');

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.manual.store'), $this->validInput($employee, [
                'month' => 3,
                'year' => 2026,
                'metrics' => ['late_minutes' => 25, 'late_count' => 2],
            ]))->assertSessionHasNoErrors();

        $this->actingAs($administrator)
            ->get(route('admin.attendance-summaries.index', ['month' => 3, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Pegawai Manual')
            ->assertSee('Input manual');

        $this->actingAs($administrator)
            ->get(route('admin.reports.attendances.index', [
                'source' => 'historical', 'month' => 3, 'year' => 2026,
            ]))
            ->assertOk()
            ->assertSee('Pegawai Manual')
            ->assertSee('001 10');
    }

    public function test_cumulative_values_follow_employee_code_and_period_and_leave_gaps_null(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        $this->createProfile($employee, '001 11');

        MonthlyAttendanceSummary::factory()->create([
            'user_id' => $employee->id,
            'employee_number_source' => '001 11',
            'month' => 1,
            'year' => 2026,
            'annual_leave_count' => 1,
            'half_day_leave_count' => 1,
            'late_count' => 2,
            'sick_count' => 1,
        ]);

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.manual.store'), $this->validInput($employee, [
                'month' => 2,
                'year' => 2026,
                'metrics' => [
                    'annual_leave_count' => 2,
                    'half_day_leave_count' => 0,
                    'late_count' => 3,
                    'sick_count' => 0,
                ],
                'accumulations' => ['annual_leave_entitlement_snapshot' => 10],
            ]))->assertSessionHasNoErrors();

        $summary = MonthlyAttendanceSummary::query()->where('month', 2)->sole();
        $this->assertSame(3.5, (float) $summary->annual_leave_taken_ytd);
        $this->assertSame(6.5, (float) $summary->annual_leave_balance_ytd);
        $this->assertSame(5.0, (float) $summary->late_ytd_count);
        $this->assertSame(1.0, (float) $summary->sick_ytd_count);

        $this->assertNull(MonthlyAttendanceSummary::query()->where('month', 2)->where('year', 2026)->value('no_attendance_count'));
        $this->assertSame(0, Attendance::query()->count());
    }

    /** @param array<string, mixed> $overrides */
    private function validInput(User $employee, array $overrides = []): array
    {
        $metrics = array_fill_keys([
            'late_minutes', 'sick_count', 'early_departure_count', 'late_count', 'alpha_count',
            'annual_leave_count', 'business_trip_count', 'no_attendance_count', 'no_clock_out_count',
            'no_clock_in_count', 'permission_count', 'special_leave_count', 'half_day_leave_count',
            'manual_attendance_count',
        ], null);
        $accumulations = array_fill_keys([
            'annual_leave_entitlement_snapshot', 'annual_leave_taken_source', 'annual_leave_balance_source',
            'late_ytd_source', 'sick_ytd_source',
        ], null);

        return array_replace_recursive([
            'user_id' => $employee->id,
            'month' => 6,
            'year' => 2026,
            'metrics' => $metrics,
            'accumulations' => $accumulations,
        ], $overrides);
    }

    /** @param array<string, mixed> $attributes */
    private function createProfile(User $employee, string $employeeNumber, array $attributes = []): EmployeeProfile
    {
        return $employee->employeeProfile()->create([
            'employee_number' => $employeeNumber,
            ...$attributes,
        ]);
    }
}
