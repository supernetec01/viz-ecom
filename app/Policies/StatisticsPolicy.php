<?php

namespace App\Policies;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;

class StatisticsPolicy
{
    public function view(?User $actor): bool
    {
        return $actor !== null && User::query()->whereKey($actor->id)
            ->where('role', Role::Admin)->where('status', UserStatus::Active)->exists();
    }
}
