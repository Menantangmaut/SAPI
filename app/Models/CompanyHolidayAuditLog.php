<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyHolidayAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'company_holiday_id', 'administrator_user_id', 'holiday_date', 'action',
        'before_data', 'after_data', 'reason', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'holiday_date' => 'date',
            'before_data' => 'array',
            'after_data' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function holiday(): BelongsTo
    {
        return $this->belongsTo(CompanyHoliday::class, 'company_holiday_id');
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrator_user_id');
    }
}
