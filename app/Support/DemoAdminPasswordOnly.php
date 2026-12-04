<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;

final class DemoAdminPasswordOnly
{
    public static function enabled(): bool
    {
        return app()->environment('local') && config('demo.enabled') === true && config('demo.admin_password_only') === true
            && in_array(config('database.connections.pgsql.database'), ['viz_ecom_demo', 'viz_ecom_test'], true);
    }

    public static function allows(User $user): bool
    {
        if (! self::enabled()) {
            return false;
        }
        $actor = $user->fresh();

        return $actor !== null && $actor->status === UserStatus::Active && $actor->role === Role::Admin && $actor->email === 'admin@viz-ecom.test';
    }
}
