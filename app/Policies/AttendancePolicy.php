<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\User;

class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Administrator->value || $user->role === UserRole::Employee->value;
    }

    public function view(User $user, Attendance $attendance): bool
    {
        return $user->role === UserRole::Administrator->value
            || ($user->role === UserRole::Employee->value && $attendance->user_id === $user->id);
    }

    public function update(User $user, Attendance $attendance): bool
    {
        return $user->role === UserRole::Administrator->value;
    }
}
