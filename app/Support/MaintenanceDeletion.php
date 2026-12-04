<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class MaintenanceDeletion
{
    public function limit(int $requested, bool $force): int
    {
        abort_unless(app()->runningInConsole(), 403);
        if ($force && app()->isProduction() && ! config('maintenance.production_delete_enabled')) {
            throw ValidationException::withMessages(['force' => __('maintenance.production_blocked')]);
        }
        $cap = app()->isProduction() ? config('maintenance.production_batch_limit') : config('maintenance.batch_limit');
        abort_unless(is_int($cap) && $cap > 0 && $cap <= 1000 && $requested > 0, 503);

        return min($requested, $cap);
    }
}
