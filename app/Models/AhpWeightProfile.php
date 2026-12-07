<?php

namespace App\Models;

use Database\Factories\AhpWeightProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AhpWeightProfile extends Model
{
    /** @use HasFactory<AhpWeightProfileFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'pairwise_judgments', 'comparison_matrix', 'normalized_matrix', 'priority_weights',
        'lambda_max', 'consistency_index', 'random_index', 'consistency_ratio', 'iterations',
        'is_consistent', 'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'pairwise_judgments' => 'array',
            'comparison_matrix' => 'array',
            'normalized_matrix' => 'array',
            'priority_weights' => 'array',
            'lambda_max' => 'float',
            'consistency_index' => 'float',
            'random_index' => 'float',
            'consistency_ratio' => 'float',
            'iterations' => 'integer',
            'is_consistent' => 'boolean',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function rankingRuns(): HasMany
    {
        return $this->hasMany(AhpRankingRun::class, 'weight_profile_id');
    }
}
