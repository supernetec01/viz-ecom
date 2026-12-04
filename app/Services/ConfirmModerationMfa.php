<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Throwable;

class ConfirmModerationMfa
{
    public function verify(User $actor, mixed $code): void
    {
        $key = 'company-unlock:'.$actor->id;
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, __('reports.code_failed'), ['Retry-After' => (string) max(1, RateLimiter::availableIn($key))]);
        RateLimiter::hit($key, 60);
        $valid = false;
        try {
            if (is_string($code) && preg_match('/\A[0-9]{6}\z/D', $code) && $actor->hasEnabledTwoFactorAuthentication()) {
                $valid = Cache::lock('company-unlock-mfa:'.$actor->id, 10)->block(1, function () use ($actor, $code): bool {
                    $stamp = 'moderation-code:'.hash_hmac('sha256', $actor->id.'|'.$code, config('app.key'));
                    if (Cache::has($stamp) || ! app(TwoFactorAuthenticationProvider::class)->verify(decrypt($actor->two_factor_secret), $code)) {
                        return false;
                    }

                    return Cache::add($stamp, true, 120);
                });
            }
        } catch (Throwable) { /* Fail closed; never log a code, secret, or exception body. */
        }
        if (! $valid) {
            throw ValidationException::withMessages(['code' => __('reports.code_failed')]);
        }
    }
}
