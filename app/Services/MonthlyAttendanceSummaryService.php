<?php

namespace App\Services;

use App\Models\EmployeeProfile;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MonthlyAttendanceSummaryService
{
    /** @var array<string, string> */
    private const AGGREGATE_FIELDS = [
        'sick' => 'sick_count',
        'late_events' => 'late_count',
        'late_minutes' => 'late_minutes',
        'business_trip' => 'business_trip_count',
        'permission' => 'permission_count',
        'annual_leave' => 'annual_leave_count',
        'special_leave' => 'special_leave_count',
        'half_day_leave' => 'half_day_leave_count',
    ];

    /** @return Collection<int, array{year: int, month: int}> */
    public function availablePeriods(): Collection
    {
        return MonthlyAttendanceSummary::query()
            ->select(['year', 'month'])
            ->distinct()
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get()
            ->map(fn (MonthlyAttendanceSummary $period): array => [
                'year' => (int) $period->year,
                'month' => (int) $period->month,
            ]);
    }

    /**
     * A metric is only returned as a total when every record has a value.
     * Null means the source did not provide a complete total for the period.
     *
     * @return array{employee_count: int, metrics: array<string, array{value: int|float|null, recorded: int, total: int, available: bool}>}
     */
    public function periodStatistics(int $year, int $month): array
    {
        $selects = ['COUNT(*) as employee_count'];
        foreach (self::AGGREGATE_FIELDS as $key => $field) {
            $selects[] = "SUM({$field}) as {$key}_sum";
            $selects[] = "COUNT({$field}) as {$key}_recorded";
        }

        $aggregate = MonthlyAttendanceSummary::query()
            ->where('year', $year)
            ->where('month', $month)
            ->selectRaw(implode(', ', $selects))
            ->first();
        $employeeCount = (int) ($aggregate?->employee_count ?? 0);
        $metrics = [
            'present' => ['value' => null, 'recorded' => 0, 'total' => $employeeCount, 'available' => false],
            'on_site' => ['value' => null, 'recorded' => 0, 'total' => $employeeCount, 'available' => false],
        ];

        foreach (self::AGGREGATE_FIELDS as $key => $field) {
            $recorded = (int) ($aggregate?->{$key.'_recorded'} ?? 0);
            $complete = $employeeCount > 0 && $recorded === $employeeCount;
            $sum = $aggregate?->{$key.'_sum'};
            $value = $complete && $sum !== null
                ? ($field === 'late_minutes' ? (int) $sum : (float) $sum)
                : null;

            $metrics[$key] = [
                'value' => $value,
                'recorded' => $recorded,
                'total' => $employeeCount,
                'available' => $complete,
            ];
        }

        return ['employee_count' => $employeeCount, 'metrics' => $metrics];
    }

    /** @param array{month?: int|string|null, year?: int|string|null, search?: string|null} $filters */
    public function query(array $filters = []): Builder
    {
        return MonthlyAttendanceSummary::query()
            ->when($filters['month'] ?? null, fn (Builder $query, int|string $month) => $query->where('month', $month))
            ->when($filters['year'] ?? null, fn (Builder $query, int|string $year) => $query->where('year', $year))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested->where('employee_number_source', 'like', "%{$search}%")
                        ->orWhere('employee_name_snapshot', 'like', "%{$search}%")
                        ->orWhere('branch_snapshot', 'like', "%{$search}%")
                        ->orWhere('department_snapshot', 'like', "%{$search}%")
                        ->orWhere('position_snapshot', 'like', "%{$search}%");
                });
            });
    }

    public function historicalCount(int $year, int $month, ?User $employee = null): int
    {
        $query = MonthlyAttendanceSummary::query()
            ->where('year', $year)
            ->where('month', $month);

        if ($employee !== null) {
            $query->whereBelongsTo($employee);
        }

        return $query->count();
    }

    public function employeeHistory(User $employee, int $limit = 12): Collection
    {
        return MonthlyAttendanceSummary::query()
            ->whereBelongsTo($employee)
            ->with(['sourceImport', 'importRow'])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->limit($limit)
            ->get();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function unmappedSourceIdentities(): Collection
    {
        $unmapped = MonthlyAttendanceSummary::query()
            ->whereNull('user_id')
            ->orderBy('employee_number_source')
            ->orderBy('year')
            ->orderBy('month')
            ->get([
                'employee_number_source', 'employee_name_snapshot', 'branch_snapshot', 'department_snapshot',
                'position_snapshot', 'month', 'year', 'user_id',
            ]);

        if ($unmapped->isEmpty()) {
            return collect();
        }

        $codes = $unmapped->pluck('employee_number_source')->unique()->values();
        $allRowsByCode = MonthlyAttendanceSummary::query()
            ->whereIn('employee_number_source', $codes)
            ->with('user')
            ->orderBy('year')
            ->orderBy('month')
            ->get([
                'employee_number_source', 'employee_name_snapshot', 'branch_snapshot', 'department_snapshot',
                'position_snapshot', 'month', 'year', 'user_id',
            ])
            ->groupBy('employee_number_source');
        $profilesByCode = EmployeeProfile::query()
            ->whereIn('employee_number', $codes)
            ->with('user')
            ->get()
            ->keyBy('employee_number');

        return $unmapped->groupBy('employee_number_source')->map(function (Collection $unmappedRows, string $code) use ($allRowsByCode, $profilesByCode): array {
            $history = $allRowsByCode->get($code, collect());
            $mappedUser = $history->first(fn (MonthlyAttendanceSummary $summary): bool => $summary->user !== null)?->user;
            $profileCandidate = $profilesByCode->get($code)?->user;
            $status = $mappedUser !== null
                ? 'Sebagian periode belum dipetakan'
                : ($profileCandidate !== null ? 'Akun tersedia; pemetaan menunggu admin' : 'Belum Memiliki Akun SAPI');

            return [
                'employee_number_source' => $code,
                'mapped_user_name' => $mappedUser?->name,
                'candidate_user_name' => $profileCandidate?->name,
                'status' => $status,
                'months' => $history->map(fn (MonthlyAttendanceSummary $summary): array => [
                    'month' => (int) $summary->month,
                    'year' => (int) $summary->year,
                    'mapped' => $summary->user_id !== null,
                    'employee_name_snapshot' => $summary->employee_name_snapshot,
                    'branch_snapshot' => $summary->branch_snapshot,
                    'department_snapshot' => $summary->department_snapshot,
                    'position_snapshot' => $summary->position_snapshot,
                ])->values(),
                'unmapped_count' => $unmappedRows->count(),
            ];
        })->values();
    }
}
