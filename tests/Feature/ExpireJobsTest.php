<?php

use App\Services\ExpireJobs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-30T17:00:00Z')));

it('expires published and paused jobs at the inclusive deadline', function (string $status, int $offset) {
    $job = publishManagedJob(managedJob(jobManager()));
    DB::table('jobs')->where('id', $job->id)->update(['status' => $status, 'published_at' => now()->subDay(), 'expires_at' => now()->addSeconds($offset)]);
    $before = $job->fresh()->getAttributes();
    $count = app(ExpireJobs::class)->run();
    $after = $job->fresh()->getAttributes();
    expect($count)->toBe($offset <= 0 ? 1 : 0);
    expect($after['status'])->toBe($offset <= 0 ? 'expired' : $status);
    expect(array_diff_key($after, array_flip(['status', 'updated_at'])))->toBe(array_diff_key($before, array_flip(['status', 'updated_at'])));
})->with(['published', 'paused'])->with([-1, 0, 1]);

it('does not change drafts pending closed already expired or soft deleted jobs', function (string $status) {
    $job = publishManagedJob(managedJob(jobManager()));
    DB::table('jobs')->where('id', $job->id)->update(['status' => $status === 'deleted' ? 'published' : $status,
        'published_at' => now()->subDays(2), 'expires_at' => now()->subDay(), 'deleted_at' => $status === 'deleted' ? now() : null]);
    $before = $job->fresh()->getAttributes();
    expect(app(ExpireJobs::class)->run())->toBe(0);
    expect($job->fresh()->getAttributes())->toBe($before);
})->with(['draft', 'pending', 'closed', 'expired', 'deleted']);

it('runs twice without rewriting already expired records or historical dates', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    DB::table('jobs')->where('id', $job->id)->update(['published_at' => now()->subDay(), 'expires_at' => now()]);
    expect(app(ExpireJobs::class)->run())->toBe(1);
    $before = $job->fresh()->getAttributes();
    $this->travel(1)->hours();
    expect(app(ExpireJobs::class)->run())->toBe(0);
    expect($job->fresh()->getAttributes())->toBe($before);
});

it('expires legacy paused jobs without requiring missing draft address fields', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    DB::table('jobs')->where('id', $job->id)->update(['status' => 'paused', 'published_at' => now()->subDay(), 'expires_at' => now(), 'ward_name' => null, 'work_address' => null]);
    expect(app(ExpireJobs::class)->run())->toBe(1);
    expect($job->fresh()->status->value)->toBe('expired');
});

it('exposes the expiry command with a count and no repeated writes', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    DB::table('jobs')->where('id', $job->id)->update(['published_at' => now()->subDay(), 'expires_at' => now()]);
    $this->artisan('jobs:expire')->expectsOutput(__('maintenance.jobs_expired', ['count' => 1]))->assertSuccessful();
    $this->artisan('jobs:expire')->expectsOutput(__('maintenance.jobs_expired', ['count' => 0]))->assertSuccessful();
});

it('returns a generic command failure without logging database details', function () {
    Log::spy();
    $this->mock(ExpireJobs::class)->shouldReceive('run')->once()->andThrow(new RuntimeException('PRIVATE_DATA@example.test'));
    $this->artisan('jobs:expire')->expectsOutput(__('maintenance.expire_jobs_failed'))->assertFailed();
    Log::shouldHaveReceived('warning')->once()->with('maintenance_jobs_expiry_failed', ['error_code' => 'database_failed']);
});
