<?php

namespace App\Models;

use Database\Factories\CompanyHolidayFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanyHoliday extends Model
{
    /** @use HasFactory<CompanyHolidayFactory> */
    use HasFactory;

    protected $fillable = ['holiday_date', 'name', 'type', 'description', 'created_by_user_id'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date'];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(CompanyHolidayAuditLog::class);
    }
}
