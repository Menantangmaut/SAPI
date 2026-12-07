<?php

namespace Database\Factories;

use App\Models\AhpWeightProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AhpWeightProfile>
 */
class AhpWeightProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $judgments = ['C1_C2' => 1, 'C1_C3' => 2, 'C1_C4' => 2, 'C2_C3' => 2, 'C2_C4' => 2, 'C3_C4' => 1];
        $matrix = [[1, 1, 2, 2], [1, 1, 2, 2], [0.5, 0.5, 1, 1], [0.5, 0.5, 1, 1]];

        return [
            'name' => fake()->unique()->words(2, true),
            'pairwise_judgments' => $judgments,
            'comparison_matrix' => $matrix,
            'normalized_matrix' => [[1 / 3, 1 / 3, 1 / 3, 1 / 3], [1 / 3, 1 / 3, 1 / 3, 1 / 3], [1 / 6, 1 / 6, 1 / 6, 1 / 6], [1 / 6, 1 / 6, 1 / 6, 1 / 6]],
            'priority_weights' => ['C1' => 1 / 3, 'C2' => 1 / 3, 'C3' => 1 / 6, 'C4' => 1 / 6],
            'lambda_max' => 4,
            'consistency_index' => 0,
            'random_index' => 0.9,
            'consistency_ratio' => 0,
            'iterations' => 1,
            'is_consistent' => true,
            'created_by_user_id' => null,
        ];
    }
}
