<?php

namespace App\Services;

use App\Support\MaintenanceDeletion;
use App\Support\MaintenanceWindow;
use Illuminate\Support\Facades\DB;

class PurgeExpiredLogs
{
    public function run(bool $force, int $limit): array
    {
        $limit = app(MaintenanceDeletion::class)->limit($limit, $force);
        $window = app(MaintenanceWindow::class);
        $alerts = $window->expired(DB::table('access_alerts'))->orderBy('id')->limit($limit)->pluck('id')->all();
        $notifications = $window->expired(DB::table('notifications'))->whereRaw("(
            data::jsonb ->> 'retention_group' IN ('access_alert', 'maintenance_alert', 'grant_reminder') OR
            EXISTS (SELECT 1 FROM jsonb_array_elements(CASE WHEN jsonb_typeof(data::jsonb -> 'actions') = 'array' THEN data::jsonb -> 'actions' ELSE '[]'::jsonb END) AS action
                WHERE action ->> 'url' ~ '/app/canh-bao-truy-cap$')
            )")->orderBy('created_at')->orderBy('id')->limit($limit)->pluck('id')->all();
        $audit = app(RecordAudit::class)->purgeExpired($force, $limit);
        if ($force) {
            $window->expired(DB::table('access_alerts'))->whereIn('id', $alerts)->delete();
            $window->expired(DB::table('notifications'))->whereIn('id', $notifications)->delete();
        }

        return ['dry_run' => ! $force, 'audit_logs' => $audit, 'access_alerts' => count($alerts), 'notifications' => count($notifications)];
    }
}
