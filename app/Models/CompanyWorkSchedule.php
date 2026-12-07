<?php

namespace App\Models;

use Database\Factories\CompanyWorkScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyWorkSchedule extends Model
{
    /** @use HasFactory<CompanyWorkScheduleFactory> */
    use HasFactory;

    protected $fillable = ['effective_from', 'work_days', 'created_by_user_id'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'work_days' => 'array'];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
