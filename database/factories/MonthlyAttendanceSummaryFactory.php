<?php

namespace Database\Factories;

use App\Models\MonthlyAttendanceSummary;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthlyAttendanceSummary>
 */
class MonthlyAttendanceSummaryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'employee_number_source' => fake()->unique()->numerify('##### DS####'),
            'employee_name_snapshot' => fake()->name(),
            'branch_snapshot' => 'JKT',
            'department_snapshot' => fake()->word(),
            'position_snapshot' => fake()->jobTitle(),
            'month' => 9,
            'year' => 2026,
            'cumulative_verification_status' => 'unverified',
            'source_accumulation_snapshot' => [],
        ];
    }
}
