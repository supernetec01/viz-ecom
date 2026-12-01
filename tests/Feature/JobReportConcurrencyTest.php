<?php

use App\Enums\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

it('serializes two actual report submissions so one IP cannot report the same job twice', function () {
    config(['database.connections.report_committed' => config('database.connections.pgsql')]);
    $probe = DB::connection('report_committed');
    $default = config('database.default');
    $categoryExisted = $probe->table('job_categories')->where('slug', 'sales')->exists();
    $locationExisted = $probe->table('locations')->where('code', '01')->exists();
    $processes = [];
    $actor = $job = null;
    try {
        config(['database.default' => 'report_committed']);
        $probe->transaction(function () use (&$actor, &$job): void {
            $actor = jobManager(Role::Admin);
            $job = publishManagedJob(managedJob($actor));
        });
        config(['database.default' => $default]);
        $probe->beginTransaction();
        $probe->select("SELECT pg_advisory_xact_lock(hashtext('job-report-intake'))");
        $database = config('database.connections.pgsql');
        $environment = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '',
            'DB_HOST' => $database['host'], 'DB_PORT' => (string) $database['port'], 'DB_DATABASE' => 'viz_ecom_test',
            'DB_USERNAME' => $database['username'], 'DB_PASSWORD' => $database['password'], 'CACHE_STORE' => 'array',
            'REPORT_TEST_NOW' => CarbonImmutable::now('UTC')->toIso8601String()];
        $tag = 'report-'.Str::ulid();
        foreach (['a', 'b'] as $suffix) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/SubmitReportWorker.php'), (string) $job->id, $tag.'-'.$suffix], base_path(), $environment, timeout: 20);
            $process->start();
            $processes[] = $process;
        }
        $bothWaiting = false;
        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $probe->select('SELECT pg_stat_clear_snapshot()');
            $bothWaiting = $probe->selectOne("SELECT count(*) = 2 AS waiting FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'", [$tag.'-a', $tag.'-b'])->waiting;
            if ($bothWaiting) {
                break;
            }
            usleep(10000);
        }
        expect($bothWaiting)->toBeTrue(json_encode(array_map(fn ($process) => ['running' => $process->isRunning(), 'exit' => $process->getExitCode(), 'out' => $process->getOutput(), 'err' => substr($process->getErrorOutput(), 0, 1000)], $processes)));
        $probe->commit();
        $statuses = [];
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue();
            $statuses[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR)['status'];
        }
        sort($statuses);
        expect($statuses)->toBe([200, 429]);
        expect($probe->table('reports')->where('job_id', $job->id)->count())->toBe(1);
        expect($probe->table('report_rate_events')->where('job_id', $job->id)->count())->toBe(1);
    } finally {
        config(['database.default' => $default]);
        if ($probe->transactionLevel()) {
            $probe->rollBack();
        }
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
        if ($job) {
            $probe->table('audit_logs')->where('company_id', $job->company_id)->delete();
            foreach (['report_rate_events', 'reports'] as $table) {
                $probe->table($table)->where('job_id', $job->id)->delete();
            }
            $probe->table('staff_company')->where('company_id', $job->company_id)->delete();
            $probe->table('jobs')->where('id', $job->id)->delete();
            $probe->table('companies')->where('id', $job->company_id)->delete();
            $probe->table('users')->where('id', $actor->id)->delete();
            if (! $categoryExisted) {
                $probe->table('job_categories')->where('id', $job->category_id)->delete();
            }
            if (! $locationExisted) {
                $probe->table('locations')->where('id', $job->location_id)->delete();
            }
        }
        DB::purge('report_committed');
    }
});
