<?php

namespace App\Models;

use Database\Factories\AhpRankingDetailFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AhpRankingDetail extends Model
{
    /** @use HasFactory<AhpRankingDetailFactory> */
    use HasFactory;

    protected $fillable = [
        'ranking_run_id', 'user_id', 'employee_number', 'employee_name', 'department_name', 'position', 'hire_date',
        'status', 'workdays_count', 'holidays_count', 'attendance_count', 'late_events', 'late_minutes',
        'raw_criteria', 'normalized_values', 'weighted_contributions', 'final_score', 'rank_position',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'raw_criteria' => 'array',
            'normalized_values' => 'array',
            'weighted_contributions' => 'array',
            'final_score' => 'float',
            'rank_position' => 'integer',
            'workdays_count' => 'integer',
            'holidays_count' => 'integer',
            'attendance_count' => 'integer',
            'late_events' => 'integer',
            'late_minutes' => 'integer',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(AhpRankingRun::class, 'ranking_run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
