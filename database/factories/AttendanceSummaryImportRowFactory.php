<?php

namespace Database\Factories;

use App\Models\AttendanceSummaryImport;
use App\Models\AttendanceSummaryImportRow;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceSummaryImportRow>
 */
class AttendanceSummaryImportRowFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'import_id' => AttendanceSummaryImport::factory(),
            'worksheet_name' => "Sep'26",
            'source_row_number' => fake()->numberBetween(4, 100),
            'employee_number_source' => fake()->unique()->numerify('##### DS####'),
            'month' => 9,
            'year' => 2026,
            'parsed_data' => [],
            'validation_status' => 'valid',
            'validation_messages' => [],
        ];
    }
}
