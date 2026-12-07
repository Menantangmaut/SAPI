<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\AttendanceSummaryImport;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Support\IsolatesLaravelStorage;
use Tests\Support\SyntheticReferenceWorkbook;
use Tests\TestCase;
use Throwable;

class MonthlyAttendanceSummaryExportTest extends TestCase
{
    use IsolatesLaravelStorage;
    use RefreshDatabase;

    private string $syntheticTemplatePath;

    protected function setUp(): void
    {
        try {
            $this->prepareIsolatedStorageEnvironment();
            parent::setUp();
            $this->configureIsolatedFilesystem();
            $this->configurePrivateStorageRoot('phase14-private-root');
            config(['filesystems.private_workbooks.export_template' => SyntheticReferenceWorkbook::EXPORT_TEMPLATE_PATH]);
            $this->syntheticTemplatePath = $this->createOwnedSyntheticWorkbook(
                Storage::disk('local')->path(SyntheticReferenceWorkbook::EXPORT_TEMPLATE_PATH),
            );
        } catch (Throwable $exception) {
            $this->cleanupIsolatedStorage();

            throw $exception;
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->cleanupIsolatedStorage();
        }
    }

    public function test_administrator_downloads_a_single_period_with_imported_and_manual_records(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $import = AttendanceSummaryImport::factory()->create(['uploaded_by_user_id' => $administrator->id]);
        $imported = MonthlyAttendanceSummary::factory()->create([
            'source_import_id' => $import->id,
            'employee_number_source' => '000 15',
            'employee_name_snapshot' => 'Snapshot Import',
            'month' => 1,
            'year' => 2027,
        ]);
        $manual = MonthlyAttendanceSummary::factory()->create([
            'source_import_id' => null,
            'employee_number_source' => '000 21',
            'employee_name_snapshot' => 'Snapshot Manual',
            'month' => 1,
            'year' => 2027,
        ]);
        MonthlyAttendanceSummary::factory()->create([
            'employee_number_source' => 'OTHER-PERIOD',
            'employee_name_snapshot' => 'Tidak Boleh Ikut',
            'month' => 2,
            'year' => 2027,
        ]);
        Attendance::factory()->create(['attendance_date' => '2027-01-04']);
        $importedBefore = $imported->fresh()->toArray();
        $manualBefore = $manual->fresh()->toArray();
        $attendanceCount = Attendance::query()->count();

        $response = $this->actingAs($administrator)->get(route('admin.attendance-summaries.export', [
            'month' => 1,
            'year' => 2027,
        ]));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('Rekap_Absensi_Januari_2027.xlsx', $response->headers->get('Content-Disposition'));

        $workbook = $this->readWorkbook($response->streamedContent());
        $this->assertSame(1, $workbook->getSheetCount());
        $sheet = $workbook->getActiveSheet();
        $this->assertSame("Jan'27", $sheet->getTitle());
        $this->assertSame('Absensi Januari 2027', $sheet->getCell('B1')->getValue());
        $this->assertSame('Snapshot Import', $sheet->getCell('B4')->getValue());
        $this->assertSame('Snapshot Manual', $sheet->getCell('B6')->getValue());
        $this->assertSame('000 15', $sheet->getCell('B5')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B5')->getDataType());
        $this->assertSame('000 21', $sheet->getCell('B7')->getValue());
        $this->assertNull($sheet->getCell('B8')->getValue());
        $this->assertTrue($sheet->getStyle('A4')->getFont()->getBold());
        $this->assertTrue($sheet->getStyle('A5')->getFont()->getItalic());
        $this->assertTrue(Storage::disk('local')->exists(SyntheticReferenceWorkbook::EXPORT_TEMPLATE_PATH));
        $this->assertFalse(Storage::disk('public')->exists(SyntheticReferenceWorkbook::EXPORT_TEMPLATE_PATH));
        $this->assertFalse(config('filesystems.disks.local.serve'));

        $this->assertSame($importedBefore, $imported->fresh()->toArray());
        $this->assertSame($manualBefore, $manual->fresh()->toArray());
        $this->assertSame($attendanceCount, Attendance::query()->count());
        $this->assertSame(3, MonthlyAttendanceSummary::query()->count());
        $workbook->disconnectWorksheets();
    }

    public function test_missing_template_returns_a_safe_informative_error(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create(['month' => 1, 'year' => 2027]);
        $this->assertTrue($this->cleanupOwnedFixturePath($this->syntheticTemplatePath));

        $response = $this->actingAs($administrator)->get(route('admin.attendance-summaries.export', [
            'month' => 1,
            'year' => 2027,
        ]));

        $response->assertRedirect(route('admin.attendance-summaries.index', ['month' => 1, 'year' => 2027]))
            ->assertSessionHas('error', function (string $message): bool {
                $this->assertStringContainsString('Template XLSX ekspor belum tersedia', $message);
                $this->assertStringNotContainsString($this->ownedTestStorageRoot, $message);

                return true;
            });
    }

    public function test_unreadable_template_format_returns_a_safe_error(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create(['month' => 1, 'year' => 2027]);
        $this->assertTrue($this->cleanupOwnedFixturePath($this->syntheticTemplatePath));
        file_put_contents($this->syntheticTemplatePath, 'not a workbook', LOCK_EX);
        $this->registerOwnedFixtureFile($this->syntheticTemplatePath);

        $response = $this->actingAs($administrator)->get(route('admin.attendance-summaries.export', [
            'month' => 1,
            'year' => 2027,
        ]));

        $response->assertRedirect(route('admin.attendance-summaries.index', ['month' => 1, 'year' => 2027]))
            ->assertSessionHas('error', function (string $message): bool {
                $this->assertStringContainsString('Template XLSX privat tidak dapat dibaca', $message);
                $this->assertStringNotContainsString($this->ownedTestStorageRoot, $message);

                return true;
            });
    }

    public function test_template_with_unsupported_headers_returns_a_safe_error(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create(['month' => 1, 'year' => 2027]);
        $invalidTemplatePath = Storage::disk('local')->path('reference/invalid-template.xlsx');
        SyntheticReferenceWorkbook::create($invalidTemplatePath, invalidExportTemplate: true);
        $this->registerOwnedFixtureFile($invalidTemplatePath);
        config(['filesystems.private_workbooks.export_template' => 'reference/invalid-template.xlsx']);

        $response = $this->actingAs($administrator)->get(route('admin.attendance-summaries.export', [
            'month' => 1,
            'year' => 2027,
        ]));

        $response->assertRedirect(route('admin.attendance-summaries.index', ['month' => 1, 'year' => 2027]))
            ->assertSessionHas('error', function (string $message): bool {
                $this->assertStringContainsString('Header template XLSX privat tidak sesuai', $message);
                $this->assertStringNotContainsString($this->ownedTestStorageRoot, $message);

                return true;
            });
    }

    public function test_employee_cannot_access_the_administrator_export_endpoint(): void
    {
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);

        $this->actingAs($employee)
            ->get(route('admin.attendance-summaries.export', ['month' => 1, 'year' => 2027]))
            ->assertForbidden();
    }

    public function test_empty_period_returns_a_clear_message_without_a_download(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);

        $this->actingAs($administrator)
            ->get(route('admin.attendance-summaries.export', ['month' => 7, 'year' => 2027]))
            ->assertRedirect(route('admin.attendance-summaries.index', ['month' => 7, 'year' => 2027]))
            ->assertSessionHas('error', 'Belum ada rekap absensi untuk Juli 2027.');
    }

    public function test_export_preserves_null_zero_fractional_values_and_source_header_order(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create([
            'employee_number_source' => '007 03',
            'month' => 4,
            'year' => 2027,
            'late_minutes' => 0,
            'sick_count' => null,
            'early_departure_count' => 0.5,
            'late_count' => 0,
            'annual_leave_count' => 0,
            'business_trip_count' => null,
            'annual_leave_entitlement_snapshot' => 0,
            'annual_leave_taken_ytd' => 0.5,
            'annual_leave_balance_ytd' => null,
            'late_ytd_count' => 0,
            'sick_ytd_count' => 0.5,
        ]);

        $response = $this->actingAs($administrator)->get(route('admin.attendance-summaries.export', [
            'month' => 4,
            'year' => 2027,
        ]));
        $workbook = $this->readWorkbook($response->streamedContent());
        $sheet = $workbook->getActiveSheet();

        $this->assertSame([
            'No.', 'Nama', 'Cab.', 'Divisi /', 'Min.', 'S', 'PLA', 'L', 'A', 'CT', 'BT',
            'NA', 'NO', 'NI', 'I', 'CK', 'CSH', 'AM',
        ], array_map(fn (int $column): string => (string) $sheet->getCell([$column, 2])->getValue(), range(1, 18)));
        $this->assertSame('007 03', $sheet->getCell('B5')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B5')->getDataType());
        $this->assertSame(0, $sheet->getCell('E4')->getValue());
        $this->assertNull($sheet->getCell('F4')->getValue());
        $this->assertSame(0.5, $sheet->getCell('G4')->getValue());
        $this->assertSame(0, $sheet->getCell('H4')->getValue());
        $this->assertSame(0, $sheet->getCell('S4')->getValue());
        $this->assertSame(0.5, $sheet->getCell('T4')->getValue());
        $this->assertNull($sheet->getCell('U4')->getValue());
        $this->assertSame(0, $sheet->getCell('W4')->getValue());
        $this->assertSame(0.5, $sheet->getCell('X4')->getValue());
        $this->assertSame(0, Attendance::query()->count());
        $this->assertSame(1, MonthlyAttendanceSummary::query()->count());
        $formulaCells = [];
        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            for ($column = 1; $column <= 24; $column++) {
                $cell = $sheet->getCell([$column, $row]);
                if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                    $formulaCells[] = $cell->getCoordinate();
                }
            }
        }
        $this->assertSame([], $formulaCells);
        $workbook->disconnectWorksheets();
    }

    /** Load the streamed XLSX bytes through PhpSpreadsheet. */
    private function readWorkbook(string $content): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'sapi-export-test-');
        file_put_contents($path, $content);

        try {
            return IOFactory::createReader('Xlsx')->load($path);
        } finally {
            unlink($path);
        }
    }
}
