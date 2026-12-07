<?php

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class SyntheticReferenceWorkbook
{
    public const ROSTER_PATH = 'reference/roster.xlsx';

    public const EXPORT_TEMPLATE_PATH = 'reference/summary-template.xlsx';

    /** @var array<int, array<int, int>> */
    private const EMPLOYEE_MONTHS = [
        1 => [1, 2, 3, 4, 5, 6, 7, 8, 9],
        2 => [1, 2, 3, 4, 5, 6, 7, 8],
        3 => [1, 2, 3, 4, 5, 6, 7],
        4 => [1, 2, 3, 4, 5, 6],
        5 => [1, 2, 3, 4, 5],
        6 => [1, 2, 3, 4],
        7 => [1, 2, 3],
        8 => [1, 2],
        9 => [1, 4, 8],
        10 => [1, 3, 5, 7, 9],
        11 => [2, 6, 9],
    ];

    /** @return array<int, array{employee_number: string, name: string}> */
    public static function employees(): array
    {
        return array_map(fn (int $number): array => [
            'employee_number' => sprintf('UAT%04d', $number),
            'name' => sprintf('Pegawai UAT %02d', $number),
        ], range(1, 11));
    }

    /** @return array<int, int> */
    public static function employeeMonths(int $employeeNumber): array
    {
        return self::EMPLOYEE_MONTHS[$employeeNumber] ?? [];
    }

    public static function create(string $path, bool $invalidExportTemplate = false): string
    {
        $storageRoot = realpath(storage_path());

        if ($storageRoot === false) {
            throw new RuntimeException('The isolated test storage root does not exist.');
        }

        self::assertLexicallyWithinStorage($path, $storageRoot);
        self::createDirectoryWithinStorage(dirname($path), $storageRoot);

        if (file_exists($path)) {
            throw new RuntimeException('Synthetic workbook path already exists; refusing to overwrite it.');
        }

        do {
            $temporaryPath = dirname($path).DIRECTORY_SEPARATOR.'.'.basename($path).'.'.bin2hex(random_bytes(12)).'.tmp';
        } while (file_exists($temporaryPath));

        $workbook = new Spreadsheet;
        $temporaryFileCreated = false;
        $targetFileCreated = false;

        try {
            self::populate($workbook, $invalidExportTemplate);
            (new Xlsx($workbook))->save($temporaryPath);
            $temporaryFileCreated = true;

            if (file_exists($path)) {
                throw new RuntimeException('Synthetic workbook appeared during generation; refusing to overwrite it.');
            }

            if (! rename($temporaryPath, $path)) {
                throw new RuntimeException('Synthetic workbook could not be moved into its isolated test location.');
            }

            $temporaryFileCreated = false;
            $targetFileCreated = true;

            return $path;
        } finally {
            $workbook->disconnectWorksheets();

            if ($temporaryFileCreated && is_file($temporaryPath)) {
                unlink($temporaryPath);
            }

            if (! $targetFileCreated && is_file($path)) {
                unlink($path);
            }
        }
    }

    private static function assertLexicallyWithinStorage(string $path, string $storageRoot): void
    {
        $normalizedRoot = self::normalizePath($storageRoot);
        $normalizedPath = self::normalizePath($path);

        if (! self::pathIsWithin($normalizedPath, $normalizedRoot)) {
            throw new RuntimeException('Synthetic workbook path must remain inside the isolated Laravel storage root.');
        }
    }

    private static function createDirectoryWithinStorage(string $directory, string $storageRoot): void
    {
        $missingDirectories = [];
        $existingParent = $directory;

        while (! is_dir($existingParent)) {
            $missingDirectories[] = $existingParent;
            $parent = dirname($existingParent);

            if ($parent === $existingParent) {
                throw new RuntimeException('Synthetic workbook directory has no existing parent.');
            }

            $existingParent = $parent;
        }

        $realParent = realpath($existingParent);

        if ($realParent === false || ! self::pathIsWithin(self::normalizePath($realParent), self::normalizePath($storageRoot))) {
            throw new RuntimeException('Synthetic workbook directory resolves outside the isolated Laravel storage root.');
        }

        if ($missingDirectories !== [] && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Synthetic workbook directory could not be created.');
        }

        $realDirectory = realpath($directory);

        if ($realDirectory === false || ! self::pathIsWithin(self::normalizePath($realDirectory), self::normalizePath($storageRoot))) {
            throw new RuntimeException('Synthetic workbook directory resolves outside the isolated Laravel storage root.');
        }
    }

    /** @param array<int, array{employee_number: string, name: string}> $employees */
    private static function populate(Spreadsheet $workbook, bool $invalidExportTemplate): void
    {
        $monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agust', 'Sep'];
        $employees = self::employees();

        foreach ($monthNames as $monthIndex => $monthName) {
            $sheet = $monthIndex === 0 ? $workbook->getActiveSheet() : $workbook->createSheet();
            $month = $monthIndex + 1;
            $sheet->setTitle($monthName."'26");
            $sheet->setCellValue('B1', 'ABSENSI '.$monthName.' 2026');

            $headers = [
                'A' => 'No.', 'B' => 'Nama', 'C' => 'Cab.', 'D' => 'Divisi /', 'E' => 'Min.',
                'F' => 'S', 'G' => 'PLA', 'H' => 'L', 'I' => 'A', 'J' => 'CT', 'K' => 'BT',
                'L' => 'NA', 'M' => 'NO', 'N' => 'NI', 'O' => 'I', 'P' => 'CK', 'Q' => 'CSH', 'R' => 'AM',
            ];
            $accumulations = [
                'S' => 'JATAH', 'T' => 'SUDAH DIAMBIL', 'U' => 'SISA CUTI',
                'W' => 'TERLAMBAT', 'X' => 'SAKIT',
            ];

            foreach ($headers as $column => $label) {
                $sheet->setCellValue($column.'2', $label);
            }
            if ($invalidExportTemplate && $sheet->getTitle() === "Sep'26") {
                $sheet->setCellValue('A2', 'Header sintetis tidak valid');
            }
            foreach ($accumulations as $column => $label) {
                $sheet->setCellValue($column.'1', $label);
            }
            $sheet->setCellValue('D3', 'Jabatan');
            $sheet->getColumnDimension('I')->setVisible(false);
            $sheet->getStyle('A4:X4')->getFont()->setBold(true);
            $sheet->getStyle('A5:X5')->getFont()->setItalic(true);

            foreach ($employees as $index => $employee) {
                $employeeNumber = $index + 1;

                if (! in_array($month, self::employeeMonths($employeeNumber), true)) {
                    continue;
                }

                $rowIndex = $sheet->getHighestDataRow();
                $dataRow = max(4, $rowIndex + 1);
                $codeRow = $dataRow + 1;
                $sheet->setCellValue('A'.$dataRow, $index + 1);
                $sheet->setCellValue('B'.$dataRow, $employee['name']);
                $sheet->setCellValue('C'.$dataRow, sprintf('Cabang UAT %02d', $month));
                $sheet->setCellValue('D'.$dataRow, sprintf('Divisi UAT %02d', $month));
                $sheet->setCellValue('D'.$codeRow, sprintf('Jabatan UAT %02d', $month));
                $sheet->setCellValue('B'.$codeRow, $employee['employee_number']);

                foreach (array_keys($headers) as $column) {
                    if (! in_array($column, ['A', 'B', 'C', 'D'], true)) {
                        $sheet->setCellValue($column.$dataRow, $month === 6 && $column === 'E' ? null : 0);
                    }
                }

                foreach (array_keys($accumulations) as $column) {
                    $sheet->setCellValue($column.$dataRow, $column === 'T' ? '=1+1' : 0);
                }
            }
        }

        $emptySheet = $workbook->createSheet();
        $emptySheet->setTitle("Okt'26");
    }

    private static function normalizePath(string $path): string
    {
        return rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }

    private static function pathIsWithin(string $path, string $parent): bool
    {
        $path = self::normalizePath($path);
        $parent = self::normalizePath($parent);

        return strcasecmp($path, $parent) === 0
            || str_starts_with(strtolower($path), strtolower($parent.DIRECTORY_SEPARATOR));
    }
}
