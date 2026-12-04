<?php

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require_once __DIR__.'/../Support/StatisticsFixtures.php';

uses(RefreshDatabase::class);

it('atomically preserves increments from two real concurrent processes in one daily bucket', function () {
    config(['database.connections.statistics_committed' => config('database.connections.pgsql')]);
    $probe = DB::connection('statistics_committed');
    $default = config('database.default');
    $categoryExisted = $probe->table('job_categories')->where('slug', 'sales')->exists();
    $locationExisted = $probe->table('locations')->where('code', '01')->exists();
    $processes = [];
    $f = null;
    try {
        config(['database.default' => 'statistics_committed']);
        $f = $probe->transaction(function () {
            $fixture = statisticsFixture();
            publishManagedJob($fixture['job']);

            return $fixture;
        });
        config(['database.default' => $default]);
        // Capture after publication so a second-boundary during setup cannot make the worker see a future job.
        $at = CarbonImmutable::now('UTC');
        $day = $at->setTimezone('Asia/Ho_Chi_Minh')->toDateString();
        $probe->table('job_page_opens')->insert(['job_id' => $f['job']->id, 'viewed_on' => $day, 'total' => 0]);
        $probe->beginTransaction();
        $probe->table('job_page_opens')->where('job_id', $f['job']->id)->lockForUpdate()->first();
        $db = config('database.connections.pgsql');
        $environment = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '',
            'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'], 'DB_DATABASE' => 'viz_ecom_test', 'DB_USERNAME' => $db['username'],
            'DB_PASSWORD' => $db['password'], 'CACHE_STORE' => 'array', 'STATISTICS_TEST_NOW' => $at->toIso8601String()];
        $tag = 'statistics-'.Str::ulid();
        foreach (['a', 'b'] as $suffix) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/PageOpenWorker.php'), (string) $f['job']->id, $tag.'-'.$suffix], base_path(), $environment, timeout: 30);
            $process->start();
            $processes[] = $process;
        }
        $waiting = false;
        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $probe->select('SELECT pg_stat_clear_snapshot()');
            $waiting = $probe->selectOne("SELECT count(*) = 2 AS waiting FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'", [$tag.'-a', $tag.'-b'])->waiting;
            if ($waiting) {
                break;
            }
            usleep(10000);
        }
        expect($waiting)->toBeTrue();
        $probe->commit();
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue();
        }
        expect((int) $probe->table('job_page_opens')->where('job_id', $f['job']->id)->value('total'))->toBe(40);
        expect($probe->table('job_page_opens')->where('job_id', $f['job']->id)->count())->toBe(1);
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
        if ($f) {
            $probe->table('job_page_opens')->where('job_id', $f['job']->id)->delete();
            $probe->table('staff_company')->where('company_id', $f['job']->company_id)->delete();
            $probe->table('jobs')->where('id', $f['job']->id)->delete();
            $probe->table('companies')->where('id', $f['job']->company_id)->delete();
            $probe->table('users')->where('id', $f['admin']->id)->delete();
            if (! $categoryExisted) {
                $probe->table('job_categories')->where('id', $f['job']->category_id)->delete();
            }
            if (! $locationExisted) {
                $probe->table('locations')->where('id', $f['job']->location_id)->delete();
            }
        }
        DB::purge('statistics_committed');
    }
});
