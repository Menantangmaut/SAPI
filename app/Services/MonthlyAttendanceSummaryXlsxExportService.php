<?php

namespace App\Services;

use App\Exceptions\PrivateWorkbookException;
use App\Models\MonthlyAttendanceSummary;
use App\Support\PrivateWorkbookStorage;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

class MonthlyAttendanceSummaryXlsxExportService
{
    /** @var array<string, string> */
    private const METRIC_COLUMNS = [
        'late_minutes' => 'E',
        'sick_count' => 'F',
        'early_departure_count' => 'G',
        'late_count' => 'H',
        'alpha_count' => 'I',
        'annual_leave_count' => 'J',
        'business_trip_count' => 'K',
        'no_attendance_count' => 'L',
        'no_clock_out_count' => 'M',
        'no_clock_in_count' => 'N',
        'permission_count' => 'O',
        'special_leave_count' => 'P',
        'half_day_leave_count' => 'Q',
        'manual_attendance_count' => 'R',
    ];

    /** @var array<string, string> */
    private const CUMULATIVE_COLUMNS = [
        'annual_leave_entitlement_snapshot' => 'S',
        'annual_leave_taken_ytd' => 'T',
        'annual_leave_balance_ytd' => 'U',
        'late_ytd_count' => 'W',
        'sick_ytd_count' => 'X',
    ];

    /** @var array<int, string> */
    private const MONTH_TABS = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agust', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    public function __construct(private PrivateWorkbookStorage $privateWorkbooks) {}

    /**
     * @param  Collection<int, MonthlyAttendanceSummary>  $summaries
     */
    public function createWorkbook(int $month, int $year, Collection $summaries): Spreadsheet
    {
        try {
            $sourcePath = $this->privateWorkbooks->resolve(
                (string) config('filesystems.private_workbooks.export_template'),
                'template ekspor',
            );
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(false);
            $workbook = $reader->load($sourcePath);
            $template = $workbook->getSheetByName("Sep'26");

            if (! $template instanceof Worksheet) {
                throw new PrivateWorkbookException('Template XLSX privat tidak memiliki worksheet yang didukung. Periksa workbook template.');
            }

            $this->assertTemplateHeaders($template);
        } catch (PrivateWorkbookException $exception) {
            if (isset($workbook)) {
                $workbook->disconnectWorksheets();
            }

            throw $exception;
        } catch (Throwable $exception) {
            if (isset($workbook)) {
                $workbook->disconnectWorksheets();
            }

            throw new PrivateWorkbookException('Template XLSX privat tidak dapat dibaca atau strukturnya tidak didukung. Periksa workbook template.', previous: $exception);
        }

        $templateIndex = $workbook->getIndex($template);
        $workbook->setActiveSheetIndex($templateIndex);

        for ($sheetIndex = $workbook->getSheetCount() - 1; $sheetIndex >= 0; $sheetIndex--) {
            if ($sheetIndex !== $templateIndex) {
                $workbook->removeSheetByIndex($sheetIndex);
            }
        }

        $sheet = $workbook->getActiveSheet();
        $lastRow = $sheet->getHighestDataRow();
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $baseDataStyle = clone $sheet->getStyle('A4:X4');
        $baseCodeStyle = clone $sheet->getStyle('A5:X5');
        $baseDataHeight = $sheet->getRowDimension(4)->getRowHeight();
        $baseCodeHeight = $sheet->getRowDimension(5)->getRowHeight();

        for ($row = 3; $row <= $lastRow; $row++) {
            for ($column = 1; $column <= $lastColumn; $column++) {
                $sheet->getCell([$column, $row])->setValue(null);
            }
        }

        $sheet->setTitle(self::MONTH_TABS[$month]."'".substr((string) $year, -2));
        $monthName = now()->setDate($year, $month, 1)->locale('id')->translatedFormat('F');
        $sheet->setCellValueExplicit('B1', 'Absensi '.$monthName.' '.$year, DataType::TYPE_STRING);

        foreach ($summaries->values() as $index => $summary) {
            $dataRow = 4 + ($index * 2);
            $codeRow = $dataRow + 1;

            if ($dataRow > $lastRow) {
                $sheet->duplicateStyle($baseDataStyle, "A{$dataRow}:X{$dataRow}");
                $sheet->duplicateStyle($baseCodeStyle, "A{$codeRow}:X{$codeRow}");
                $sheet->getRowDimension($dataRow)->setRowHeight($baseDataHeight);
                $sheet->getRowDimension($codeRow)->setRowHeight($baseCodeHeight);
            }

            $this->setText($sheet, "B{$dataRow}", $summary->employee_name_snapshot);
            $this->setText($sheet, "C{$dataRow}", $summary->branch_snapshot);
            $this->setText($sheet, "D{$dataRow}", $summary->department_snapshot);
            $sheet->setCellValue("A{$dataRow}", $index + 1);

            foreach (self::METRIC_COLUMNS as $field => $column) {
                $this->setNumeric($sheet, $column.$dataRow, $summary->{$field});
            }

            foreach (self::CUMULATIVE_COLUMNS as $field => $column) {
                $this->setNumeric($sheet, $column.$dataRow, $summary->{$field});
            }

            $this->setText($sheet, "B{$codeRow}", $summary->employee_number_source);
            $this->setText($sheet, "D{$codeRow}", $summary->position_snapshot);
        }

        $sheet->setSelectedCell('A1');

        return $workbook;
    }

    private function assertTemplateHeaders(Worksheet $sheet): void
    {
        $expectedHeaders = [
            'A2' => 'no', 'B2' => 'nama', 'C2' => 'cab', 'D2' => 'divisi',
            'E2' => 'min', 'F2' => 's', 'G2' => 'pla', 'H2' => 'l', 'I2' => 'a',
            'J2' => 'ct', 'K2' => 'bt', 'L2' => 'na', 'M2' => 'no', 'N2' => 'ni',
            'O2' => 'i', 'P2' => 'ck', 'Q2' => 'csh', 'R2' => 'am',
            'S1' => 'jatah', 'T1' => 'sudahdiambil', 'U1' => 'sisacuti',
            'W1' => 'terlambat', 'X1' => 'sakit',
        ];

        foreach ($expectedHeaders as $cell => $expected) {
            $actual = mb_strtolower((string) $sheet->getCell($cell)->getFormattedValue());
            $actual = preg_replace('/[^a-z0-9]/', '', $actual) ?? $actual;

            if ($actual !== $expected) {
                throw new PrivateWorkbookException('Header template XLSX privat tidak sesuai format ekspor yang didukung. Periksa workbook template.');
            }
        }
    }

    private function setText(Worksheet $sheet, string $coordinate, ?string $value): void
    {
        if ($value === null) {
            $sheet->setCellValue($coordinate, null);

            return;
        }

        $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);
    }

    private function setNumeric(Worksheet $sheet, string $coordinate, int|float|string|null $value): void
    {
        if ($value === null || $value === '') {
            $sheet->setCellValue($coordinate, null);

            return;
        }

        $number = (float) $value;
        $sheet->setCellValue($coordinate, floor($number) === $number ? (int) $number : $number);
    }
}
