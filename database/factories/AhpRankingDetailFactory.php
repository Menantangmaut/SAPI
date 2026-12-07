<?php

namespace Database\Factories;

use App\Models\AhpRankingDetail;
use App\Models\AhpRankingRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AhpRankingDetail>
 */
class AhpRankingDetailFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ranking_run_id' => AhpRankingRun::factory(),
            'user_id' => User::factory(),
            'employee_number' => fake()->unique()->bothify('EMP-####'),
            'employee_name' => fake()->name(),
            'department_name' => fake()->word(),
            'position' => 'Staf',
            'hire_date' => '2026-01-01',
            'status' => 'ranked',
            'workdays_count' => 23,
            'holidays_count' => 0,
            'attendance_count' => 20,
            'late_events' => 0,
            'late_minutes' => 0,
            'raw_criteria' => ['C1' => 15, 'C2' => 5, 'C3' => 0, 'C4' => 0],
            'normalized_values' => ['C1' => 1, 'C2' => 1, 'C3' => 1, 'C4' => 1],
            'weighted_contributions' => ['C1' => 1 / 3, 'C2' => 1 / 3, 'C3' => 1 / 6, 'C4' => 1 / 6],
            'final_score' => 100,
            'rank_position' => 1,
        ];
    }
}
