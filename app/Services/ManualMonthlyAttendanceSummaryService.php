<?php

namespace App\Services;

use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualMonthlyAttendanceSummaryService
{
    /** @var array<string, string> */
    private const SOURCE_ACCUMULATIONS = [
        'annual_leave_entitlement_snapshot' => 'annual_leave_entitlement_snapshot',
        'annual_leave_taken_source' => 'annual_leave_taken_source',
        'annual_leave_balance_source' => 'annual_leave_balance_source',
        'late_ytd_source' => 'late_ytd_source',
        'sick_ytd_source' => 'sick_ytd_source',
    ];

    /** @var array<string, list<string>> */
    private const CUMULATIVE_FIELDS = [
        'annual_leave_taken_ytd' => ['annual_leave_count', 'half_day_leave_count'],
        'late_ytd_count' => ['late_count'],
        'sick_ytd_count' => ['sick_count'],
    ];

    /** @param array<string, mixed> $input */
    public function create(array $input): MonthlyAttendanceSummary
    {
        return DB::transaction(function () use ($input): MonthlyAttendanceSummary {
            $employee = User::query()
                ->where('role', 'pegawai')
                ->whereKey($input['user_id'])
                ->with(['employeeProfile.department'])
                ->lockForUpdate()
                ->first();

            if ($employee?->employeeProfile === null) {
                throw ValidationException::withMessages([
                    'user_id' => 'Pegawai terpilih belum memiliki profil pegawai yang lengkap.',
                ]);
            }

            $profile = $employee->employeeProfile;
            if ($profile->employee_number === null || $profile->employee_number === '') {
                throw ValidationException::withMessages([
                    'user_id' => 'Profil pegawai belum memiliki kode pegawai.',
                ]);
            }
            $period = ['year' => (int) $input['year'], 'month' => (int) $input['month']];
            $existing = MonthlyAttendanceSummary::query()
                ->where('year', $period['year'])
                ->where('month', $period['month'])
                ->where(function ($query) use ($employee, $profile): void {
                    $query->where('user_id', $employee->id)
                        ->orWhere('employee_number_source', $profile->employee_number);
                })
                ->exists();

            if ($existing) {
                throw ValidationException::withMessages([
                    'period' => 'Rekap untuk pegawai dan periode tersebut sudah tersedia. Data lama tidak diubah.',
                ]);
            }

            $metrics = $input['metrics'];
            $accumulations = array_map(fn (int|float|string|null $value): int|float|null => $this->numericSnapshot($value), $input['accumulations']);
            $sourceSnapshot = [];
            foreach (self::SOURCE_ACCUMULATIONS as $field => $snapshotKey) {
                $sourceSnapshot[$snapshotKey] = [
                    'value' => $this->numericSnapshot($accumulations[$field] ?? null),
                    'formula' => null,
                    'cached_value' => null,
                ];
            }

            $cumulative = $this->calculateCumulative(
                $profile->employee_number,
                $period['year'],
                $period['month'],
                $metrics,
                $accumulations['annual_leave_entitlement_snapshot'] ?? null,
            );

            return MonthlyAttendanceSummary::query()->create([
                'user_id' => $employee->id,
                'employee_number_source' => $profile->employee_number,
                'employee_name_snapshot' => $employee->name,
                'branch_snapshot' => $profile->branch,
                'department_snapshot' => $profile->department?->name,
                'position_snapshot' => $profile->position,
                'month' => $period['month'],
                'year' => $period['year'],
                ...$metrics,
                'annual_leave_entitlement_snapshot' => $accumulations['annual_leave_entitlement_snapshot'] ?? null,
                'annual_leave_taken_ytd' => $cumulative['annual_leave_taken_ytd'],
                'annual_leave_balance_ytd' => $cumulative['annual_leave_balance_ytd'],
                'late_ytd_count' => $cumulative['late_ytd_count'],
                'sick_ytd_count' => $cumulative['sick_ytd_count'],
                'cumulative_verification_status' => $cumulative['verified'] ? 'verified' : 'unverified',
                'cumulative_verification_details' => $cumulative['details'],
                'source_accumulation_snapshot' => $sourceSnapshot,
                'source_import_id' => null,
            ]);
        });
    }

    private function numericSnapshot(int|float|string|null $value): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        $number = (float) $value;

        return floor($number) === $number ? (int) $number : $number;
    }

    /**
     * @param  array<string, int|float|null>  $currentMetrics
     * @return array<string, mixed>
     */
    private function calculateCumulative(string $employeeNumber, int $year, int $month, array $currentMetrics, int|float|null $entitlement): array
    {
        $history = MonthlyAttendanceSummary::query()
            ->where('employee_number_source', $employeeNumber)
            ->where('year', $year)
            ->where('month', '<', $month)
            ->get()
            ->keyBy('month');
        $monthly = $history->map(fn (MonthlyAttendanceSummary $summary): array => $summary->only([
            'sick_count', 'late_count', 'annual_leave_count', 'half_day_leave_count',
        ]))->all();
        $monthly[$month] = $currentMetrics;

        $values = [];
        $details = [];
        $allVerified = true;

        foreach (self::CUMULATIVE_FIELDS as $target => $fields) {
            $total = 0.0;
            $missingMonths = [];

            for ($periodMonth = 1; $periodMonth <= $month; $periodMonth++) {
                foreach ($fields as $field) {
                    $value = $monthly[$periodMonth][$field] ?? null;
                    if ($value === null) {
                        $missingMonths[] = $periodMonth;

                        continue;
                    }

                    $total += (float) $value * ($field === 'half_day_leave_count' ? 0.5 : 1);
                }
            }

            $missingMonths = array_values(array_unique($missingMonths));
            $values[$target] = $missingMonths === [] ? round($total, 2) : null;
            $details[$target] = ['verified' => $missingMonths === [], 'missing_months' => $missingMonths];
            $allVerified = $allVerified && $missingMonths === [];
        }

        $values['annual_leave_balance_ytd'] = $entitlement !== null && $values['annual_leave_taken_ytd'] !== null
            ? round((float) $entitlement - $values['annual_leave_taken_ytd'], 2)
            : null;
        $details['annual_leave_balance_ytd'] = [
            'verified' => $values['annual_leave_balance_ytd'] !== null && $details['annual_leave_taken_ytd']['verified'],
            'missing_months' => $details['annual_leave_taken_ytd']['missing_months'],
        ];

        return [
            ...$values,
            'details' => $details,
            'verified' => $allVerified && $values['annual_leave_balance_ytd'] !== null,
        ];
    }
}
