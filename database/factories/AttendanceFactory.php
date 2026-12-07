<?php

namespace Database\Factories;

use App\Enums\AttendanceType;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'attendance_date' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'attendance_type' => AttendanceType::Hadir,
            'check_in_at' => now(config('app.timezone'))->setTime(8, 15),
            'recorded_at' => now(config('app.timezone'))->setTime(8, 15),
            'is_late' => false,
            'late_minutes' => 0,
            'notes' => null,
            'recorded_by_user_id' => fn (array $attributes): int => $attributes['user_id'],
        ];
    }
}
