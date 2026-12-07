<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AttendanceSummaryImportRow;
use App\Models\EmployeeAccountAuditLog;
use App\Models\EmployeeProfile;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class HistoricalSummaryMappingService
{
    /** @return array{mapped: int, unmapped_codes: array<int, string>, conflicts: array<int, string>} */
    public function mapExactCodes(User $administrator): array
    {
        return DB::transaction(function () use ($administrator): array {
            $summaries = MonthlyAttendanceSummary::query()
                ->whereNull('user_id')
                ->orderBy('employee_number_source')
                ->orderBy('year')
                ->orderBy('month')
                ->lockForUpdate()
                ->get();
            $mapped = 0;
            $unmappedCodes = [];
            $conflicts = [];
            $mappedCountsByUser = [];

            foreach ($summaries as $summary) {
                $profile = EmployeeProfile::query()
                    ->where('employee_number', $summary->employee_number_source)
                    ->whereHas('user', fn ($query) => $query->where('role', UserRole::Employee->value))
                    ->with('user')
                    ->first();

                if ($profile?->user === null) {
                    $unmappedCodes[] = $summary->employee_number_source;

                    continue;
                }

                $collision = MonthlyAttendanceSummary::query()
                    ->where('year', $summary->year)
                    ->where('month', $summary->month)
                    ->where('user_id', $profile->user_id)
                    ->whereKeyNot($summary->id)
                    ->exists();

                if ($collision) {
                    $conflicts[] = $summary->employee_number_source.' ('.sprintf('%04d-%02d', $summary->year, $summary->month).')';

                    continue;
                }

                $mappedAt = now();
                $summary->forceFill([
                    'user_id' => $profile->user_id,
                    'mapped_by_user_id' => $administrator->id,
                    'mapped_at' => $mappedAt,
                ])->save();

                $importRow = AttendanceSummaryImportRow::query()
                    ->where('monthly_attendance_summary_id', $summary->id)
                    ->lockForUpdate()
                    ->first();

                if ($importRow !== null) {
                    $mappingHistory = $importRow->mapping_history ?? [];
                    $mappingHistory[] = [
                        'from_user_id' => $importRow->mapped_user_id,
                        'to_user_id' => $profile->user_id,
                        'administrator_user_id' => $administrator->id,
                        'changed_at' => $mappedAt->toIso8601String(),
                    ];
                    $importRow->forceFill([
                        'mapped_user_id' => $profile->user_id,
                        'mapped_by_user_id' => $administrator->id,
                        'mapping_history' => $mappingHistory,
                        'validation_status' => 'imported',
                        'validation_messages' => collect($importRow->validation_messages ?? [])
                            ->reject(fn (string $message): bool => in_array($message, [
                                'Kode pegawai belum dipetakan ke akun SAPI.',
                                'Menunggu konfirmasi pemetaan administrator; rekap tetap dapat diimpor sebagai snapshot sumber.',
                            ], true))
                            ->values()
                            ->all(),
                    ])->save();
                }

                $mapped++;
                $mappedCountsByUser[$profile->user_id] = ($mappedCountsByUser[$profile->user_id] ?? 0) + 1;
            }

            foreach ($mappedCountsByUser as $userId => $summaryCount) {
                EmployeeAccountAuditLog::query()->create([
                    'user_id' => $userId,
                    'administrator_user_id' => $administrator->id,
                    'action' => 'historical_summaries_mapped',
                    'details' => ['summary_count' => $summaryCount, 'match' => 'exact_employee_number'],
                ]);
            }

            return [
                'mapped' => $mapped,
                'unmapped_codes' => array_values(array_unique($unmappedCodes)),
                'conflicts' => array_values(array_unique($conflicts)),
            ];
        });
    }
}
