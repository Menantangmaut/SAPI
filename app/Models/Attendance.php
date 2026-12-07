<?php

namespace App\Models;

use App\Enums\AttendanceType;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'attendance_date', 'attendance_type', 'check_in_at', 'recorded_at', 'is_late',
        'late_minutes', 'notes', 'recorded_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'attendance_type' => AttendanceType::class,
            'check_in_at' => 'datetime',
            'recorded_at' => 'datetime',
            'is_late' => 'boolean',
            'late_minutes' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AttendanceAuditLog::class);
    }

    public static function lateMinutesFor(Carbon $checkInAt, string $attendanceDate, string $cutoffTime): int
    {
        $cutoffAt = Carbon::parse($attendanceDate.' '.$cutoffTime, config('app.timezone'));
        $secondsLate = $checkInAt->getTimestamp() - $cutoffAt->getTimestamp();

        return $secondsLate > 0 ? (int) ceil($secondsLate / 60) : 0;
    }
}
