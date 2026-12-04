<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class CleanExpiredSessions
{
    public function run(bool $force, int $limit): array
    {
        $minutes = config('session.lifetime');
        $window = config('access-limits.window_seconds');
        $cooldown = config('access-limits.alert_cooldown_seconds');
        abort_unless(is_int($minutes) && $minutes > 0 && is_int($window) && $window > 0 && is_int($cooldown) && $cooldown > 0, 503);
        $queries = [
            'employer_sessions' => DB::table('employer_sessions')->where(fn ($q) => $q->whereNotNull('revoked_at')->orWhere('last_seen_at', '<=', now()->subMinutes($minutes))),
            'sessions' => DB::table('sessions')->where('last_activity', '<=', now()->subMinutes($minutes)->timestamp),
            'access_limit_states' => DB::table('access_limit_states')
                ->where(fn ($q) => $q->whereNull('file_started_at')->orWhere('file_started_at', '<=', now()->subSeconds($window)))
                ->where(fn ($q) => $q->whereNull('details_started_at')->orWhere('details_started_at', '<=', now()->subSeconds($window)))
                ->where(fn ($q) => $q->whereNull('alerted_at')->orWhere('alerted_at', '<=', now()->subSeconds($cooldown))),
        ];
        $report = ['dry_run' => ! $force];
        foreach ($queries as $table => $query) {
            $key = $table === 'access_limit_states' ? 'actor_id' : 'id';
            $ids = (clone $query)->orderBy($key)->limit($limit)->pluck($key)->all();
            $report[$table] = $force ? $query->whereIn($key, $ids)->delete() : count($ids);
        }

        return $report;
    }
}
