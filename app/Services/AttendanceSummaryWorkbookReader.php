<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;

class AttendanceSummaryWorkbookReader
{
    private const MONTHS = [
        'jan' => 1,
        'feb' => 2,
        'mar' => 3,
        'apr' => 4,
        'mei' => 5,
        'may' => 5,
        'jun' => 6,
        'jul' => 7,
        'agu' => 8,
        'aug' => 8,
        'agt' => 8,
        'sep' => 9,
        'okt' => 10,
        'oct' => 10,
        'nov' => 11,
        'des' => 12,
        'dec' => 12,
    ];

    private const METRICS = [
        'min' => 'late_minutes',
        's' => 'sick_count',
        'pla' => 'early_departure_count',
        'l' => 'late_count',
        'a' => 'alpha_count',
        'ct' => 'annual_leave_count',
        'bt' => 'business_trip_count',
        'na' => 'no_attendance_count',
        'no' => 'no_clock_out_count',
        'ni' => 'no_clock_in_count',
        'i' => 'permission_count',
        'ck' => 'special_leave_count',
        'csh' => 'half_day_leave_count',
        'am' => 'manual_attendance_count',
    ];

    private const ACCUMULATIONS = [
        'JATAH' => 'annual_leave_entitlement_snapshot',
        'SUDAH DIAMBIL' => 'annual_leave_taken_source',
        'SISA CUTI' => 'annual_leave_balance_source',
        'TERLAMBAT' => 'late_ytd_source',
        'SAKIT' => 'sick_ytd_source',
    ];

    /** @return array{worksheets: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>, periods: array<int, array{month: int, year: int}>} */
    public function read(string $path): array
    {
        if (! extension_loaded('zip')) {
            throw new RuntimeException('Ekstensi ZIP PHP belum aktif. Hubungi administrator sistem.');
        }

        try {
            if (IOFactory::identify($path) !== 'Xlsx') {
                throw new RuntimeException('File harus berupa workbook XLSX yang valid.');
            }

            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(false);
            $reader->setReadEmptyCells(false);
            $workbook = $reader->load($path);
        } catch (RuntimeException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new RuntimeException('Workbook tidak dapat dibaca. Pastikan file XLSX tidak rusak atau terenkripsi.', previous: $exception);
        }

        $worksheets = [];
        $rows = [];
        $periods = [];

        foreach ($workbook->getAllSheets() as $worksheet) {
            $period = $this->detectPeriod($worksheet);
            $sheetInfo = [
                'name' => $worksheet->getTitle(),
                'state' => $worksheet->getSheetState(),
                'period_month' => $period['month'] ?? null,
                'period_year' => $period['year'] ?? null,
                'empty' => $this->isEmpty($worksheet),
                'employee_count' => 0,
                'source_row_count' => 0,
                'warnings' => [],
            ];

            if ($sheetInfo['empty']) {
                $sheetInfo['warnings'][] = 'Worksheet kosong, dilewati.';
                $worksheets[] = $sheetInfo;

                continue;
            }

            if ($period === null) {
                $sheetInfo['warnings'][] = 'Periode tidak dapat dideteksi dari nama sheet dan judul.';
                $worksheets[] = $sheetInfo;

                continue;
            }

            $periods[$period['year'].'-'.$period['month']] = $period;

            try {
                $parsedRows = $this->parseWorksheet($worksheet, $period['month'], $period['year']);
                $sheetInfo['employee_count'] = count($parsedRows);
                $sheetInfo['source_row_count'] = count($parsedRows);
                $rows = [...$rows, ...$parsedRows];
            } catch (RuntimeException $exception) {
                $sheetInfo['warnings'][] = $exception->getMessage();
            }

            $worksheets[] = $sheetInfo;
        }

        $workbook->disconnectWorksheets();

        return [
            'worksheets' => $worksheets,
            'rows' => $rows,
            'periods' => array_values($periods),
        ];
    }

    /** @return array{month: int, year: int}|null */
    private function detectPeriod(Worksheet $worksheet): ?array
    {
        $sheetPeriod = $this->periodFromText($worksheet->getTitle());
        $titlePeriod = null;

        for ($row = 1; $row <= min(3, $worksheet->getHighestDataRow()); $row++) {
            for ($column = 1; $column <= min(8, Coordinate::columnIndexFromString($worksheet->getHighestDataColumn())); $column++) {
                $value = $worksheet->getCell([$column, $row])->getFormattedValue();
                if (is_string($value) && $value !== '') {
                    $titlePeriod ??= $this->periodFromText($value);
                }
            }
        }

        if ($sheetPeriod !== null && $titlePeriod !== null && $sheetPeriod !== $titlePeriod) {
            return null;
        }

        return $sheetPeriod ?? $titlePeriod;
    }

    /** @return array{month: int, year: int}|null */
    private function periodFromText(string $text): ?array
    {
        if (preg_match('/\b(jan|feb|mar|apr|mei|may|jun|jul|agu|aug|agt|sep|okt|oct|nov|des|dec)[a-z]*\D{0,5}(\d{2,4})\b/i', $text, $matches) !== 1) {
            return null;
        }

        $month = self::MONTHS[strtolower(substr($matches[1], 0, 3))] ?? null;
        $year = (int) $matches[2];
        $year = $year < 100 ? 2000 + $year : $year;

        return $month !== null && $year >= 2000 && $year <= 2100
            ? ['month' => $month, 'year' => $year]
            : null;
    }

    private function isEmpty(Worksheet $worksheet): bool
    {
        foreach ($worksheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if ($cell->getValue() !== null && $cell->getValue() !== '') {
                    return false;
                }
            }
        }

        return true;
    }

    /** @return array<int, array<string, mixed>> */
    private function parseWorksheet(Worksheet $worksheet, int $month, int $year): array
    {
        $highestColumn = Coordinate::columnIndexFromString($worksheet->getHighestDataColumn());
        $header = $this->findHeader($worksheet, $highestColumn);
        $accumulationColumns = $this->findAccumulationColumns($worksheet, $highestColumn);

        if ($header === null) {
            throw new RuntimeException('Struktur header tidak dikenali.');
        }

        $parsedRows = [];
        $highestRow = $worksheet->getHighestDataRow();

        for ($rowNumber = $header['row'] + 1; $rowNumber <= $highestRow; $rowNumber++) {
            $sequenceValue = $worksheet->getCell([$header['columns']['number'], $rowNumber])->getValue();
            $nameValue = $worksheet->getCell([$header['columns']['name'], $rowNumber])->getFormattedValue();

            if (! is_numeric($sequenceValue)) {
                continue;
            }

            $codeRow = $rowNumber + 1;
            $sourceCode = $worksheet->getCell([$header['columns']['name'], $codeRow])->getFormattedValue();
            $sourceCode = is_string($sourceCode) ? trim($sourceCode) : (is_numeric($sourceCode) ? (string) $sourceCode : '');
            $metrics = [];
            $warnings = [];
            $employeeName = is_string($nameValue) ? trim($nameValue) : '';

            if ($employeeName === '') {
                $warnings[] = 'Nama pegawai kosong.';
            }

            foreach (self::METRICS as $headerName => $field) {
                $column = $header['columns']['metric_'.$headerName] ?? null;
                $metrics[$field] = $column === null ? null : $this->numericValue($worksheet->getCell([$column, $rowNumber])->getValue(), $field, $warnings);
            }

            $emptyMetricCount = count(array_filter($metrics, fn (int|float|null $value): bool => $value === null));
            if ($emptyMetricCount > 0) {
                $warnings[] = "{$emptyMetricCount} nilai bulanan kosong; disimpan sebagai NULL.";
            }

            $sourceAccumulations = [];
            foreach (self::ACCUMULATIONS as $headerName => $field) {
                $column = $accumulationColumns[$headerName] ?? null;
                $sourceAccumulations[$field] = $column === null
                    ? ['value' => null, 'formula' => null, 'cached_value' => null]
                    : $this->readFormulaAwareValue($worksheet->getCell([$column, $rowNumber]));
            }

            $departmentValue = $worksheet->getCell([$header['columns']['department'], $rowNumber])->getFormattedValue();
            $positionValue = $worksheet->getCell([$header['columns']['department'], $codeRow])->getFormattedValue();
            $branchValue = isset($header['columns']['branch'])
                ? $worksheet->getCell([$header['columns']['branch'], $rowNumber])->getFormattedValue()
                : null;

            if ($sourceCode === '') {
                $warnings[] = 'Kode pegawai tidak ditemukan pada baris pasangan.';
            }

            if ($this->nullableText($branchValue) === null || $this->nullableText($departmentValue) === null || $this->nullableText($positionValue) === null) {
                $warnings[] = 'Data cabang, divisi, atau jabatan belum lengkap.';
            }

            $parsedRows[] = [
                'worksheet_name' => $worksheet->getTitle(),
                'source_row_number' => $rowNumber,
                'month' => $month,
                'year' => $year,
                'employee_number_source' => $sourceCode !== '' ? $sourceCode : null,
                'employee_name_snapshot' => $employeeName !== '' ? $employeeName : null,
                'branch_snapshot' => $this->nullableText($branchValue),
                'department_snapshot' => $this->nullableText($departmentValue),
                'position_snapshot' => $this->nullableText($positionValue),
                'monthly_metrics' => $metrics,
                'source_accumulations' => $sourceAccumulations,
                'warnings' => $warnings,
            ];

            $rowNumber = $codeRow;
        }

        if ($parsedRows === []) {
            throw new RuntimeException('Header ditemukan tetapi tidak ada blok pegawai yang dapat dibaca.');
        }

        return $parsedRows;
    }

    /** @return array{row: int, columns: array<string, int>}|null */
    private function findHeader(Worksheet $worksheet, int $highestColumn): ?array
    {
        for ($rowNumber = 1; $rowNumber <= min(8, $worksheet->getHighestDataRow()); $rowNumber++) {
            $columns = [];
            $numberColumn = null;

            for ($column = 1; $column <= $highestColumn; $column++) {
                $header = trim((string) $worksheet->getCell([$column, $rowNumber])->getFormattedValue());
                $value = $this->normalizeHeader($header);
                if ($value !== '') {
                    if (strcasecmp($header, 'No.') === 0) {
                        $numberColumn = $column;
                    } elseif (in_array($value, ['nama', 'cab', 'divisi'], true)) {
                        $columns[$value] = $column;
                    } else {
                        $columns['metric_'.$value] = $column;
                    }
                }
            }

            if ($numberColumn !== null && isset($columns['nama'], $columns['divisi'])) {
                return [
                    'row' => $rowNumber,
                    'columns' => [
                        'number' => $numberColumn,
                        'name' => $columns['nama'],
                        'branch' => $columns['cab'] ?? null,
                        'department' => $columns['divisi'],
                        ...array_intersect_key($columns, array_flip(array_map(fn (string $key): string => 'metric_'.$key, array_keys(self::METRICS)))),
                    ],
                ];
            }
        }

        return null;
    }

    /** @return array<string, int> */
    private function findAccumulationColumns(Worksheet $worksheet, int $highestColumn): array
    {
        $columns = [];

        for ($rowNumber = 1; $rowNumber <= min(3, $worksheet->getHighestDataRow()); $rowNumber++) {
            for ($column = 1; $column <= $highestColumn; $column++) {
                $value = $this->normalizeHeader((string) $worksheet->getCell([$column, $rowNumber])->getFormattedValue());
                foreach (self::ACCUMULATIONS as $header => $field) {
                    if ($value === $this->normalizeHeader($header)) {
                        $columns[$header] = $column;
                    }
                }
            }
        }

        return $columns;
    }

    private function normalizeHeader(string $header): string
    {
        $header = mb_strtolower(trim($header));
        $header = preg_replace('/\s+/', ' ', $header) ?? $header;

        return trim($header, ' .:/\\-');
    }

    /** @param array<int, string> $warnings */
    private function numericValue(mixed $value, string $field, array &$warnings): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            $warnings[] = "Nilai {$field} bukan angka.";

            return null;
        }

        $number = (float) $value;
        if ($number < 0) {
            $warnings[] = "Nilai {$field} tidak boleh negatif.";

            return null;
        }

        return floor($number) === $number ? (int) $number : $number;
    }

    /** @return array{value: int|float|null, formula: string|null, cached_value: mixed} */
    private function readFormulaAwareValue(mixed $cell): array
    {
        $value = $cell->getValue();

        if (! is_string($value) || ! str_starts_with($value, '=')) {
            return [
                'value' => is_numeric($value) ? (float) $value : null,
                'formula' => null,
                'cached_value' => null,
            ];
        }

        $cachedValue = $cell->getOldCalculatedValue();

        return [
            'value' => is_numeric($cachedValue) ? (float) $cachedValue : null,
            'formula' => $value,
            'cached_value' => $cachedValue,
        ];
    }

    private function nullableText(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
