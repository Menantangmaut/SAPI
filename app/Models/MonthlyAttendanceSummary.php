<?php

namespace App\Models;

use Database\Factories\MonthlyAttendanceSummaryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MonthlyAttendanceSummary extends Model
{
    /** @use HasFactory<MonthlyAttendanceSummaryFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'mapped_by_user_id', 'mapped_at', 'employee_number_source', 'employee_name_snapshot', 'branch_snapshot', 'department_snapshot',
        'position_snapshot', 'month', 'year', 'late_minutes', 'sick_count', 'early_departure_count', 'late_count',
        'alpha_count', 'annual_leave_count', 'business_trip_count', 'no_attendance_count', 'no_clock_out_count',
        'no_clock_in_count', 'permission_count', 'special_leave_count', 'half_day_leave_count', 'manual_attendance_count',
        'annual_leave_entitlement_snapshot', 'annual_leave_taken_ytd', 'annual_leave_balance_ytd', 'late_ytd_count',
        'sick_ytd_count', 'cumulative_verification_status', 'cumulative_verification_details',
        'source_accumulation_snapshot', 'source_import_id',
    ];

    protected function casts(): array
    {
        return [
            'cumulative_verification_details' => 'array',
            'source_accumulation_snapshot' => 'array',
            'mapped_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mappedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mapped_by_user_id');
    }

    public function sourceImport(): BelongsTo
    {
        return $this->belongsTo(AttendanceSummaryImport::class, 'source_import_id');
    }

    public function importRow(): HasOne
    {
        return $this->hasOne(AttendanceSummaryImportRow::class, 'monthly_attendance_summary_id');
    }
}
