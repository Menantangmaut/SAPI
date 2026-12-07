<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Administrator->value;
    }

    public function view(User $user, User $model): bool
    {
        return $user->role === UserRole::Administrator->value
            || ($user->role === UserRole::Employee->value && $user->is($model));
    }

    public function update(User $user, User $model): bool
    {
        return $user->role === UserRole::Administrator->value
            || ($user->role === UserRole::Employee->value && $user->is($model));
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Administrator->value;
    }
}
