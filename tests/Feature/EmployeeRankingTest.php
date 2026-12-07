<?php

namespace Tests\Feature;

use App\Enums\AttendanceType;
use App\Enums\UserRole;
use App\Models\AhpRankingRun;
use App\Models\AhpWeightProfile;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\AhpCalculationService;
use App\Services\EmployeeAttendanceScoringService;
use App\Services\RankingGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeRankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_ahp_and_ranking_pages_and_employee_is_forbidden(): void
    {
        $admin = $this->user('administrator', 'Admin');
        $employee = $this->employee('EMP-001', 'Pegawai');

        $this->actingAs($admin)->get(route('admin.ahp.configuration'))->assertOk()->assertSee('Preset demonstrasi');
        $this->actingAs($admin)->get(route('admin.rankings.index'))->assertOk()->assertSee('Peringkat Presensi Pegawai');
        $this->actingAs($employee)->get(route('admin.rankings.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('admin.rankings.store'), ['month' => 12, 'year' => 2026])->assertForbidden();
    }

    public function test_admin_can_save_an_ahp_profile_and_inconsistent_configuration_cannot_generate_ranking(): void
    {
        $admin = $this->user('administrator', 'Admin');
        $this->actingAs($admin)->post(route('admin.ahp.configuration.store'), [
            'name' => 'Konfigurasi konsisten',
            'judgments' => $this->presetJudgments(),
        ])->assertRedirect(route('admin.ahp.configuration'));

        $this->assertDatabaseHas('ahp_weight_profiles', ['name' => 'Konfigurasi konsisten', 'is_consistent' => true]);
        $this->actingAs($admin)->post(route('admin.ahp.configuration.store'), [
            'name' => 'Draft tidak konsisten',
            'judgments' => ['C1_C2' => 9, 'C1_C3' => 1, 'C1_C4' => 1, 'C2_C3' => 1, 'C2_C4' => 1, 'C3_C4' => 1],
        ])->assertRedirect(route('admin.ahp.configuration'));

        $this->assertDatabaseHas('ahp_weight_profiles', ['name' => 'Draft tidak konsisten', 'is_consistent' => false]);
        $employee = $this->employee('EMP-001', 'Pegawai');
        $this->actingAs($admin)->post(route('admin.rankings.store'), ['month' => 12, 'year' => 2026])
            ->assertSessionHasErrors('ahp');
        $this->assertDatabaseCount('ahp_ranking_runs', 0);
        $this->assertNotNull($employee->employeeProfile);
    }

    public function test_scoring_uses_benefit_and_cost_normalization_and_neutral_value_for_zero_maximum(): void
    {
        $alternatives = [
            ['status' => 'ranked', 'raw_criteria' => ['C1' => 10, 'C2' => 5, 'C3' => 0, 'C4' => 0]],
            ['status' => 'ranked', 'raw_criteria' => ['C1' => 5, 'C2' => 10, 'C3' => 2, 'C4' => 10]],
        ];
        $weights = ['C1' => 1 / 3, 'C2' => 1 / 3, 'C3' => 1 / 6, 'C4' => 1 / 6];
        $scores = app(EmployeeAttendanceScoringService::class)->score($alternatives, $weights);

        $this->assertEqualsWithDelta(1.0, $scores[0]['normalized_values']['C1'], 1.0e-12);
        $this->assertEqualsWithDelta(0.5, $scores[0]['normalized_values']['C2'], 1.0e-12);
        $this->assertEqualsWithDelta(1.0, $scores[0]['normalized_values']['C3'], 1.0e-12);
        $this->assertEqualsWithDelta(83.3333333333, $scores[0]['final_score'], 1.0e-8);
        $this->assertEqualsWithDelta(50.0, $scores[1]['final_score'], 1.0e-10);

        $zeroScores = app(EmployeeAttendanceScoringService::class)->score([
            ['status' => 'ranked', 'raw_criteria' => ['C1' => 0, 'C2' => 0, 'C3' => 0, 'C4' => 0]],
            ['status' => 'ranked', 'raw_criteria' => ['C1' => 0, 'C2' => 0, 'C3' => 0, 'C4' => 0]],
        ], $weights);
        $this->assertEqualsWithDelta(100.0, $zeroScores[0]['final_score'], 1.0e-10);
    }

    public function test_monthly_run_snapshots_rankings_history_and_insufficient_data_without_alpa(): void
    {
        $admin = $this->user('administrator', 'Admin');
        $this->savePreset($admin);
        $alpha = $this->employee('EMP-A', 'Alpha', '2026-12-01');
        $beta = $this->employee('EMP-B', 'Beta', '2026-12-01');
        $empty = $this->employee('EMP-C', 'Tanpa Data', '2026-12-01');

        $this->attendance($alpha, '2026-12-01', AttendanceType::Hadir, false, 0);
        $this->attendance($alpha, '2026-12-02', AttendanceType::OnSite, false, 0);
        $this->attendance($alpha, '2026-12-03', AttendanceType::Sakit, false, 0);
        $this->attendance($alpha, '2026-12-04', AttendanceType::Hadir, true, 10);
        $this->attendance($beta, '2026-12-01', AttendanceType::Hadir, false, 0);
        $this->attendance($beta, '2026-12-02', AttendanceType::Hadir, false, 0);
        $this->attendance($beta, '2026-12-03', AttendanceType::OnSite, true, 15);
        $this->attendance($beta, '2026-11-30', AttendanceType::Hadir, false, 0);

        $run = app(RankingGenerationService::class)->generate(12, 2026, $admin);
        $this->assertSame(2, $run->alternative_count);
        $this->assertSame(1, $run->excluded_count);
        $this->assertEqualsWithDelta(72.2222222222, $run->details()->where('user_id', $alpha->id)->firstOrFail()->final_score, 1.0e-8);
        $this->assertSame(2, $run->details()->where('user_id', $alpha->id)->value('rank_position'));
        $this->assertSame(1, $run->details()->where('user_id', $beta->id)->value('rank_position'));
        $this->assertSame('insufficient_data', $run->details()->where('user_id', $empty->id)->value('status'));
        $this->assertSame(0, $run->details()->where('user_id', $empty->id)->firstOrFail()->raw_criteria['C1']);

        $alphaAttendance = Attendance::query()->where('user_id', $alpha->id)->firstOrFail();
        $alphaAttendance->update(['attendance_type' => AttendanceType::Sakit]);
        $newRun = app(RankingGenerationService::class)->generate(12, 2026, $admin);

        $this->assertNotSame($run->id, $newRun->id);
        $this->assertSame(2, AhpRankingRun::query()->where('period_month', 12)->where('period_year', 2026)->count());
        $this->assertSame(2, $run->details()->where('user_id', $alpha->id)->firstOrFail()->raw_criteria['C1']);
        $this->assertSame(1, $run->details()->where('user_id', $alpha->id)->firstOrFail()->raw_criteria['C3']);
        $this->assertSame(10, $run->details()->where('user_id', $alpha->id)->firstOrFail()->raw_criteria['C4']);
    }

    public function test_snapshot_pages_show_backend_calculation_details(): void
    {
        $admin = $this->user('administrator', 'Admin');
        $this->savePreset($admin);
        $employee = $this->employee('EMP-DETAIL', 'Rincian');
        $this->attendance($employee, '2026-12-01', AttendanceType::Hadir, false, 0);
        $run = app(RankingGenerationService::class)->generate(12, 2026, $admin);
        $detail = $run->details()->firstOrFail();

        $this->actingAs($admin)->get(route('admin.rankings.show', $run))->assertOk()->assertSee('Matriks perbandingan');
        $this->actingAs($admin)->get(route('admin.rankings.employee-detail', [$run, $detail]))
            ->assertOk()->assertSee('Nilai akhir (skala 0–100)')->assertSee('Sakit (cost)');
    }

    public function test_equal_full_precision_scores_receive_the_same_rank_and_employee_code_orders_display(): void
    {
        $admin = $this->user('administrator', 'Admin');
        $this->savePreset($admin);
        $secondCode = $this->employee('EMP-Z', 'Pegawai Z');
        $firstCode = $this->employee('EMP-A', 'Pegawai A');
        foreach ([$secondCode, $firstCode] as $employee) {
            $this->attendance($employee, '2026-12-01', AttendanceType::Hadir, false, 0);
        }

        $run = app(RankingGenerationService::class)->generate(12, 2026, $admin);
        $ordered = $run->details()->orderBy('employee_number')->get();

        $this->assertSame('EMP-A', $ordered[0]->employee_number);
        $this->assertSame(1, $ordered[0]->rank_position);
        $this->assertSame(1, $ordered[1]->rank_position);
        $this->assertEqualsWithDelta($ordered[0]->final_score, $ordered[1]->final_score, 1.0e-12);
    }

    /** @return array<string, int> */
    private function presetJudgments(): array
    {
        return ['C1_C2' => 1, 'C1_C3' => 2, 'C1_C4' => 2, 'C2_C3' => 2, 'C2_C4' => 2, 'C3_C4' => 1];
    }

    private function savePreset(User $admin): AhpWeightProfile
    {
        $result = app(AhpCalculationService::class)->calculate($this->presetJudgments());

        return AhpWeightProfile::query()->create([
            'name' => 'Fixture demonstrasi',
            'pairwise_judgments' => $this->presetJudgments(),
            ...$result,
            'created_by_user_id' => $admin->id,
        ]);
    }

    private function user(string $role, string $name): User
    {
        return User::factory()->create(['role' => $role, 'name' => $name, 'is_active' => true]);
    }

    private function employee(string $code, string $name, ?string $hireDate = null): User
    {
        $employee = $this->user(UserRole::Employee->value, $name);
        $department = Department::query()->firstOrCreate(['name' => 'Operasional']);
        EmployeeProfile::query()->create([
            'user_id' => $employee->id,
            'employee_number' => $code,
            'department_id' => $department->id,
            'position' => 'Staf',
            'employment_status' => 'tetap',
            'hire_date' => $hireDate,
        ]);

        return $employee;
    }

    private function attendance(User $employee, string $date, AttendanceType $type, bool $late, int $minutes): Attendance
    {
        return Attendance::query()->create([
            'user_id' => $employee->id,
            'attendance_date' => $date,
            'attendance_type' => $type,
            'check_in_at' => $type === AttendanceType::Sakit ? null : $date.' 08:30:00',
            'recorded_at' => $date.' 08:30:00',
            'is_late' => $late,
            'late_minutes' => $minutes,
            'recorded_by_user_id' => $employee->id,
        ]);
    }
}
