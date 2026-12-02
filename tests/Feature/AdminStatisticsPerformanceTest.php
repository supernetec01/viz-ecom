<?php

use App\Services\AdminStatistics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/StatisticsFixtures.php';

uses(RefreshDatabase::class);

it('aggregates ten thousand rows per input table with bounded queries and records actual plans', function () {
    $f = statisticsFixture();
    $applications = $orders = $opens = [];
    for ($i = 0; $i < 10000; $i++) {
        $date = CarbonImmutable::parse('2026-12-01 00:00:00', 'Asia/Ho_Chi_Minh')->subMonths($i % 100)->utc()->format('Y-m-d H:i:sP');
        $applications[] = ['id' => (string) Str::ulid(), 'company_id' => $f['job']->company_id, 'job_id' => $f['job']->id,
            'full_name' => 'PRIVATE_PERFORMANCE', 'phone_normalized' => '08'.str_pad((string) $i, 8, '0', STR_PAD_LEFT),
            'consent_given' => true, 'consented_at' => $date, 'submitted_at' => $date, 'status' => ['new', 'viewed', 'interview', 'hired', 'rejected'][$i % 5],
            'source' => ['zalo', 'facebook', 'direct', 'private-source'][$i % 4], 'deleted_at' => $i % 3 === 0 ? $date : null];
        $orders[] = ['company_id' => $f['job']->company_id, 'job_id' => $f['job']->id, 'type' => $i % 2 === 0 ? 'access_grant' : 'job_boost',
            'amount' => 1000, 'status' => 'paid', 'method' => 'bank_transfer', 'confirmed_at' => $date, 'confirmed_by' => $f['admin']->id];
        $opens[] = ['job_id' => $f['job']->id, 'viewed_on' => CarbonImmutable::parse('2000-01-01')->addDays($i)->toDateString(), 'total' => 2];
        if (count($applications) === 500) {
            DB::table('applications')->insert($applications);
            DB::table('orders')->insert($orders);
            DB::table('job_page_opens')->insert($opens);
            $applications = $orders = $opens = [];
        }
    }
    DB::statement('ANALYZE applications');
    DB::statement('ANALYZE orders');
    DB::statement('ANALYZE job_page_opens');
    DB::enableQueryLog();
    DB::flushQueryLog();
    $started = hrtime(true);
    $result = app(AdminStatistics::class)->report($f['admin'], '2026-12', '2026-12');
    $elapsedMs = (hrtime(true) - $started) / 1000000;
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect($result['total']['applications'])->toBe(100)->and($result['total']['revenue'])->toBe('100000')->and($result['total']['opens'])->toBe(62);
    expect(count($queries))->toBeLessThanOrEqual(6);
    expect($elapsedMs)->toBeLessThan(5000);
    $plans = [];
    foreach ($queries as $query) {
        if (! str_contains($query['query'], 'buckets') && ! str_contains($query['query'], '"orders"') && ! str_contains($query['query'], '"job_page_opens"')) {
            continue;
        }
        $raw = DB::select('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$query['query'], $query['bindings']);
        $plan = json_decode($raw[0]->{'QUERY PLAN'}, true, flags: JSON_THROW_ON_ERROR)[0];
        $indexes = [];
        $walk = function (array $node) use (&$walk, &$indexes): void {
            if (isset($node['Index Name'])) {
                $indexes[] = $node['Index Name'];
            }
            foreach ($node['Plans'] ?? [] as $child) {
                $walk($child);
            }
        };
        $walk($plan['Plan']);
        $plans[] = ['execution_ms' => $plan['Execution Time'], 'rows_returned' => $plan['Plan']['Actual Rows'], 'indexes' => $indexes];
    }
    expect($plans)->toHaveCount(3);
    $directory = base_path('.runtime');
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    file_put_contents($directory.'/t45-benchmark.json', json_encode(['rows_per_table' => 10000, 'tables' => 3,
        'report_ms' => $elapsedMs, 'query_count' => count($queries), 'plans' => $plans], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
});
