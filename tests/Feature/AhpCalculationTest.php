<?php

namespace Tests\Feature;

use App\Services\AhpCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AhpCalculationTest extends TestCase
{
    use RefreshDatabase;

    public function test_preset_produces_expected_weights_and_consistency_values(): void
    {
        $result = app(AhpCalculationService::class)->calculate($this->presetJudgments());

        $this->assertEqualsWithDelta(1 / 3, $result['priority_weights']['C1'], 1.0e-10);
        $this->assertEqualsWithDelta(1 / 3, $result['priority_weights']['C2'], 1.0e-10);
        $this->assertEqualsWithDelta(1 / 6, $result['priority_weights']['C3'], 1.0e-10);
        $this->assertEqualsWithDelta(1.0, array_sum($result['priority_weights']), 1.0e-12);
        $this->assertEqualsWithDelta(4.0, $result['lambda_max'], 1.0e-10);
        $this->assertEqualsWithDelta(0.0, $result['consistency_index'], 1.0e-10);
        $this->assertEqualsWithDelta(0.0, $result['consistency_ratio'], 1.0e-10);
        $this->assertTrue($result['is_consistent']);
    }

    public function test_matrix_has_unit_diagonal_reciprocal_entries_and_inverse_scale(): void
    {
        $judgments = $this->presetJudgments();
        $judgments['C1_C2'] = -3;
        $result = app(AhpCalculationService::class)->calculate($judgments);
        $matrix = $result['comparison_matrix'];

        foreach (range(0, 3) as $index) {
            $this->assertSame(1.0, $matrix[$index][$index]);
        }

        $this->assertEqualsWithDelta(1 / 3, $matrix[0][1], 1.0e-12);
        $this->assertEqualsWithDelta(3.0, $matrix[1][0], 1.0e-12);
        $this->assertEqualsWithDelta(1.0, $matrix[0][1] * $matrix[1][0], 1.0e-12);
    }

    public function test_inconsistent_matrix_is_flagged_instead_of_adjusted(): void
    {
        $judgments = $this->presetJudgments();
        $judgments['C1_C2'] = 9;
        $judgments['C1_C3'] = 1;
        $judgments['C2_C3'] = 1;
        $result = app(AhpCalculationService::class)->calculate($judgments);

        $this->assertGreaterThan(0.10, $result['consistency_ratio']);
        $this->assertFalse($result['is_consistent']);
        $this->assertSame(9.0, $result['comparison_matrix'][0][1]);
    }

    /** @return array<string, int> */
    private function presetJudgments(): array
    {
        return ['C1_C2' => 1, 'C1_C3' => 2, 'C1_C4' => 2, 'C2_C3' => 2, 'C2_C4' => 2, 'C3_C4' => 1];
    }
}
