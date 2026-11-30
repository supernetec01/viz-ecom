<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ExpireJobs
{
    public function run(?CarbonImmutable $at = null): int
    {
        $at = ($at ?? CarbonImmutable::now('UTC'))->utc();

        // Conditional SQL rechecks the state under PostgreSQL's row update lock.
        // Avoid draft form validation when expiring legacy jobs with incomplete addresses.
        return DB::table('jobs')->whereNull('deleted_at')->whereIn('status', ['published', 'paused'])
            ->whereNotNull('expires_at')->where('expires_at', '<=', $at->format('Y-m-d H:i:s.uP'))
            ->update(['status' => 'expired', 'updated_at' => $at]);
    }
}
