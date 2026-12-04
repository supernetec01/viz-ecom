<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\DemoAdminPasswordOnly;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

class DisableDemoAdminMfa extends Command
{
    protected $signature = 'demo:disable-admin-mfa';

    protected $description = 'Disable MFA only for the explicitly opted-in local Docker demo admin';

    public function handle(): int
    {
        if (! DemoAdminPasswordOnly::enabled()) {
            $this->error('Requires the local demo database and explicit DEMO_ADMIN_PASSWORD_ONLY=true.');

            return self::FAILURE;
        }
        $changed = DB::transaction(function (): ?bool {
            $user = User::where('email', 'admin@viz-ecom.test')->where('role', Role::Admin)->where('status', UserStatus::Active)->lockForUpdate()->first();
            if (! $user) {
                return null;
            }
            if (! $user->two_factor_secret && ! $user->two_factor_recovery_codes && ! $user->two_factor_confirmed_at) {
                return false;
            }
            app(DisableTwoFactorAuthentication::class)($user);
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            return true;
        });
        if ($changed === null) {
            $this->error('The active local demo admin was not found; no account was changed.');

            return self::FAILURE;
        }
        $this->info($changed ? 'Demo admin MFA disabled. Sign in again with email and password.' : 'Demo admin MFA is already disabled.');

        return self::SUCCESS;
    }
}
