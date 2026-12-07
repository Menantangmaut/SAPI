<?php

namespace App\Services;

use App\Models\AttendanceSummaryImport;
use App\Models\AttendanceSummaryImportRow;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceSummaryImportService
{
    public function __construct(private AttendanceSummaryWorkbookReader $reader) {}

    public function stage(string $path, string $storedPath, string $filename, string $fileHash, User $administrator): AttendanceSummaryImport
    {
        $workbook = $this->reader->read($path);
        $rows = $workbook['rows'];

        return DB::transaction(function () use ($workbook, $rows, $filename, $fileHash, $administrator, $storedPath): AttendanceSummaryImport {
            $period = count($workbook['periods']) === 1 ? $workbook['periods'][0] : null;
            $batch = AttendanceSummaryImport::query()->create([
                'original_filename' => $filename,
                'stored_path' => $storedPath,
                'file_hash' => $fileHash,
                'month' => $period['month'] ?? null,
                'year' => $period['year'] ?? null,
                'uploaded_by_user_id' => $administrator->id,
                'status' => 'preview',
                'worksheet_summary' => $this->worksheetSummary($workbook['worksheets'], $rows),
            ]);

            $duplicateKeys = [];
            foreach ($rows as $row) {
                $key = ($row['year'] ?? '').'-'.($row['month'] ?? '').'-'.($row['employee_number_source'] ?? '');
                $duplicateKeys[$key] = ($duplicateKeys[$key] ?? 0) + 1;
            }

            foreach ($rows as $row) {
                $messages = $row['warnings'];
                $status = 'valid';
                $code = $row['employee_number_source'];
                $key = $row['year'].'-'.$row['month'].'-'.$code;

                if ($code === null) {
                    $status = 'invalid';
                } elseif ($row['employee_name_snapshot'] === null) {
                    $status = 'invalid';
                } elseif ($duplicateKeys[$key] > 1) {
                    $status = 'duplicate';
                    $messages[] = 'Kode pegawai muncul lebih dari sekali untuk periode pada workbook.';
                } elseif (MonthlyAttendanceSummary::query()
                    ->where('year', $row['year'])
                    ->where('month', $row['month'])
                    ->where('employee_number_source', $code)
                    ->exists()) {
                    $status = 'duplicate';
                    $messages[] = 'Rekap untuk pegawai dan periode ini sudah pernah diimpor.';
                } else {
                    $status = 'unmapped';
                    $messages[] = 'Menunggu konfirmasi pemetaan administrator; rekap tetap dapat diimpor sebagai snapshot sumber.';
                }

                if ($status === 'valid' && $messages !== []) {
                    $status = 'warning';
                }

                if (collect($messages)->contains(fn (string $message): bool => str_contains($message, 'bukan angka') || str_contains($message, 'tidak boleh negatif'))) {
                    $status = 'invalid';
                }

                AttendanceSummaryImportRow::query()->create([
                    'import_id' => $batch->id,
                    'worksheet_name' => $row['worksheet_name'],
                    'source_row_number' => $row['source_row_number'],
                    'employee_number_source' => $code,
                    'month' => $row['month'],
                    'year' => $row['year'],
                    'parsed_data' => $row,
                    'validation_status' => $status,
                    'validation_messages' => array_values(array_unique($messages)),
                    'mapped_user_id' => null,
                ]);
            }

            return $batch;
        });
    }

    public function saveMappings(AttendanceSummaryImport $batch, array $mappings, User $administrator): void
    {
        if (! in_array($batch->status, ['preview', 'completed', 'complete_with_issues'], true)) {
            throw ValidationException::withMessages(['import' => 'Pemetaan tidak dapat diubah untuk status import ini.']);
        }

        DB::transaction(function () use ($batch, $mappings, $administrator): void {
            $lockedBatch = AttendanceSummaryImport::query()->lockForUpdate()->findOrFail($batch->id);
            $isPreview = $lockedBatch->status === 'preview';
            abort_unless($isPreview || in_array($lockedBatch->status, ['completed', 'complete_with_issues'], true), 409);

            foreach ($mappings as $rowId => $userId) {
                $row = AttendanceSummaryImportRow::query()
                    ->where('import_id', $lockedBatch->id)
                    ->lockForUpdate()
                    ->findOrFail((int) $rowId);

                if (in_array($row->validation_status, ['invalid', 'duplicate'], true)
                    || (! $isPreview && ! in_array($row->validation_status, ['imported', 'imported_unmapped'], true))) {
                    continue;
                }

                $user = $userId === '' || $userId === null
                    ? null
                    : User::query()
                        ->where('role', 'pegawai')
                        ->whereHas('employeeProfile', fn ($query) => $query->where('employee_number', $row->employee_number_source))
                        ->with('employeeProfile.department')
                        ->find((int) $userId);

                if ($userId !== '' && $userId !== null && $user === null) {
                    throw ValidationException::withMessages([
                        'mappings' => 'Pilih akun pegawai yang employee number-nya sama persis dengan kode sumber.',
                    ]);
                }

                if ($user !== null && $row->employee_number_source === null) {
                    throw ValidationException::withMessages([
                        'mappings' => 'Kode sumber tidak tersedia sehingga pemetaan tidak dapat diverifikasi.',
                    ]);
                }

                $messages = collect($row->validation_messages ?? [])
                    ->reject(fn (string $message): bool => in_array($message, [
                        'Kode pegawai belum dipetakan ke akun SAPI.',
                        'Menunggu konfirmasi pemetaan administrator; rekap tetap dapat diimpor sebagai snapshot sumber.',
                    ], true))
                    ->values()
                    ->all();

                if ($user === null) {
                    $messages[] = 'Kode pegawai belum dipetakan ke akun SAPI.';
                } elseif (mb_strtolower(trim($user->name)) !== mb_strtolower(trim((string) ($row->parsed_data['employee_name_snapshot'] ?? '')))) {
                    $messages[] = 'Nama akun SAPI berbeda dari identitas sumber; periksa kembali pemetaan sebelum menyimpan.';
                }

                if ($row->monthly_attendance_summary_id !== null) {
                    $hasSummaryCollision = MonthlyAttendanceSummary::query()
                        ->where('year', $row->year)
                        ->where('month', $row->month)
                        ->where('user_id', $user?->id)
                        ->whereKeyNot($row->monthly_attendance_summary_id)
                        ->exists();

                    if ($user !== null && $hasSummaryCollision) {
                        throw ValidationException::withMessages([
                            'mappings' => 'Pegawai tersebut sudah memiliki rekap lain pada periode yang sama.',
                        ]);
                    }
                }

                $previousUserId = $row->mapped_user_id;
                $mappingHistory = $row->mapping_history ?? [];
                if ((int) $previousUserId !== (int) $user?->id) {
                    $mappingHistory[] = [
                        'from_user_id' => $previousUserId,
                        'to_user_id' => $user?->id,
                        'administrator_user_id' => $administrator->id,
                        'changed_at' => now()->toIso8601String(),
                    ];
                }

                $status = $user === null ? ($isPreview ? 'unmapped' : 'imported_unmapped')
                    : ($isPreview ? ($messages === [] ? 'valid' : 'warning') : 'imported');

                $row->forceFill([
                    'mapped_user_id' => $user?->id,
                    'mapped_by_user_id' => $administrator->id,
                    'mapping_history' => $mappingHistory,
                    'validation_status' => $status,
                    'validation_messages' => array_values(array_unique($messages)),
                ])->save();

                if ($row->monthly_attendance_summary_id !== null) {
                    $row->monthlySummary()->update(['user_id' => $user?->id]);
                }
            }

            if ($isPreview) {
                $hasMappingCollision = AttendanceSummaryImportRow::query()
                    ->where('import_id', $lockedBatch->id)
                    ->whereNotNull('mapped_user_id')
                    ->whereNotIn('validation_status', ['invalid', 'duplicate'])
                    ->select(['year', 'month', 'mapped_user_id'])
                    ->groupBy('year', 'month', 'mapped_user_id')
                    ->havingRaw('COUNT(*) > 1')
                    ->exists();

                if ($hasMappingCollision) {
                    throw ValidationException::withMessages([
                        'mappings' => 'Satu pegawai SAPI tidak dapat dipetakan ke lebih dari satu kode sumber pada periode yang sama.',
                    ]);
                }
            }
        });
    }

    public function confirm(AttendanceSummaryImport $batch): AttendanceSummaryImport
    {
        return DB::transaction(function () use ($batch): AttendanceSummaryImport {
            $lockedBatch = AttendanceSummaryImport::query()->lockForUpdate()->findOrFail($batch->id);

            if ($lockedBatch->status !== 'preview') {
                throw ValidationException::withMessages(['import' => 'Import ini sudah diproses.']);
            }

            $rows = AttendanceSummaryImportRow::query()
                ->where('import_id', $lockedBatch->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $acceptedRows = $rows->filter(fn (AttendanceSummaryImportRow $row): bool => ! in_array($row->validation_status, ['invalid', 'duplicate'], true));
            $acceptedByCodePeriod = $acceptedRows->keyBy(fn (AttendanceSummaryImportRow $row): string => $row->year.'-'.$row->month.'-'.$row->employee_number_source);
            $inserted = 0;

            foreach ($acceptedRows as $row) {
                $source = $row->parsed_data;
                $code = $row->employee_number_source;

                if ($code === null || MonthlyAttendanceSummary::query()
                    ->where('year', $row->year)
                    ->where('month', $row->month)
                    ->where('employee_number_source', $code)
                    ->exists()) {
                    $row->forceFill([
                        'validation_status' => 'duplicate',
                        'validation_messages' => [...($row->validation_messages ?? []), 'Rekap periode dan kode pegawai sudah tersimpan.'],
                    ])->save();

                    continue;
                }

                $cumulative = $this->calculateCumulative($code, (int) $row->year, (int) $row->month, $acceptedByCodePeriod);
                $snapshot = $source['source_accumulations'] ?? [];
                $sourceWarnings = $this->compareSourceAccumulations($snapshot, $cumulative);
                $verificationDetails = $cumulative['details'];
                $validationMessages = array_values(array_unique([
                    ...($row->validation_messages ?? []),
                    ...$sourceWarnings,
                ]));
                $summary = MonthlyAttendanceSummary::query()->create([
                    'user_id' => $row->mapped_user_id,
                    'employee_number_source' => $code,
                    'employee_name_snapshot' => $source['employee_name_snapshot'],
                    'branch_snapshot' => $source['branch_snapshot'],
                    'department_snapshot' => $source['department_snapshot'],
                    'position_snapshot' => $source['position_snapshot'],
                    'month' => $row->month,
                    'year' => $row->year,
                    ...($source['monthly_metrics'] ?? []),
                    'annual_leave_entitlement_snapshot' => $snapshot['annual_leave_entitlement_snapshot']['value'] ?? null,
                    'annual_leave_taken_ytd' => $cumulative['annual_leave_taken_ytd'],
                    'annual_leave_balance_ytd' => $cumulative['annual_leave_balance_ytd'],
                    'late_ytd_count' => $cumulative['late_ytd_count'],
                    'sick_ytd_count' => $cumulative['sick_ytd_count'],
                    'cumulative_verification_status' => $cumulative['verified'] ? 'verified' : 'unverified',
                    'cumulative_verification_details' => $verificationDetails,
                    'source_accumulation_snapshot' => $snapshot,
                    'source_import_id' => $lockedBatch->id,
                ]);

                $row->forceFill([
                    'validation_status' => $row->mapped_user_id === null ? 'imported_unmapped' : 'imported',
                    'validation_messages' => $validationMessages,
                    'monthly_attendance_summary_id' => $summary->id,
                ])->save();
                $inserted++;
            }

            $failedCount = $rows->where('validation_status', 'invalid')->count();
            $skippedCount = $rows->where('validation_status', 'duplicate')->count();
            $lockedBatch->forceFill([
                'status' => $failedCount > 0 || $skippedCount > 0 ? 'complete_with_issues' : 'completed',
                'imported_at' => now(),
                'success_count' => $inserted,
                'failure_count' => $failedCount,
                'skipped_count' => $skippedCount,
            ])->save();

            return $lockedBatch->fresh(['rows.monthlySummary', 'rows.mappedUser.employeeProfile']);
        });
    }

    /** @param Collection<string, AttendanceSummaryImportRow> $acceptedByCodePeriod */
    private function calculateCumulative(string $code, int $year, int $month, Collection $acceptedByCodePeriod): array
    {
        $history = MonthlyAttendanceSummary::query()
            ->where('employee_number_source', $code)
            ->where('year', $year)
            ->where('month', '<', $month)
            ->get()
            ->keyBy(fn (MonthlyAttendanceSummary $summary): string => $summary->year.'-'.$summary->month);
        $monthly = [];

        for ($periodMonth = 1; $periodMonth <= $month; $periodMonth++) {
            $key = $year.'-'.$periodMonth.'-'.$code;
            $sourceRow = $acceptedByCodePeriod->get($key);

            if ($sourceRow !== null) {
                $monthly[$periodMonth] = $sourceRow->parsed_data['monthly_metrics'] ?? [];
            } elseif ($history->has($year.'-'.$periodMonth)) {
                $monthly[$periodMonth] = $history->get($year.'-'.$periodMonth)->only([
                    'late_minutes', 'sick_count', 'late_count', 'annual_leave_count', 'half_day_leave_count',
                ]);
            }
        }

        $metrics = [
            'annual_leave_taken_ytd' => ['annual_leave_count', 'half_day_leave_count'],
            'late_ytd_count' => ['late_count'],
            'sick_ytd_count' => ['sick_count'],
        ];
        $values = [];
        $details = [];
        $allVerified = true;

        foreach ($metrics as $target => $fields) {
            $total = 0.0;
            $missingMonths = [];

            for ($periodMonth = 1; $periodMonth <= $month; $periodMonth++) {
                if (! isset($monthly[$periodMonth])) {
                    $missingMonths[] = $periodMonth;

                    continue;
                }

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
            $verified = $missingMonths === [];
            $values[$target] = $verified ? round($total, 2) : null;
            $details[$target] = [
                'verified' => $verified,
                'missing_months' => $missingMonths,
            ];
            $allVerified = $allVerified && $verified;
        }

        $entitlement = null;
        $currentRow = $acceptedByCodePeriod->get($year.'-'.$month.'-'.$code);
        if ($currentRow !== null) {
            $entitlement = $currentRow->parsed_data['source_accumulations']['annual_leave_entitlement_snapshot']['value'] ?? null;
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

    /** @param array<string, array{value: mixed, formula: ?string, cached_value: mixed}> $snapshot
     * @param  array<string, mixed>  $cumulative
     * @return array<int, string>
     */
    private function compareSourceAccumulations(array $snapshot, array $cumulative): array
    {
        $comparisons = [
            'annual_leave_taken_source' => 'annual_leave_taken_ytd',
            'annual_leave_balance_source' => 'annual_leave_balance_ytd',
            'late_ytd_source' => 'late_ytd_count',
            'sick_ytd_source' => 'sick_ytd_count',
        ];
        $warnings = [];

        foreach ($comparisons as $sourceField => $calculatedField) {
            $sourceValue = $snapshot[$sourceField]['value'] ?? null;
            $calculatedValue = $cumulative[$calculatedField] ?? null;

            if ($sourceValue !== null && $calculatedValue !== null && abs((float) $sourceValue - (float) $calculatedValue) > 0.001) {
                $warnings[] = 'Nilai akumulasi dari formula sumber berbeda dari hitung ulang bulanan pada '.$sourceField.'.';
            }
        }

        return $warnings;
    }

    /** @param array<int, array<string, mixed>> $worksheets
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function worksheetSummary(array $worksheets, array $rows): array
    {
        $summaries = [];
        foreach ($worksheets as $worksheet) {
            $sheetRows = array_values(array_filter($rows, fn (array $row): bool => $row['worksheet_name'] === $worksheet['name']));
            $emptyCount = 0;
            $zeroCount = 0;

            foreach ($sheetRows as $row) {
                foreach ($row['monthly_metrics'] as $value) {
                    if ($value === null) {
                        $emptyCount++;
                    } elseif ((float) $value === 0.0) {
                        $zeroCount++;
                    }
                }
                foreach ($row['source_accumulations'] as $value) {
                    if ($value['value'] === null) {
                        $emptyCount++;
                    } elseif ((float) $value['value'] === 0.0) {
                        $zeroCount++;
                    }
                }
            }

            $summaries[] = [
                ...Arr::only($worksheet, ['name', 'state', 'period_month', 'period_year', 'empty', 'employee_count', 'source_row_count', 'warnings']),
                'empty_values_count' => $emptyCount,
                'explicit_zero_count' => $zeroCount,
            ];
        }

        return ['worksheets' => $summaries];
    }
}
