<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

class AhpCalculationService
{
    public const CRITERIA = ['C1', 'C2', 'C3', 'C4'];

    public const PAIRS = ['C1_C2', 'C1_C3', 'C1_C4', 'C2_C3', 'C2_C4', 'C3_C4'];

    public const RANDOM_INDEX = 0.90;

    private const MAX_ITERATIONS = 10000;

    private const CONVERGENCE_TOLERANCE = 1.0e-12;

    /**
     * @param  array<string, int>  $judgments
     * @return array{
     *   comparison_matrix: array<int, array<int, float>>,
     *   normalized_matrix: array<int, array<int, float>>,
     *   priority_weights: array<string, float>,
     *   lambda_max: float,
     *   consistency_index: float,
     *   random_index: float,
     *   consistency_ratio: float,
     *   is_consistent: bool,
     *   iterations: int
     * }
     */
    public function calculate(array $judgments): array
    {
        if (count($judgments) !== count(self::PAIRS) || array_diff(self::PAIRS, array_keys($judgments)) !== []) {
            throw new InvalidArgumentException('Enam perbandingan kriteria wajib tersedia dalam urutan yang ditentukan.');
        }

        $matrix = array_fill(0, count(self::CRITERIA), array_fill(0, count(self::CRITERIA), 1.0));

        foreach (self::PAIRS as $pair) {
            $signedSaatyValue = $judgments[$pair];

            if (! is_int($signedSaatyValue) || $signedSaatyValue === 0 || abs($signedSaatyValue) > 9) {
                throw new InvalidArgumentException('Nilai perbandingan harus berupa skala Saaty dari -9 sampai -1 atau 1 sampai 9.');
            }

            [$rowKey, $columnKey] = explode('_', $pair);
            $row = array_search($rowKey, self::CRITERIA, true);
            $column = array_search($columnKey, self::CRITERIA, true);
            $magnitude = (float) abs($signedSaatyValue);
            $ratio = $signedSaatyValue > 0 ? $magnitude : 1 / $magnitude;
            $matrix[$row][$column] = $ratio;
            $matrix[$column][$row] = 1 / $ratio;
        }

        $normalizedMatrix = $this->normalizeColumns($matrix);
        [$priorityVector, $iterations] = $this->principalEigenvector($matrix);
        $matrixVector = $this->multiply($matrix, $priorityVector);
        $lambdaMax = array_sum(array_map(
            fn (int $index): float => $matrixVector[$index] / $priorityVector[$index],
            array_keys($priorityVector),
        )) / count(self::CRITERIA);
        $consistencyIndex = ($lambdaMax - count(self::CRITERIA)) / (count(self::CRITERIA) - 1);
        $consistencyRatio = $consistencyIndex / self::RANDOM_INDEX;

        return [
            'comparison_matrix' => $matrix,
            'normalized_matrix' => $normalizedMatrix,
            'priority_weights' => array_combine(self::CRITERIA, $priorityVector),
            'lambda_max' => $lambdaMax,
            'consistency_index' => $consistencyIndex,
            'random_index' => self::RANDOM_INDEX,
            'consistency_ratio' => $consistencyRatio,
            'is_consistent' => $consistencyRatio <= 0.10,
            'iterations' => $iterations,
        ];
    }

    /** @param array<int, array<int, float>> $matrix
     * @return array<int, array<int, float>>
     */
    private function normalizeColumns(array $matrix): array
    {
        $columnSums = array_fill(0, count(self::CRITERIA), 0.0);

        foreach ($matrix as $row) {
            foreach ($row as $column => $value) {
                $columnSums[$column] += $value;
            }
        }

        foreach ($columnSums as $columnSum) {
            if ($columnSum <= 0) {
                throw new InvalidArgumentException('Jumlah kolom matriks harus lebih besar dari nol.');
            }
        }

        return array_map(
            fn (array $row): array => array_map(
                fn (float $value, int $column): float => $value / $columnSums[$column],
                $row,
                array_keys($row),
            ),
            $matrix,
        );
    }

    /** @param array<int, array<int, float>> $matrix
     * @return array{0: array<int, float>, 1: int}
     */
    private function principalEigenvector(array $matrix): array
    {
        $size = count(self::CRITERIA);
        $vector = array_fill(0, $size, 1 / $size);

        for ($iteration = 1; $iteration <= self::MAX_ITERATIONS; $iteration++) {
            $product = $this->multiply($matrix, $vector);
            $sum = array_sum($product);
            $nextVector = array_map(fn (float $value): float => $value / $sum, $product);
            $difference = 0.0;

            foreach ($nextVector as $index => $value) {
                $difference += abs($value - $vector[$index]);
            }

            $vector = $nextVector;

            if ($difference <= self::CONVERGENCE_TOLERANCE) {
                return [$vector, $iteration];
            }
        }

        throw new RuntimeException('Perhitungan vektor prioritas tidak mencapai konvergensi.');
    }

    /** @param array<int, array<int, float>> $matrix
     * @param  array<int, float>  $vector
     * @return array<int, float>
     */
    private function multiply(array $matrix, array $vector): array
    {
        return array_map(
            fn (array $row): float => array_sum(array_map(
                fn (float $value, int $column): float => $value * $vector[$column],
                $row,
                array_keys($row),
            )),
            $matrix,
        );
    }
}
