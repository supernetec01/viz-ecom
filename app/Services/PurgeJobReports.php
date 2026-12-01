<?php

namespace App\Services;

use App\Support\MaintenanceDeletion;
use Illuminate\Support\Facades\DB;

class PurgeJobReports
{
    public function identifiers(bool $force): int
    {
        abort_unless(app()->runningInConsole(), 403);
        $query = DB::table('report_rate_events')->where('expires_at', '<=', now('UTC')->format('Y-m-d H:i:s.uP'));

        return $force ? $query->delete() : $query->count();
    }

    public function run(bool $force, int $limit): array
    {
        $limit = app(MaintenanceDeletion::class)->limit($limit, $force);
        $query = DB::table('reports')->whereRaw("((created_at AT TIME ZONE 'Asia/Ho_Chi_Minh') + INTERVAL '12 months') AT TIME ZONE 'Asia/Ho_Chi_Minh' <= ?", [now('UTC')->format('Y-m-d H:i:s.uP')]);
        $ids = (clone $query)->orderBy('created_at')->orderBy('id')->limit($limit)->pluck('id')->all();

        return ['dry_run' => ! $force, 'reports' => $force ? $query->whereIn('id', $ids)->delete() : count($ids)];
    }
}
