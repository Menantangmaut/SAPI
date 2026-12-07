<?php

namespace Database\Factories;

use App\Models\AttendanceSummaryImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceSummaryImport>
 */
class AttendanceSummaryImportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'original_filename' => fake()->word().'.xlsx',
            'stored_path' => 'attendance-summary-imports/'.fake()->uuid().'.xlsx',
            'file_hash' => hash('sha256', fake()->uuid()),
            'month' => null,
            'year' => null,
            'uploaded_by_user_id' => User::factory(),
            'status' => 'preview',
            'success_count' => 0,
            'failure_count' => 0,
            'skipped_count' => 0,
            'worksheet_summary' => ['worksheets' => []],
        ];
    }
}
