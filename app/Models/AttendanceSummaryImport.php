<?php

namespace App\Models;

use Database\Factories\AttendanceSummaryImportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceSummaryImport extends Model
{
    /** @use HasFactory<AttendanceSummaryImportFactory> */
    use HasFactory;

    protected $fillable = [
        'original_filename', 'stored_path', 'file_hash', 'month', 'year', 'uploaded_by_user_id',
        'imported_at', 'status', 'success_count', 'failure_count', 'skipped_count', 'worksheet_summary',
    ];

    protected function casts(): array
    {
        return [
            'imported_at' => 'datetime',
            'worksheet_summary' => 'array',
        ];
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(AttendanceSummaryImportRow::class, 'import_id');
    }

    public function summaries(): HasMany
    {
        return $this->hasMany(MonthlyAttendanceSummary::class, 'source_import_id');
    }
}
