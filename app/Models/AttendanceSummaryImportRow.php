<?php

namespace App\Models;

use Database\Factories\AttendanceSummaryImportRowFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceSummaryImportRow extends Model
{
    /** @use HasFactory<AttendanceSummaryImportRowFactory> */
    use HasFactory;

    protected $fillable = [
        'import_id', 'worksheet_name', 'source_row_number', 'employee_number_source', 'month', 'year',
        'parsed_data', 'validation_status', 'validation_messages', 'mapped_user_id', 'mapped_by_user_id',
        'monthly_attendance_summary_id', 'mapping_history',
    ];

    protected function casts(): array
    {
        return [
            'parsed_data' => 'array',
            'validation_messages' => 'array',
            'mapping_history' => 'array',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(AttendanceSummaryImport::class, 'import_id');
    }

    public function mappedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mapped_user_id');
    }

    public function mappedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mapped_by_user_id');
    }

    public function monthlySummary(): BelongsTo
    {
        return $this->belongsTo(MonthlyAttendanceSummary::class, 'monthly_attendance_summary_id');
    }
}
