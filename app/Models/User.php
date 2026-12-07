<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'must_change_password', 'activated_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    protected $attributes = [
        'is_active' => true,
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'activated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function employeeProfile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function createdCompanyHolidays(): HasMany
    {
        return $this->hasMany(CompanyHoliday::class, 'created_by_user_id');
    }

    public function createdWorkSchedules(): HasMany
    {
        return $this->hasMany(CompanyWorkSchedule::class, 'created_by_user_id');
    }

    public function uploadedAttendanceSummaryImports(): HasMany
    {
        return $this->hasMany(AttendanceSummaryImport::class, 'uploaded_by_user_id');
    }

    public function monthlyAttendanceSummaries(): HasMany
    {
        return $this->hasMany(MonthlyAttendanceSummary::class);
    }

    public function accountAuditLogs(): HasMany
    {
        return $this->hasMany(EmployeeAccountAuditLog::class, 'user_id');
    }

    public function isActive(): bool
    {
        return $this->is_active;
    }
}
