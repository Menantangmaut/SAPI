<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AttendanceSummaryImport;
use App\Models\AttendanceSummaryImportRow;
use App\Models\EmployeeProfile;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use App\Services\AttendanceSummaryWorkbookReader;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\IsolatesLaravelStorage;
use Tests\TestCase;
use Throwable;

class AttendanceSummaryImportTest extends TestCase
{
    use IsolatesLaravelStorage;
    use RefreshDatabase;

    private string $workbookPath;

    private string $syntheticReferencePath;

    private bool $ownsWorkbookPath = false;

    protected function setUp(): void
    {
        try {
            $this->prepareIsolatedStorageEnvironment();
            parent::setUp();
            $this->configureIsolatedFilesystem();
            $this->syntheticReferencePath = $this->createOwnedSyntheticWorkbook();
            $this->workbookPath = storage_path('app/private/import-fixtures/sapi-summary-'.bin2hex(random_bytes(12)).'.xlsx');

            $this->assertPathInsideOwnedStorage($this->workbookPath);
            $fixtureDirectory = dirname($this->workbookPath);

            if (! is_dir($fixtureDirectory) && ! mkdir($fixtureDirectory, 0700, true) && ! is_dir($fixtureDirectory)) {
                throw new \RuntimeException('The isolated import fixture directory could not be created.');
            }

            $this->assertPathInsideOwnedStorage($fixtureDirectory);
            $this->assertFileDoesNotExist($this->workbookPath);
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

    #[Test]
    public function only_administrators_can_open_the_monthly_summary_import_pages(): void
    {
        $this->get(route('admin.attendance-summaries.index'))->assertRedirect(route('login'));

        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        $this->actingAs($employee)->get(route('admin.attendance-summaries.index'))->assertForbidden();

        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $this->actingAs($administrator)->get(route('admin.attendance-summaries.index'))->assertOk();
    }

    #[Test]
    public function it_rejects_non_xlsx_uploads_without_creating_an_import(): void
    {
        $administrator = $this->administrator();

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.imports.store'), [
                'workbook' => UploadedFile::fake()->create('not-an-excel.xlsx', 2, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            ])
            ->assertSessionHasErrors('workbook');

        $this->assertDatabaseCount('attendance_summary_imports', 0);
        $this->assertDatabaseCount('monthly_attendance_summaries', 0);
    }

    #[Test]
    public function it_rejects_zip_entries_that_escape_the_archive_root(): void
    {
        $this->createWorkbook(months: ['Jan' => true]);
        $archive = new \ZipArchive;
        $archive->open($this->workbookPath);
        $archive->addFromString('../outside.xml', '<unsafe/>');
        $archive->close();
        $administrator = $this->administrator();

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.imports.store'), ['workbook' => $this->uploadedWorkbook()])
            ->assertSessionHasErrors('workbook');

        $this->assertDatabaseCount('attendance_summary_imports', 0);
        $this->assertDatabaseCount('attendance_summary_import_rows', 0);
    }

    #[Test]
    public function it_rejects_an_archive_entry_that_exceeds_the_expanded_entry_limit(): void
    {
        $this->createWorkbook(months: ['Jan' => true]);
        $archive = new \ZipArchive;
        $archive->open($this->workbookPath);
        $archive->addFromString('xl/oversized.xml', str_repeat('A', 26 * 1024 * 1024));
        $archive->close();
        $administrator = $this->administrator();

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.imports.store'), ['workbook' => $this->uploadedWorkbook()])
            ->assertSessionHasErrors('workbook');

        $this->assertDatabaseCount('attendance_summary_imports', 0);
        $this->assertDatabaseCount('monthly_attendance_summaries', 0);
    }

    #[Test]
    public function it_reads_january_and_february_headers_and_hidden_alpha_as_distinct_monthly_values(): void
    {
        $this->createWorkbook();
        $beforeHash = hash_file('sha256', $this->workbookPath);
        $read = app(AttendanceSummaryWorkbookReader::class)->read($this->workbookPath);
        $afterHash = hash_file('sha256', $this->workbookPath);

        $this->assertSame($beforeHash, $afterHash);
        $this->assertSame([1, 2], array_column($read['periods'], 'month'));
        $this->assertCount(2, $read['rows']);
        $january = $read['rows'][0];
        $february = $read['rows'][1];

        $this->assertSame('000001', $january['employee_number_source']);
        $this->assertSame(12, $january['monthly_metrics']['late_minutes']);
        $this->assertSame(2, $january['monthly_metrics']['late_count']);
        $this->assertNull($january['monthly_metrics']['alpha_count']);
        $this->assertSame(0, $january['monthly_metrics']['annual_leave_count']);
        $this->assertSame(1, $january['monthly_metrics']['half_day_leave_count']);
        $this->assertSame(1, $february['monthly_metrics']['alpha_count']);
        $this->assertSame(0.5, $february['monthly_metrics']['half_day_leave_count']);
        $this->assertNull($february['monthly_metrics']['late_minutes']);
        $this->assertSame(3, $february['monthly_metrics']['late_count']);
        $this->assertTrue(collect($read['worksheets'])->firstWhere('name', "Okt'26")['empty']);
    }

    #[Test]
    public function administrator_can_preview_map_and_import_without_creating_daily_attendance(): void
    {
        $this->createWorkbook();
        $administrator = $this->administrator();
        $employee = $this->employee('000001', 'Pegawai Database');
        $sourceHash = hash_file('sha256', $this->workbookPath);

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.imports.store'), ['workbook' => $this->uploadedWorkbook()])
            ->assertSessionHasNoErrors();

        $batch = AttendanceSummaryImport::query()->firstOrFail();
        $this->assertSame($administrator->id, $batch->uploaded_by_user_id);
        $this->assertSame('preview', $batch->status);
        $this->assertSame($sourceHash, hash_file('sha256', $this->workbookPath));
        $this->assertSame(2, $batch->rows()->count());
        $this->assertTrue(Storage::disk('local')->exists($batch->stored_path));

        $this->actingAs($administrator)
            ->get(route('admin.attendance-summaries.imports.show', $batch))
            ->assertOk()
            ->assertSee("Okt'26")
            ->assertSee('Sel kosong')
            ->assertSee('Nol eksplisit')
            ->assertSee('Kandidat dengan kode sama')
            ->assertSee('Pegawai Database');

        $row = $batch->rows()->firstOrFail();
        $this->actingAs($administrator)
            ->put(route('admin.attendance-summaries.imports.map', $batch), [
                'mappings' => [$row->id => $employee->id],
            ])
            ->assertSessionHasErrors('confirm_mapping');

        $this->actingAs($administrator)
            ->put(route('admin.attendance-summaries.imports.map', $batch), [
                'mappings' => [$row->id => $employee->id],
                'confirm_mapping' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.imports.confirm', $batch))
            ->assertRedirect(route('admin.attendance-summaries.imports.show', $batch));

        $this->assertDatabaseCount('monthly_attendance_summaries', 2);
        $this->assertDatabaseCount('attendances', 0);
        $this->assertDatabaseHas('monthly_attendance_summaries', [
            'user_id' => $employee->id,
            'employee_number_source' => '000001',
            'month' => 1,
            'year' => 2026,
            'late_minutes' => 12,
            'late_count' => 2,
            'annual_leave_count' => 0,
            'half_day_leave_count' => 1,
            'annual_leave_taken_ytd' => '0.50',
        ]);

        $this->assertSame('completed', $batch->fresh()->status);
        $this->assertSame(2, $batch->fresh()->success_count);
    }

    #[Test]
    public function it_keeps_unmapped_source_codes_without_creating_an_employee_account(): void
    {
        $this->createWorkbook(months: ['Jan' => true]);
        $administrator = $this->administrator();

        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.store'), [
            'workbook' => $this->uploadedWorkbook(),
        ])->assertSessionHasNoErrors();

        $batch = AttendanceSummaryImport::query()->firstOrFail();
        $row = $batch->rows()->firstOrFail();
        $this->assertSame('unmapped', $row->validation_status);
        $this->assertSame('000001', $row->employee_number_source);
        $this->assertSame(0, User::query()->where('role', UserRole::Employee->value)->count());

        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.confirm', $batch));

        $summary = MonthlyAttendanceSummary::query()->firstOrFail();
        $this->assertNull($summary->user_id);
        $this->assertSame('000001', $summary->employee_number_source);
        $this->assertSame('Pegawai Contoh 1', $summary->employee_name_snapshot);
        $this->assertSame('JKT', $summary->branch_snapshot);
        $this->assertSame('Sales', $summary->department_snapshot);
        $this->assertSame(0, User::query()->where('role', UserRole::Employee->value)->count());

        $this->actingAs($administrator)
            ->get(route('admin.attendance-summaries.index'))
            ->assertOk()
            ->assertSee('Pegawai Contoh 1')
            ->assertSee('000001')
            ->assertSee('JKT')
            ->assertSee('Belum Dipetakan');

        $employee = User::factory()->create(['name' => 'Pegawai Baru Terdaftar', 'role' => UserRole::Employee->value]);
        EmployeeProfile::query()->create(['user_id' => $employee->id, 'employee_number' => '000001']);
        $this->actingAs($administrator)
            ->put(route('admin.attendance-summaries.imports.map', $batch), [
                'mappings' => [$row->id => $employee->id],
                'confirm_mapping' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('monthly_attendance_summaries', [
            'id' => $summary->id,
            'user_id' => $employee->id,
            'employee_number_source' => '000001',
        ]);
        $this->assertDatabaseHas('attendance_summary_import_rows', [
            'id' => $row->id,
            'validation_status' => 'imported',
            'mapped_by_user_id' => $administrator->id,
        ]);
        $this->assertNotEmpty($row->fresh()->mapping_history);
        $this->assertSame('000001', $employee->employeeProfile->fresh()->employee_number);
        $this->assertSame($administrator->id, $row->fresh()->mapped_by_user_id);
        $this->assertNotEmpty($row->fresh()->mapping_history[0]['changed_at']);
        $this->actingAs($administrator)
            ->get(route('admin.attendance-summaries.imports.show', $batch))
            ->assertOk()
            ->assertSee('Pegawai Baru Terdaftar')
            ->assertSee('perubahan. Terakhir oleh');
    }

    #[Test]
    public function administrator_can_map_after_import_only_to_a_profile_with_the_exact_source_code(): void
    {
        $this->createWorkbook(months: ['Jan' => true]);
        $administrator = $this->administrator();
        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.store'), [
            'workbook' => $this->uploadedWorkbook(),
        ])->assertSessionHasNoErrors();

        $batch = AttendanceSummaryImport::query()->firstOrFail();
        $row = $batch->rows()->firstOrFail();
        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.confirm', $batch));
        $summary = MonthlyAttendanceSummary::query()->firstOrFail();
        $employee = User::factory()->create(['name' => 'Pegawai Database', 'role' => UserRole::Employee->value]);
        $profile = EmployeeProfile::query()->create(['user_id' => $employee->id, 'employee_number' => '000003']);

        $this->actingAs($administrator)
            ->put(route('admin.attendance-summaries.imports.map', $batch), [
                'mappings' => [$row->id => $employee->id],
                'confirm_mapping' => '1',
            ])
            ->assertSessionHasErrors('mappings');

        $this->assertNull($summary->fresh()->user_id);
        $profile->update(['employee_number' => '000001']);

        $this->actingAs($administrator)
            ->put(route('admin.attendance-summaries.imports.map', $batch), [
                'mappings' => [$row->id => $employee->id],
                'confirm_mapping' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance_summary_import_rows', [
            'id' => $row->id,
            'mapped_user_id' => $employee->id,
            'validation_status' => 'imported',
            'mapped_by_user_id' => $administrator->id,
        ]);
        $this->assertSame('000001', $employee->employeeProfile->fresh()->employee_number);
        $this->assertSame($employee->id, $summary->fresh()->user_id);

        $this->actingAs($administrator)
            ->get(route('admin.attendance-summaries.imports.show', $batch))
            ->assertOk()
            ->assertSee('Pegawai Database')
            ->assertSee('perubahan. Terakhir oleh');
    }

    #[Test]
    public function it_marks_duplicate_employee_period_rows_and_skips_them(): void
    {
        $this->createWorkbook(duplicateEmployee: true, months: ['Jan' => true]);
        $administrator = $this->administrator();

        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.store'), [
            'workbook' => $this->uploadedWorkbook(),
        ])->assertSessionHasNoErrors();

        $batch = AttendanceSummaryImport::query()->firstOrFail();
        $this->assertSame(2, $batch->rows()->where('validation_status', 'duplicate')->count());

        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.confirm', $batch));

        $this->assertDatabaseCount('monthly_attendance_summaries', 0);
        $this->assertSame(2, $batch->fresh()->skipped_count);
        $this->assertSame('complete_with_issues', $batch->fresh()->status);
    }

    #[Test]
    public function it_does_not_import_a_code_and_period_twice_after_an_existing_summary_is_saved(): void
    {
        $this->createWorkbook(months: ['Jan' => true]);
        $administrator = $this->administrator();
        $this->employee('000001', 'Pegawai Database');
        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.store'), [
            'workbook' => $this->uploadedWorkbook(),
        ])->assertSessionHasNoErrors();
        $firstBatch = AttendanceSummaryImport::query()->firstOrFail();
        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.confirm', $firstBatch));

        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.store'), [
            'workbook' => $this->uploadedWorkbook(),
        ])->assertSessionHasNoErrors();
        $secondBatch = AttendanceSummaryImport::query()->latest('id')->firstOrFail();
        $this->assertSame('duplicate', $secondBatch->rows()->firstOrFail()->validation_status);

        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.confirm', $secondBatch));

        $this->assertDatabaseCount('monthly_attendance_summaries', 1);
        $this->assertSame(1, $secondBatch->fresh()->skipped_count);
    }

    #[Test]
    public function it_recalculates_year_to_date_values_by_employee_code_when_rows_move_between_sheets(): void
    {
        $this->createWorkbook(duplicateEmployee: true);
        $this->swapFebruaryBlocksAndAssignDistinctCodes();
        $administrator = $this->administrator();
        $firstEmployee = $this->employee('000001', 'Pegawai Contoh 1');
        $secondEmployee = $this->employee('000002', 'Pegawai Contoh 2');

        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.store'), [
            'workbook' => $this->uploadedWorkbook(),
        ])->assertSessionHasNoErrors();
        $batch = AttendanceSummaryImport::query()->firstOrFail();
        $mappings = $batch->rows()->get()->mapWithKeys(fn (AttendanceSummaryImportRow $row): array => [
            $row->id => $row->employee_number_source === '000001' ? $firstEmployee->id : $secondEmployee->id,
        ])->all();
        $this->actingAs($administrator)
            ->put(route('admin.attendance-summaries.imports.map', $batch), [
                'mappings' => $mappings,
                'confirm_mapping' => '1',
            ])
            ->assertSessionHasNoErrors();
        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.confirm', $batch));

        $firstFebruarySummary = MonthlyAttendanceSummary::query()
            ->where('year', 2026)
            ->where('month', 2)
            ->where('employee_number_source', '000001')
            ->firstOrFail();
        $secondFebruarySummary = MonthlyAttendanceSummary::query()
            ->where('year', 2026)
            ->where('month', 2)
            ->where('employee_number_source', '000002')
            ->firstOrFail();

        $this->assertSame($firstEmployee->id, $firstFebruarySummary->user_id);
        $this->assertSame($secondEmployee->id, $secondFebruarySummary->user_id);
        $this->assertEqualsWithDelta(5.0, (float) $firstFebruarySummary->late_ytd_count, 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $secondFebruarySummary->late_ytd_count, 0.001);
    }

    #[Test]
    public function confirmation_rolls_back_all_summary_rows_if_a_database_insert_fails(): void
    {
        $this->createWorkbook();
        $administrator = $this->administrator();
        $this->employee('000001', 'Pegawai Database');
        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.store'), [
            'workbook' => $this->uploadedWorkbook(),
        ])->assertSessionHasNoErrors();
        $batch = AttendanceSummaryImport::query()->firstOrFail();

        DB::unprepared("CREATE TRIGGER fail_summary_insert BEFORE INSERT ON monthly_attendance_summaries BEGIN SELECT RAISE(ABORT, 'forced test failure'); END");
        $this->withoutExceptionHandling();

        $failed = false;
        try {
            $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.confirm', $batch));
            $this->fail('Expected the database trigger to abort the import transaction.');
        } catch (QueryException) {
            $failed = true;
            DB::unprepared('DROP TRIGGER fail_summary_insert');
        }

        $this->assertTrue($failed);
        $this->assertDatabaseCount('monthly_attendance_summaries', 0);
        $this->assertSame('preview', $batch->fresh()->status);
        $this->assertSame(2, AttendanceSummaryImportRow::query()->where('import_id', $batch->id)->count());
    }

    #[Test]
    public function it_reads_the_synthetic_reference_workbook_without_changing_it(): void
    {
        $path = $this->syntheticReferencePath;

        $beforeHash = hash_file('sha256', $path);
        $workbook = app(AttendanceSummaryWorkbookReader::class)->read($path);
        $afterHash = hash_file('sha256', $path);

        $this->assertSame($beforeHash, $afterHash);
        $this->assertCount(10, $workbook['worksheets']);
        $this->assertCount(55, $workbook['rows']);
        $this->assertSame(range(1, 9), array_column($workbook['periods'], 'month'));
        $this->assertTrue(collect($workbook['worksheets'])->firstWhere('name', "Okt'26")['empty']);
        $this->assertSame([10, 9, 8, 7, 6, 5, 4, 3, 3, 0], array_column($workbook['worksheets'], 'employee_count'));
        $this->assertSame(
            ['UAT0001', 'UAT0010', 'UAT0011'],
            collect($workbook['rows'])->where('month', 9)->pluck('employee_number_source')->values()->all(),
        );
        $this->assertTrue(collect($workbook['rows'])->contains(fn (array $row): bool => is_string($row['source_accumulations']['annual_leave_taken_source']['formula'] ?? null)
            && array_key_exists('cached_value', $row['source_accumulations']['annual_leave_taken_source'])));
        $juneRows = collect($workbook['rows'])->where('month', 6);
        $this->assertCount(5, $juneRows);
        $this->assertTrue($juneRows->every(fn (array $row): bool => $row['monthly_metrics']['late_minutes'] === null));
        $this->assertTrue($juneRows->contains(fn (array $row): bool => $row['monthly_metrics']['late_count'] !== null));
    }

    #[Test]
    public function it_imports_all_synthetic_reference_months_into_the_separate_summary_tables_in_the_test_database(): void
    {
        $path = $this->syntheticReferencePath;

        $administrator = $this->administrator();
        $beforeHash = hash_file('sha256', $path);
        $file = new UploadedFile(
            $path,
            'rekap-sintetis.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            UPLOAD_ERR_OK,
            true,
        );

        $this->actingAs($administrator)
            ->post(route('admin.attendance-summaries.imports.store'), ['workbook' => $file])
            ->assertSessionHasNoErrors();

        $batch = AttendanceSummaryImport::query()->firstOrFail();
        $this->assertSame(55, $batch->rows()->count());
        $this->assertSame(55, $batch->rows()->where('validation_status', 'unmapped')->count());
        $this->assertSame(0, User::query()->where('role', UserRole::Employee->value)->count());
        $this->actingAs($administrator)->post(route('admin.attendance-summaries.imports.confirm', $batch));

        $this->assertSame('completed', $batch->fresh()->status);
        $this->assertSame(55, $batch->fresh()->success_count);
        $this->assertSame(0, $batch->fresh()->failure_count);
        $this->assertSame(0, $batch->fresh()->skipped_count);
        $this->assertDatabaseCount('monthly_attendance_summaries', 55);
        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame($beforeHash, hash_file('sha256', $path));
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => UserRole::Administrator->value]);
    }

    private function employee(string $employeeNumber, string $name): User
    {
        $employee = User::factory()->create(['name' => $name, 'role' => UserRole::Employee->value]);
        EmployeeProfile::query()->create([
            'user_id' => $employee->id,
            'employee_number' => $employeeNumber,
            'employment_status' => 'tetap',
        ]);

        return $employee;
    }

    /** @param array<string, bool> $months */
    private function createWorkbook(bool $duplicateEmployee = false, array $months = ['Jan' => true, 'Feb' => true]): void
    {
        $workbook = new Spreadsheet;
        $monthsToBuild = $months;
        $firstName = array_key_first($monthsToBuild) ?? 'Jan';
        $january = $workbook->getActiveSheet();
        $january->setTitle($firstName."'26");
        $this->populateSheet($january, $firstName, 2026, true, $duplicateEmployee);

        foreach (array_keys($monthsToBuild) as $monthName) {
            if ($monthName === $firstName) {
                continue;
            }

            $worksheet = $workbook->createSheet();
            $worksheet->setTitle($monthName."'26");
            $this->populateSheet($worksheet, $monthName, 2026, false, $duplicateEmployee);
        }

        $empty = $workbook->createSheet();
        $empty->setTitle("Okt'26");
        $this->saveOwnedWorkbook($workbook);
        $workbook->disconnectWorksheets();
    }

    private function populateSheet(Worksheet $sheet, string $monthName, int $year, bool $january, bool $duplicateEmployee): void
    {
        $sheet->setCellValue('B1', 'ABSENSI '.$monthName.' '.$year);
        if ($january) {
            $headers = ['A' => 'No.', 'B' => 'Nama', 'C' => 'Cab.', 'D' => 'Divisi /', 'E' => 'Min.', 'F' => 'S', 'G' => 'PLA', 'H' => 'L', 'I' => 'CT', 'J' => 'BT', 'K' => 'NA', 'L' => 'NO', 'M' => 'NI', 'N' => 'I', 'O' => 'CK', 'P' => 'CSH', 'Q' => 'AM'];
            $summary = ['R' => 'JATAH', 'S' => 'SUDAH DIAMBIL', 'T' => 'SISA CUTI', 'V' => 'TERLAMBAT', 'W' => 'SAKIT'];
        } else {
            $headers = ['A' => 'No.', 'B' => 'Nama', 'C' => 'Cab.', 'D' => 'Divisi /', 'E' => 'Min.', 'F' => 'S', 'G' => 'PLA', 'H' => 'L', 'I' => 'A', 'J' => 'CT', 'K' => 'BT', 'L' => 'NA', 'M' => 'NO', 'N' => 'NI', 'O' => 'I', 'P' => 'CK', 'Q' => 'CSH', 'R' => 'AM'];
            $summary = ['S' => 'JATAH', 'T' => 'SUDAH DIAMBIL', 'U' => 'SISA CUTI', 'W' => 'TERLAMBAT', 'X' => 'SAKIT'];
            $sheet->getColumnDimension('I')->setVisible(false);
        }

        foreach ($headers as $column => $label) {
            $sheet->setCellValue($column.'2', $label);
        }
        foreach ($summary as $column => $label) {
            $sheet->setCellValue($column.'1', $label);
        }
        $sheet->setCellValue('D3', 'Jabatan');

        $this->populateEmployeeBlock($sheet, $january, 4, 1);
        if ($duplicateEmployee) {
            $this->populateEmployeeBlock($sheet, $january, 6, 2);
        }
    }

    private function populateEmployeeBlock(Worksheet $sheet, bool $january, int $row, int $number): void
    {
        $sheet->setCellValue('A'.$row, $number);
        $sheet->setCellValue('B'.$row, 'Pegawai Contoh '.$number);
        $sheet->setCellValue('C'.$row, 'JKT');
        $sheet->setCellValue('D'.$row, 'Sales');
        $sheet->setCellValue('D'.($row + 1), 'Sales Executive');
        $sheet->setCellValue('B'.($row + 1), '000001');

        if ($january) {
            $values = ['E' => 12, 'F' => 1, 'G' => 0, 'H' => 2, 'I' => 0, 'P' => 1];
            $summary = ['R' => 3, 'S' => 0.5, 'T' => 2.5, 'V' => 2, 'W' => 1];
        } else {
            $values = ['F' => 0, 'G' => 0, 'H' => 3, 'I' => 1, 'J' => 1, 'K' => 0, 'L' => 0, 'M' => 0, 'N' => 0, 'O' => 0, 'P' => 0, 'Q' => 0.5, 'R' => 0];
            $summary = ['S' => 3, 'T' => 2, 'U' => 1, 'W' => 5, 'X' => 1];
        }

        foreach ($values as $column => $value) {
            $sheet->setCellValue($column.$row, $value);
        }
        foreach ($summary as $column => $value) {
            $sheet->setCellValue($column.$row, $value);
        }
    }

    private function uploadedWorkbook(): UploadedFile
    {
        return new UploadedFile(
            $this->workbookPath,
            'rekap-uji.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            UPLOAD_ERR_OK,
            true,
        );
    }

    private function swapFebruaryBlocksAndAssignDistinctCodes(): void
    {
        $workbook = IOFactory::load($this->workbookPath);
        $january = $workbook->getSheetByNameOrThrow("Jan'26");
        $february = $workbook->getSheetByNameOrThrow("Feb'26");
        $january->setCellValue('B7', '000002');

        $firstBlock = [];
        $secondBlock = [];
        for ($row = 4; $row <= 5; $row++) {
            for ($column = 1; $column <= 24; $column++) {
                $firstBlock[$row - 4][$column] = $february->getCell([$column, $row])->getValue();
            }
        }
        for ($row = 6; $row <= 7; $row++) {
            for ($column = 1; $column <= 24; $column++) {
                $secondBlock[$row - 6][$column] = $february->getCell([$column, $row])->getValue();
            }
        }

        for ($rowOffset = 0; $rowOffset < 2; $rowOffset++) {
            for ($column = 1; $column <= 24; $column++) {
                $february->getCell([$column, 4 + $rowOffset])->setValue($secondBlock[$rowOffset][$column]);
                $february->getCell([$column, 6 + $rowOffset])->setValue($firstBlock[$rowOffset][$column]);
            }
        }

        $february->setCellValue('B5', '000002');
        $february->setCellValue('B7', '000001');
        $january->setCellValue('H4', 2);
        $january->setCellValue('H6', 5);
        $february->setCellValue('H4', 1);
        $february->setCellValue('H6', 3);

        $this->saveOwnedWorkbook($workbook);
        $workbook->disconnectWorksheets();
    }

    private function saveOwnedWorkbook(Spreadsheet $workbook): void
    {
        if (file_exists($this->workbookPath) && ! $this->ownsWorkbookPath) {
            throw new \RuntimeException('Refusing to overwrite a workbook not created by this test.');
        }

        $temporaryPath = $this->workbookPath.'.'.bin2hex(random_bytes(12)).'.tmp';

        try {
            (new Xlsx($workbook))->save($temporaryPath);

            if (file_exists($this->workbookPath)) {
                if (! $this->ownsWorkbookPath || ! unlink($this->workbookPath)) {
                    throw new \RuntimeException('Refusing to replace a workbook not owned by this test.');
                }
            }

            if (! rename($temporaryPath, $this->workbookPath)) {
                throw new \RuntimeException('The synthetic import workbook could not be moved into place.');
            }

            $this->ownsWorkbookPath = true;
            $this->registerOwnedFixtureFile($this->workbookPath);
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }
}
