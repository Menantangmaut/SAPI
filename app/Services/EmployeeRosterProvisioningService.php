<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\EmployeeAccountAuditLog;
use App\Models\EmployeeProfile;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use App\Support\PrivateWorkbookStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EmployeeRosterProvisioningService
{
    public function __construct(
        private AttendanceSummaryWorkbookReader $reader,
        private PrivateWorkbookStorage $privateWorkbooks,
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function roster(): array
    {
        try {
            $path = $this->privateWorkbooks->resolve(
                (string) config('filesystems.private_workbooks.roster'),
                'roster',
            );
            $workbook = $this->reader->read($path);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'roster' => 'Workbook roster privat tidak dapat dibaca. Periksa file, konfigurasi, dan izin akses.',
            ]);
        }

        $rosterRows = collect($workbook['rows'])
            ->filter(fn (array $row): bool => is_string($row['employee_number_source']) && $row['employee_number_source'] !== '');

        if ($rosterRows->isEmpty()) {
            throw ValidationException::withMessages([
                'roster' => 'Workbook roster privat tidak memiliki data dengan format yang didukung. Periksa workbook referensi.',
            ]);
        }

        return $rosterRows
            ->groupBy('employee_number_source')
            ->map(function ($rows, string $employeeNumber): array {
                $latest = $rows->sortBy([['year', 'asc'], ['month', 'asc']])->last();
                $profile = EmployeeProfile::query()->with('user')->where('employee_number', $employeeNumber)->first();
                $mappedCount = MonthlyAttendanceSummary::query()
                    ->where('employee_number_source', $employeeNumber)
                    ->whereNotNull('user_id')
                    ->count();
                $historicalCount = MonthlyAttendanceSummary::query()
                    ->where('employee_number_source', $employeeNumber)
                    ->count();

                return [
                    'employee_number' => $employeeNumber,
                    'name' => $latest['employee_name_snapshot'],
                    'branch' => $latest['branch_snapshot'],
                    'department' => $latest['department_snapshot'],
                    'position' => $latest['position_snapshot'],
                    'latest_period' => sprintf('%04d-%02d', $latest['year'], $latest['month']),
                    'workbook_month_count' => $rows->pluck('year')->zip($rows->pluck('month'))->unique()->count(),
                    'historical_count' => $historicalCount,
                    'unmapped_count' => max(0, $historicalCount - $mappedCount),
                    'user' => $profile?->user,
                    'account_status' => $profile === null
                        ? 'belum_dibuat'
                        : (! $profile->user?->is_active
                            ? ($profile->user?->activated_at === null ? 'menunggu_aktivasi' : 'nonaktif')
                            : 'aktif'),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{created: int, existing: int, credentials: array<int, array{employee_number: string, name: string, temporary_password: string}>}
     */
    public function provision(User $administrator): array
    {
        $roster = $this->roster();

        return DB::transaction(function () use ($roster, $administrator): array {
            $credentials = [];
            $existing = 0;

            foreach ($roster as $entry) {
                $existingProfile = EmployeeProfile::query()
                    ->where('employee_number', $entry['employee_number'])
                    ->first();

                if ($existingProfile !== null) {
                    if ($existingProfile->user()->where('role', UserRole::Employee->value)->exists()) {
                        $existing++;

                        continue;
                    }

                    throw ValidationException::withMessages([
                        'roster' => 'Kode pegawai '.$entry['employee_number'].' sudah terhubung ke akun yang bukan pegawai. Periksa data secara manual.',
                    ]);
                }

                $temporaryPassword = $this->temporaryPassword();
                $department = filled($entry['department'])
                    ? Department::query()->firstOrCreate(['name' => $entry['department']])
                    : null;
                $employee = User::query()->create([
                    'name' => $entry['name'],
                    'email' => null,
                    'password' => $temporaryPassword,
                    'role' => UserRole::Employee->value,
                    'is_active' => false,
                    'must_change_password' => true,
                ]);

                $employee->employeeProfile()->create([
                    'employee_number' => $entry['employee_number'],
                    'branch' => $entry['branch'],
                    'department_id' => $department?->id,
                    'position' => $entry['position'],
                    'employment_status' => 'belum_terverifikasi',
                ]);

                EmployeeAccountAuditLog::query()->create([
                    'user_id' => $employee->id,
                    'administrator_user_id' => $administrator->id,
                    'action' => 'account_provisioned',
                    'details' => [
                        'employee_number' => $entry['employee_number'],
                        'source' => 'historical_workbook',
                    ],
                ]);

                $credentials[] = [
                    'employee_number' => $entry['employee_number'],
                    'name' => $entry['name'],
                    'temporary_password' => $temporaryPassword,
                ];
            }

            return ['created' => count($credentials), 'existing' => $existing, 'credentials' => $credentials];
        });
    }

    private function temporaryPassword(): string
    {
        do {
            $password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        } while (preg_match('/[a-z]/', $password) !== 1
            || preg_match('/[A-Z]/', $password) !== 1
            || preg_match('/[0-9]/', $password) !== 1);

        return $password;
    }
}
