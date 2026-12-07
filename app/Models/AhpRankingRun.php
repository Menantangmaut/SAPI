<?php

namespace App\Models;

use Database\Factories\AhpRankingRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AhpRankingRun extends Model
{
    /** @use HasFactory<AhpRankingRunFactory> */
    use HasFactory;

    protected $fillable = [
        'weight_profile_id', 'calculated_by_user_id', 'period_month', 'period_year', 'period_start', 'period_end',
        'calculated_at', 'comparison_matrix', 'normalized_matrix', 'priority_weights', 'lambda_max',
        'consistency_index', 'random_index', 'consistency_ratio', 'calendar_snapshot', 'period_workdays',
        'period_holidays', 'alternative_count', 'excluded_count',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'calculated_at' => 'datetime',
            'comparison_matrix' => 'array',
            'normalized_matrix' => 'array',
            'priority_weights' => 'array',
            'calendar_snapshot' => 'array',
            'lambda_max' => 'float',
            'consistency_index' => 'float',
            'random_index' => 'float',
            'consistency_ratio' => 'float',
            'period_month' => 'integer',
            'period_year' => 'integer',
            'period_workdays' => 'integer',
            'period_holidays' => 'integer',
            'alternative_count' => 'integer',
            'excluded_count' => 'integer',
        ];
    }

    public function weightProfile(): BelongsTo
    {
        return $this->belongsTo(AhpWeightProfile::class, 'weight_profile_id');
    }

    public function calculatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by_user_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(AhpRankingDetail::class, 'ranking_run_id');
    }
}
