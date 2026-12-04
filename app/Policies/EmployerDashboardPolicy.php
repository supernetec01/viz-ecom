<?php

namespace App\Policies;

use App\Models\User;
use App\Support\ApplicationRestriction;

class EmployerDashboardPolicy
{
    public function view(?User $actor): bool
    {
        return $actor !== null && app(ApplicationPolicy::class)->viewAny($actor)
            && ! app(ApplicationRestriction::class)->accountBlocked($actor->id);
    }
}
