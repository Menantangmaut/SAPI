<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\EmployeeAccountAuditLog;
use App\Models\EmployeeProfile;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use App\Services\EmployeeRosterProvisioningService;
use App\Services\HistoricalSummaryMappingService;
use App\Support\PrivateWorkbookStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\Support\IsolatesLaravelStorage;
use Tests\Support\SyntheticReferenceWorkbook;
use Tests\TestCase;
use Throwable;

class EmployeeAccountProvisioningTest extends TestCase
{
    use IsolatesLaravelStorage;
    use RefreshDatabase;

    private string $syntheticWorkbookPath;

    protected function setUp(): void
    {
        try {
            $this->prepareIsolatedStorageEnvironment();
            parent::setUp();
            $this->configureIsolatedFilesystem();
            $this->configurePrivateStorageRoot('phase14-private-root');
            config(['filesystems.private_workbooks.roster' => SyntheticReferenceWorkbook::ROSTER_PATH]);
            $this->syntheticWorkbookPath = $this->createOwnedSyntheticWorkbook();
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

    public function test_roster_reads_eleven_exact_codes_and_latest_available_snapshots(): void
    {
        $resolvedWorkbookPath = app(PrivateWorkbookStorage::class)->resolve(
            (string) config('filesystems.private_workbooks.roster'),
            'roster',
        );
        $this->assertSame(realpath($this->syntheticWorkbookPath), $resolvedWorkbookPath);

        $roster = app(EmployeeRosterProvisioningService::class)->roster();

        $this->assertCount(11, $roster);
        $this->assertSame('UAT0001', $roster[0]['employee_number']);
        $this->assertSame('2026-09', $roster[0]['latest_period']);
        $this->assertSame(9, $roster[0]['workbook_month_count']);
        $this->assertSame(array_column(SyntheticReferenceWorkbook::employees(), 'employee_number'), array_column($roster, 'employee_number'));

        $expectedLatestSnapshots = [
            'UAT0001' => ['2026-09', 9],
            'UAT0002' => ['2026-08', 8],
            'UAT0003' => ['2026-07', 7],
            'UAT0004' => ['2026-06', 6],
            'UAT0005' => ['2026-05', 5],
            'UAT0006' => ['2026-04', 4],
            'UAT0007' => ['2026-03', 3],
            'UAT0008' => ['2026-02', 2],
            'UAT0009' => ['2026-08', 3],
            'UAT0010' => ['2026-09', 5],
            'UAT0011' => ['2026-09', 3],
        ];

        foreach ($roster as $index => $employee) {
            [$latestPeriod, $monthCount] = $expectedLatestSnapshots[$employee['employee_number']];
            $latestMonth = (int) substr($latestPeriod, -2);
            $this->assertSame(sprintf('Pegawai UAT %02d', $index + 1), $employee['name']);
            $this->assertSame(sprintf('Cabang UAT %02d', $latestMonth), $employee['branch']);
            $this->assertSame(sprintf('Divisi UAT %02d', $latestMonth), $employee['department']);
            $this->assertSame(sprintf('Jabatan UAT %02d', $latestMonth), $employee['position']);
            $this->assertSame($latestPeriod, $employee['latest_period']);
            $this->assertSame($monthCount, $employee['workbook_month_count']);
        }
    }

    public function test_missing_roster_workbook_returns_a_safe_informative_error(): void
    {
        $this->assertTrue($this->cleanupOwnedFixturePath($this->syntheticWorkbookPath));

        try {
            app(EmployeeRosterProvisioningService::class)->roster();
            $this->fail('A missing roster workbook must be rejected.');
        } catch (ValidationException $exception) {
            $message = $exception->errors()['roster'][0];

            $this->assertStringContainsString('tidak dapat dibaca', $message);
            $this->assertStringNotContainsString($this->ownedTestStorageRoot, $message);
            $this->assertSame(0, User::query()->count());
        }
    }

    public function test_unsupported_roster_workbook_format_returns_a_safe_error(): void
    {
        $this->assertTrue($this->cleanupOwnedFixturePath($this->syntheticWorkbookPath));
        file_put_contents($this->syntheticWorkbookPath, 'not a workbook', LOCK_EX);
        $this->registerOwnedFixtureFile($this->syntheticWorkbookPath);

        try {
            app(EmployeeRosterProvisioningService::class)->roster();
            $this->fail('An unsupported roster workbook must be rejected.');
        } catch (ValidationException $exception) {
            $message = $exception->errors()['roster'][0];

            $this->assertStringContainsString('tidak dapat dibaca', $message);
            $this->assertStringNotContainsString($this->ownedTestStorageRoot, $message);
            $this->assertSame(0, User::query()->count());
        }
    }

    public function test_administrator_provisions_unique_pending_accounts_with_hashed_passwords(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);

        $response = $this->actingAs($administrator)->post(route('admin.employee-accounts.provision'));

        $credentials = [];
        $response->assertOk()
            ->assertViewIs('admin.employee-accounts.credentials')
            ->assertViewHas('credentials', function (array $viewCredentials) use (&$credentials): bool {
                $credentials = $viewCredentials;

                return count($viewCredentials) === 11;
            });
        $this->assertSame(11, User::query()->where('role', UserRole::Employee->value)->count());
        $this->assertSame(11, EmployeeProfile::query()->count());
        $this->assertSame(0, Attendance::query()->count());

        $employees = User::query()->where('role', UserRole::Employee->value)->with('employeeProfile')->get();
        $this->assertSame(11, $employees->pluck('password')->unique()->count());

        foreach ($employees as $employee) {
            $this->assertNull($employee->email);
            $this->assertFalse($employee->is_active);
            $this->assertTrue($employee->must_change_password);
            $this->assertNull($employee->activated_at);
            $this->assertNotSame('password', $employee->password);
            $credential = collect($credentials)->firstWhere('employee_number', $employee->employeeProfile->employee_number);
            $this->assertNotNull($credential);
            $this->assertTrue(Hash::check($credential['temporary_password'], $employee->password));
        }

        $this->assertSame(array_column(SyntheticReferenceWorkbook::employees(), 'employee_number'), $employees->map(fn (User $employee): string => $employee->employeeProfile->employee_number)->sort()->values()->all());
        foreach ($employees as $employee) {
            $employeeNumber = (int) substr($employee->employeeProfile->employee_number, -4);
            $latestMonth = max(SyntheticReferenceWorkbook::employeeMonths($employeeNumber));
            $this->assertSame(sprintf('Cabang UAT %02d', $latestMonth), $employee->employeeProfile->branch);
            $this->assertSame(sprintf('Divisi UAT %02d', $latestMonth), $employee->employeeProfile->department->name);
            $this->assertSame(sprintf('Jabatan UAT %02d', $latestMonth), $employee->employeeProfile->position);
            $this->assertSame(sprintf('Pegawai UAT %02d', (int) substr($employee->employeeProfile->employee_number, -2)), $employee->name);
        }
    }

    public function test_provisioning_is_idempotent_and_keeps_administrator_unchanged(): void
    {
        $administrator = User::factory()->create([
            'role' => UserRole::Administrator->value,
            'email' => 'root@example.test',
            'password' => 'AdminSecure123',
        ]);

        $this->actingAs($administrator)->post(route('admin.employee-accounts.provision'))->assertOk();
        $this->post(route('admin.employee-accounts.provision'))
            ->assertRedirect(route('admin.employee-accounts.index'));

        $this->assertSame(12, User::query()->count());
        $this->assertSame('root@example.test', $administrator->fresh()->email);
        $this->assertSame(UserRole::Administrator->value, $administrator->fresh()->role);
        $this->assertTrue(Hash::check('AdminSecure123', $administrator->fresh()->password));
    }

    public function test_temporary_credentials_download_is_private_and_one_time(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $credentialToken = null;

        $this->actingAs($administrator)
            ->post(route('admin.employee-accounts.provision'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('credentialToken', function (string $token) use (&$credentialToken): bool {
                $credentialToken = $token;

                return strlen($token) === 64;
            });

        $credentialCacheKey = 'employee-credentials:'.hash('sha256', $credentialToken);
        $encryptedCredentials = Cache::get($credentialCacheKey);
        $this->assertIsString($encryptedCredentials);
        $this->assertStringNotContainsString('Pegawai UAT', $encryptedCredentials);
        $this->assertSame(11, count(json_decode(Crypt::decryptString($encryptedCredentials), true, flags: JSON_THROW_ON_ERROR)));

        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        $this->actingAs($employee)
            ->post(route('admin.employee-accounts.credentials.download'), ['credential_token' => $credentialToken])
            ->assertForbidden();
        $this->actingAs($administrator);

        $download = $this->post(route('admin.employee-accounts.credentials.download'), [
            'credential_token' => $credentialToken,
        ]);
        $download->assertDownload();
        $this->assertStringContainsString('Password Sementara', $download->streamedContent());
        $this->assertStringContainsString('UAT0001', $download->streamedContent());

        $this->post(route('admin.employee-accounts.credentials.download'), [
            'credential_token' => $credentialToken,
        ])->assertRedirect(route('admin.employee-accounts.index'))
            ->assertSessionHasErrors('credentials');
    }

    public function test_administrator_password_reset_uses_a_unique_temporary_password_and_audits_without_secret(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = $this->createEmployee('EMP-RESET', ['password' => 'OldSecurePass123']);
        $temporaryPassword = null;

        $this->actingAs($administrator)->post(route('admin.employee-accounts.reset-password'), [
            'user_id' => $employee->id,
        ])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('credentials', function (array $credentials) use (&$temporaryPassword): bool {
                $temporaryPassword = $credentials[0]['temporary_password'];

                return count($credentials) === 1;
            });

        $this->assertIsString($temporaryPassword);
        $this->assertGreaterThanOrEqual(12, strlen($temporaryPassword));
        $this->assertMatchesRegularExpression('/[a-z]/', $temporaryPassword);
        $this->assertMatchesRegularExpression('/[A-Z]/', $temporaryPassword);
        $this->assertMatchesRegularExpression('/[0-9]/', $temporaryPassword);
        $this->assertTrue(Hash::check($temporaryPassword, $employee->fresh()->password));
        $this->assertTrue($employee->fresh()->must_change_password);

        $audit = EmployeeAccountAuditLog::query()->where('action', 'password_reset')->firstOrFail();
        $this->assertSame(['must_change_password' => true], $audit->details);
        $this->assertStringNotContainsString($temporaryPassword, json_encode($audit->details, JSON_THROW_ON_ERROR));
    }

    public function test_admin_activation_is_audited_and_keeps_employee_history(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = $this->createEmployee('UAT0002', ['is_active' => false]);
        $summary = MonthlyAttendanceSummary::factory()->create([
            'user_id' => $employee->id,
            'employee_number_source' => 'UAT0002',
            'employee_name_snapshot' => 'Snapshot survives deactivation',
        ]);

        $this->actingAs($administrator)->post(route('admin.employee-accounts.activate'), [
            'user_ids' => [$employee->id],
        ])->assertRedirect(route('admin.employee-accounts.index'));
        $this->assertTrue($employee->fresh()->is_active);
        $this->assertNotNull($employee->fresh()->activated_at);

        $this->patch(route('admin.employees.status', $employee))->assertRedirect(route('admin.employees.index'));
        $this->assertFalse($employee->fresh()->is_active);
        $this->assertSame('Snapshot survives deactivation', $summary->fresh()->employee_name_snapshot);
        $this->assertSame($employee->id, $summary->fresh()->user_id);
        $this->assertDatabaseHas('employee_account_audit_logs', [
            'user_id' => $employee->id,
            'administrator_user_id' => $administrator->id,
            'action' => 'account_deactivated',
        ]);
    }

    public function test_employee_logs_in_with_exact_employee_code_and_is_forced_to_change_password(): void
    {
        $employee = $this->createEmployee('UAT0003', [
            'email' => null,
            'password' => 'TemporarySecure123',
            'is_active' => true,
            'must_change_password' => true,
            'activated_at' => now(),
        ]);

        $this->post(route('login.store'), ['identifier' => 'UAT0003', 'password' => 'TemporarySecure123'])
            ->assertRedirect(route('employee.password.edit'));
        $this->assertAuthenticatedAs($employee);
        $this->get(route('employee.dashboard'))->assertRedirect(route('employee.password.edit'));

        auth()->logout();
        $this->from(route('login'))->post(route('login.store'), [
            'identifier' => 'UAT9999', 'password' => 'TemporarySecure123',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('identifier');
    }

    public function test_employee_can_finish_first_login_password_change(): void
    {
        $employee = $this->createEmployee('UAT0004', [
            'password' => 'TemporarySecure123',
            'must_change_password' => true,
            'is_active' => true,
        ]);

        $this->actingAs($employee)->put(route('employee.password.update'), [
            'current_password' => 'TemporarySecure123',
            'password' => 'PersonalSecure456',
            'password_confirmation' => 'PersonalSecure456',
        ])->assertRedirect(route('employee.dashboard'));

        $this->assertFalse($employee->fresh()->must_change_password);
        $this->assertTrue(Hash::check('PersonalSecure456', $employee->fresh()->password));
        $this->get(route('employee.dashboard'))->assertOk();
    }

    public function test_first_login_password_change_rejects_weak_password_and_wrong_current_password(): void
    {
        $employee = $this->createEmployee('UAT0004', [
            'password' => 'TemporarySecure123',
            'must_change_password' => true,
            'is_active' => true,
        ]);

        $this->actingAs($employee)->put(route('employee.password.update'), [
            'current_password' => 'TemporarySecure123',
            'password' => 'weakpass123',
            'password_confirmation' => 'weakpass123',
        ])->assertSessionHasErrors('password');

        $this->assertTrue($employee->fresh()->must_change_password);

        $this->put(route('employee.password.update'), [
            'current_password' => 'WrongTemporary123',
            'password' => 'PersonalSecure456',
            'password_confirmation' => 'PersonalSecure456',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue($employee->fresh()->must_change_password);
    }

    public function test_inactive_employee_cannot_log_in_using_their_employee_code(): void
    {
        $employee = $this->createEmployee('UAT0005', [
            'password' => 'TemporarySecure123',
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'identifier' => 'UAT0005', 'password' => 'TemporarySecure123',
        ])->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->assertModelExists($employee);
    }

    public function test_administrator_still_logs_in_with_email(): void
    {
        $administrator = User::factory()->create([
            'role' => UserRole::Administrator->value,
            'email' => 'admin@example.test',
            'password' => 'AdminSecure123',
        ]);

        $this->post(route('login.store'), [
            'identifier' => 'admin@example.test', 'password' => 'AdminSecure123',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($administrator);
    }

    public function test_exact_mapping_preserves_monthly_snapshots_and_audits_the_administrator(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = $this->createEmployee('UAT0006');
        $summary = MonthlyAttendanceSummary::factory()->create([
            'employee_number_source' => 'UAT0006',
            'employee_name_snapshot' => 'Nama Historis UAT',
            'branch_snapshot' => 'Cabang UAT Lama',
            'department_snapshot' => 'Divisi UAT Lama',
            'position_snapshot' => 'Jabatan UAT Lama',
            'user_id' => null,
        ]);
        $unmatched = MonthlyAttendanceSummary::factory()->create([
            'employee_number_source' => 'UAT9999',
            'user_id' => null,
        ]);

        $result = app(HistoricalSummaryMappingService::class)->mapExactCodes($administrator);

        $this->assertSame(1, $result['mapped']);
        $this->assertSame(['UAT9999'], $result['unmapped_codes']);
        $this->assertSame([], $result['conflicts']);
        $this->assertSame($employee->id, $summary->fresh()->user_id);
        $this->assertSame($administrator->id, $summary->fresh()->mapped_by_user_id);
        $this->assertNotNull($summary->fresh()->mapped_at);
        $this->assertSame('Nama Historis UAT', $summary->fresh()->employee_name_snapshot);
        $this->assertSame('Cabang UAT Lama', $summary->fresh()->branch_snapshot);
        $this->assertSame('Divisi UAT Lama', $summary->fresh()->department_snapshot);
        $this->assertSame('Jabatan UAT Lama', $summary->fresh()->position_snapshot);
        $this->assertNull($unmatched->fresh()->user_id);
        $this->assertDatabaseHas('employee_account_audit_logs', [
            'user_id' => $employee->id,
            'administrator_user_id' => $administrator->id,
            'action' => 'historical_summaries_mapped',
        ]);
    }

    public function test_mapping_skips_period_conflicts_instead_of_assigning_a_duplicate_user(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = $this->createEmployee('EMP-EXACT');
        MonthlyAttendanceSummary::factory()->create([
            'user_id' => $employee->id,
            'employee_number_source' => 'PREVIOUS-SOURCE-CODE',
            'month' => 9,
            'year' => 2026,
        ]);
        $conflictingSummary = MonthlyAttendanceSummary::factory()->create([
            'user_id' => null,
            'employee_number_source' => 'EMP-EXACT',
            'month' => 9,
            'year' => 2026,
        ]);

        $result = app(HistoricalSummaryMappingService::class)->mapExactCodes($administrator);

        $this->assertSame(0, $result['mapped']);
        $this->assertSame(['EMP-EXACT (2026-09)'], $result['conflicts']);
        $this->assertNull($conflictingSummary->fresh()->user_id);
    }

    public function test_deactivated_employee_history_remains_available_to_administrators(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = $this->createEmployee('EMP-HISTORY', ['is_active' => false]);
        MonthlyAttendanceSummary::factory()->create([
            'user_id' => $employee->id,
            'employee_number_source' => 'EMP-HISTORY',
            'employee_name_snapshot' => 'Retained Historical Snapshot',
            'month' => 9,
            'year' => 2026,
        ]);

        $this->actingAs($administrator)->get(route('admin.reports.attendances.index', [
            'source' => 'historical', 'month' => 9, 'year' => 2026,
        ]))->assertOk()->assertSee('Retained Historical Snapshot');
    }

    public function test_cli_provisioning_queues_encrypted_credentials_for_the_existing_administrator(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);

        $this->artisan('sapi:provision-historical-roster')
            ->expectsOutputToContain('Password tidak dicetak ke terminal.')
            ->assertExitCode(0);

        $this->assertSame(11, User::query()->where('role', UserRole::Employee->value)->count());
        $this->assertSame(11, EmployeeProfile::query()->count());
        $queuedCredentials = Cache::get('employee-provisioning:credentials:'.$administrator->id);
        $this->assertIsString($queuedCredentials);
        $this->assertStringNotContainsString('UAT0001', $queuedCredentials);
        $queuedPayload = json_decode(Crypt::decryptString($queuedCredentials), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(array_column(SyntheticReferenceWorkbook::employees(), 'employee_number'), array_column($queuedPayload, 'employee_number'));

        $this->actingAs($administrator)->get(route('admin.employee-accounts.index'))
            ->assertOk()
            ->assertViewIs('admin.employee-accounts.credentials')
            ->assertViewHas('credentials', fn (array $credentials): bool => count($credentials) === 11);

        $this->assertNull(Cache::get('employee-provisioning:credentials:'.$administrator->id));
    }

    public function test_employee_policies_deny_other_employees_and_unmapped_history(): void
    {
        $employee = $this->createEmployee('EMP-001');
        $other = $this->createEmployee('EMP-002');
        $ownSummary = MonthlyAttendanceSummary::factory()->create(['user_id' => $employee->id]);
        $otherSummary = MonthlyAttendanceSummary::factory()->create(['user_id' => $other->id]);
        $unmappedSummary = MonthlyAttendanceSummary::factory()->create(['user_id' => null]);
        $ownAttendance = Attendance::factory()->create(['user_id' => $employee->id]);
        $otherAttendance = Attendance::factory()->create(['user_id' => $other->id]);

        $this->assertTrue(Gate::forUser($employee)->allows('view', $employee));
        $this->assertFalse(Gate::forUser($employee)->allows('view', $other));
        $this->assertTrue(Gate::forUser($employee)->allows('view', $ownSummary));
        $this->assertFalse(Gate::forUser($employee)->allows('view', $otherSummary));
        $this->assertFalse(Gate::forUser($employee)->allows('view', $unmappedSummary));
        $this->assertTrue(Gate::forUser($employee)->allows('view', $ownAttendance));
        $this->assertFalse(Gate::forUser($employee)->allows('view', $otherAttendance));
    }

    public function test_non_employees_cannot_open_account_provisioning_or_admin_roster(): void
    {
        $employee = $this->createEmployee('EMP-003');

        $this->actingAs($employee)
            ->get(route('admin.employee-accounts.index'))
            ->assertForbidden();
    }

    private function createEmployee(string $employeeNumber, array $attributes = []): User
    {
        $employee = User::factory()->create([
            'role' => UserRole::Employee->value,
            ...$attributes,
        ]);
        $department = Department::query()->create(['name' => 'Dept '.$employeeNumber]);
        $employee->employeeProfile()->create([
            'employee_number' => $employeeNumber,
            'branch' => 'Cabang UAT',
            'department_id' => $department->id,
            'position' => 'Staf',
            'employment_status' => 'belum_terverifikasi',
        ]);

        return $employee;
    }
}
