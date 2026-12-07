<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;

class MonthlyAttendanceSummaryPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Administrator->value, UserRole::Employee->value], true);
    }

    public function view(User $user, MonthlyAttendanceSummary $summary): bool
    {
        return $user->role === UserRole::Administrator->value
            || ($user->role === UserRole::Employee->value && $summary->user_id === $user->id);
    }
}
