<?php

namespace App\Services;

use App\Jobs\QueueApplicationSummaries;
use App\Support\ApplicationRestriction;
use App\Support\MaintenanceDeletion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class NightlyMaintenance
{
    public function run(bool $force, int $limit, int $seconds): array
    {
        $limit = app(MaintenanceDeletion::class)->limit($limit, false);
        abort_unless($seconds > 0 && $seconds <= 300, 422);
        $productionAllowed = ! app()->isProduction() || config('maintenance.production_delete_enabled');
        $purgeApplications = $force && $productionAllowed && config('maintenance.retention_scheduled');
        $purgeLogs = $force && $productionAllowed && config('maintenance.audit_scheduled');
        $cleanup = $force && config('candidate-cleanup.scheduled_enabled') && (! app()->isProduction() || config('candidate-cleanup.production_force_enabled'));
        $tasks = [
            'expire_jobs' => fn () => ['changed' => $force ? app(ExpireJobs::class)->run() : DB::table('jobs')->whereNull('deleted_at')->whereIn('status', ['published', 'paused'])->where('expires_at', '<=', now('UTC'))->count(), 'dry_run' => ! $force],
            'mark_grants' => fn () => app(MarkExpiredGrants::class)->run($force, $limit),
            'reminders' => fn () => app(GrantReminders::class)->run($force, $limit),
            'application_retention' => fn () => app(PurgeExpiredApplications::class)->run($purgeApplications, $limit, $seconds),
            'log_retention' => fn () => app(PurgeExpiredLogs::class)->run($purgeLogs, $limit),
            'report_retention' => fn () => app(PurgeJobReports::class)->run($force && $productionAllowed && config('job-reports.retention_scheduled'), $limit),
            'sessions' => fn () => app(CleanExpiredSessions::class)->run($force && $productionAllowed, $limit),
            'candidate_cleanup' => function () use ($cleanup): array {
                $result = app(CleanCandidateFiles::class)->run($cleanup);

                return array_diff_key($result, ['items' => true, 'unattached_metadata_ids' => true]);
            },
            'application_summaries' => function () use ($force, $limit): array {
                $rows = DB::table('application_mail_totals')->where('total', '>', 0)->whereIn('job_id', app(ApplicationRestriction::class)->jobIds())
                    ->whereExists(fn ($q) => $q->selectRaw('1')->from('companies')->whereColumn('companies.id', 'application_mail_totals.company_id')->whereNull('companies.deleted_at'))
                    ->whereExists(fn ($q) => $q->selectRaw('1')->from('jobs')->whereColumn('jobs.id', 'application_mail_totals.job_id')->whereColumn('jobs.company_id', 'application_mail_totals.company_id')->whereNull('jobs.deleted_at'))
                    ->whereExists(fn ($q) => $q->selectRaw('1')->from('company_user')->join('users', 'users.id', '=', 'company_user.user_id')
                        ->whereColumn('company_user.company_id', 'application_mail_totals.company_id')->where('users.role', 'employer')->where('users.status', 'active')
                        ->whereNotExists(fn ($receipt) => $receipt->selectRaw('1')->from('application_mail_receipts')->whereColumn('application_mail_receipts.job_id', 'application_mail_totals.job_id')
                            ->whereColumn('application_mail_receipts.user_id', 'users.id')->where(fn ($done) => $done->whereColumn('notified_total', '>=', 'application_mail_totals.total')
                            ->orWhere('attempted_at', '>', now()->subHour()))))
                    ->orderBy('job_id')->limit($limit)->get(['job_id', 'company_id']);
                if ($force) {
                    foreach ($rows as $row) {
                        app(ApplicationSummaryQueue::class)->push(new QueueApplicationSummaries($row->job_id, $row->company_id));
                    }
                }

                return ['queued' => $rows->count(), 'dry_run' => ! $force];
            },
        ];
        $results = [];
        foreach ($tasks as $name => $task) {
            try {
                $report = $task();
                unset($report['ids']);
                $failed = ($report['failed'] ?? 0) > 0 || ($report['manual_review'] ?? 0) > 0 || ($report['safety_stops'] ?? []) !== [];
                $results[$name] = ['status' => $failed ? 'attention' : 'ok', 'result' => $report];
            } catch (Throwable) {
                $results[$name] = ['status' => 'error', 'error_code' => 'task_failed'];
            }
            try {
                Log::info('nightly_maintenance', ['task' => $name] + $results[$name]);
            } catch (Throwable) {
                $results[$name]['logging_error'] = 'log_failed';
                $results[$name]['status'] = 'attention';
            }
        }
        if ($force) {
            try {
                DB::table('maintenance_runs')->insert(['id' => (string) Str::ulid(), 'dry_run' => false, 'results' => json_encode($results, JSON_THROW_ON_ERROR), 'created_at' => now('UTC')]);
            } catch (Throwable) {
                $results['run_journal'] = ['status' => 'error', 'error_code' => 'journal_failed'];
                Log::warning('nightly_maintenance', ['error_code' => 'journal_failed']);
            }
        }

        return $results;
    }
}
