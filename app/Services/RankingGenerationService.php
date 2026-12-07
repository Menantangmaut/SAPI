<?php

namespace App\Services;

use App\Models\AhpRankingRun;
use App\Models\AhpWeightProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RankingGenerationService
{
    public function __construct(private EmployeeAttendanceScoringService $scoring) {}

    public function generate(int $month, int $year, User $administrator): AhpRankingRun
    {
        $weightProfile = AhpWeightProfile::query()->latest('id')->first();

        if ($weightProfile === null) {
            throw ValidationException::withMessages([
                'ahp' => 'Konfigurasi AHP belum tersedia. Simpan matriks perbandingan terlebih dahulu.',
            ]);
        }

        if (! $weightProfile->is_consistent || $weightProfile->consistency_ratio > 0.10) {
            throw ValidationException::withMessages([
                'ahp' => 'CR konfigurasi AHP lebih dari 0,10. Perbaiki konsistensi matriks sebelum menghitung ranking.',
            ]);
        }

        $period = $this->scoring->collect($month, $year);
        $alternatives = $this->scoring->score($period['alternatives'], $weightProfile->priority_weights);
        $rankedAlternatives = array_values(array_filter(
            $alternatives,
            fn (array $alternative): bool => $alternative['status'] === 'ranked',
        ));

        if ($rankedAlternatives === []) {
            throw ValidationException::withMessages([
                'ranking' => 'Belum ada pegawai dengan catatan presensi pada periode tersebut. Ranking tidak dibuat.',
            ]);
        }

        usort($rankedAlternatives, function (array $left, array $right): int {
            $scoreOrder = $right['final_score'] <=> $left['final_score'];

            return $scoreOrder !== 0
                ? $scoreOrder
                : strcmp((string) ($left['employee_number'] ?? ''), (string) ($right['employee_number'] ?? ''));
        });

        $previousScore = null;
        $previousRank = null;

        foreach ($rankedAlternatives as $index => &$alternative) {
            $alternative['rank_position'] = $previousScore !== null && $alternative['final_score'] === $previousScore
                ? $previousRank
                : $index + 1;
            $previousScore = $alternative['final_score'];
            $previousRank = $alternative['rank_position'];
        }
        unset($alternative);

        $ranksByUserId = [];

        foreach ($rankedAlternatives as $alternative) {
            $ranksByUserId[$alternative['user_id']] = $alternative['rank_position'];
        }

        foreach ($alternatives as &$alternative) {
            $alternative['rank_position'] = $ranksByUserId[$alternative['user_id']] ?? null;
        }
        unset($alternative);

        return DB::transaction(function () use ($month, $year, $administrator, $weightProfile, $period, $alternatives, $rankedAlternatives): AhpRankingRun {
            $run = AhpRankingRun::query()->create([
                'weight_profile_id' => $weightProfile->id,
                'calculated_by_user_id' => $administrator->id,
                'period_month' => $month,
                'period_year' => $year,
                'period_start' => $period['period_start'],
                'period_end' => $period['period_end'],
                'calculated_at' => now(config('app.timezone')),
                'comparison_matrix' => $weightProfile->comparison_matrix,
                'normalized_matrix' => $weightProfile->normalized_matrix,
                'priority_weights' => $weightProfile->priority_weights,
                'lambda_max' => $weightProfile->lambda_max,
                'consistency_index' => $weightProfile->consistency_index,
                'random_index' => $weightProfile->random_index,
                'consistency_ratio' => $weightProfile->consistency_ratio,
                'calendar_snapshot' => $period['calendar_snapshot'],
                'period_workdays' => $period['period_workdays'],
                'period_holidays' => $period['period_holidays'],
                'alternative_count' => count($rankedAlternatives),
                'excluded_count' => count($alternatives) - count($rankedAlternatives),
            ]);

            foreach ($alternatives as $alternative) {
                $run->details()->create([
                    'user_id' => $alternative['user_id'],
                    'employee_number' => $alternative['employee_number'],
                    'employee_name' => $alternative['employee_name'],
                    'department_name' => $alternative['department_name'],
                    'position' => $alternative['position'],
                    'hire_date' => $alternative['hire_date'],
                    'status' => $alternative['status'],
                    'workdays_count' => $alternative['workdays_count'],
                    'holidays_count' => $alternative['holidays_count'],
                    'attendance_count' => $alternative['attendance_count'],
                    'late_events' => $alternative['late_events'],
                    'late_minutes' => $alternative['late_minutes'],
                    'raw_criteria' => $alternative['raw_criteria'],
                    'normalized_values' => $alternative['normalized_values'],
                    'weighted_contributions' => $alternative['weighted_contributions'],
                    'final_score' => $alternative['final_score'],
                    'rank_position' => $alternative['rank_position'],
                ]);
            }

            return $run;
        });
    }
}
