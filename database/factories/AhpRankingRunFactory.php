<?php

namespace Database\Factories;

use App\Models\AhpRankingRun;
use App\Models\AhpWeightProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AhpRankingRun>
 */
class AhpRankingRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'weight_profile_id' => AhpWeightProfile::factory(),
            'calculated_by_user_id' => User::factory()->state(['role' => 'administrator']),
            'period_month' => 12,
            'period_year' => 2026,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'calculated_at' => now(config('app.timezone')),
            'comparison_matrix' => [[1, 1, 2, 2], [1, 1, 2, 2], [0.5, 0.5, 1, 1], [0.5, 0.5, 1, 1]],
            'normalized_matrix' => [[1 / 3, 1 / 3, 1 / 3, 1 / 3], [1 / 3, 1 / 3, 1 / 3, 1 / 3], [1 / 6, 1 / 6, 1 / 6, 1 / 6], [1 / 6, 1 / 6, 1 / 6, 1 / 6]],
            'priority_weights' => ['C1' => 1 / 3, 'C2' => 1 / 3, 'C3' => 1 / 6, 'C4' => 1 / 6],
            'lambda_max' => 4,
            'consistency_index' => 0,
            'random_index' => 0.9,
            'consistency_ratio' => 0,
            'calendar_snapshot' => [],
            'period_workdays' => 23,
            'period_holidays' => 0,
            'alternative_count' => 0,
            'excluded_count' => 0,
        ];
    }
}
