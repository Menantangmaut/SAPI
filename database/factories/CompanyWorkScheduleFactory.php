<?php

namespace Database\Factories;

use App\Models\CompanyWorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyWorkSchedule>
 */
class CompanyWorkScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'effective_from' => fake()->date(),
            'work_days' => [1, 2, 3, 4, 5],
            'created_by_user_id' => null,
        ];
    }
}
