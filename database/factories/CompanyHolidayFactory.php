<?php

namespace Database\Factories;

use App\Models\CompanyHoliday;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyHoliday>
 */
class CompanyHolidayFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'holiday_date' => fake()->unique()->date(),
            'name' => fake()->words(3, true),
            'type' => fake()->randomElement(['national', 'company']),
            'description' => fake()->optional()->sentence(),
            'created_by_user_id' => User::factory(),
        ];
    }
}
