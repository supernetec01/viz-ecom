<?php

use App\Models\Job;
use App\Services\PurgeJobReports;
use App\Services\RecordAudit;
use App\Services\SubmitJobReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.debug' => false, 'job-reports.hmac_key' => str_repeat('test-only-report-key-', 3)]);
    $this->travelTo(CarbonImmutable::parse('2026-11-30T05:00:00Z'));
    Cache::flush();
    $this->captchaValid = true;
    Http::fake(fn () => Http::response(['success' => $this->captchaValid]));
});

function reportInput(array $overrides = []): array
{
    return array_replace(['reason' => 'scam', 'cf-turnstile-response' => (string) Str::uuid()], $overrides);
}

it('rejects missing and unknown reasons without storing or verifying a report', function (mixed $reason) {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->postJson('/bao-cao-tin/'.$job->id, reportInput(['reason' => $reason]))->assertUnprocessable();
    expect(DB::table('reports')->count())->toBe(0);
    expect(DB::table('report_rate_events')->count())->toBe(0);
    Http::assertNothingSent();
})->with([null, '', 'forged', [['scam']]]);

it('rejects Turnstile failure and replay without consuming valid report quotas', function (bool $replay) {
    $job = publishManagedJob(managedJob(jobManager()));
    $input = reportInput();
    if ($replay) {
        $this->post('/bao-cao-tin/'.$job->id, $input)->assertRedirect(route('reports.thanks'));
    } else {
        $this->captchaValid = false;
    }
    $this->postJson('/bao-cao-tin/'.$job->id, $input)->assertUnprocessable();
    expect(DB::table('reports')->count())->toBe($replay ? 1 : 0);
})->with([false, true]);

it('has no free text fields and limits Cloudflare CSP permission to the report form', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $response = $this->get('/bao-cao-tin/'.$job->id)->assertOk()->assertSee('report_job')->assertDontSee($job->title);
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
    $names = [];
    foreach ((new DOMXPath($document))->query('//form//input|//form//textarea|//form//select') as $node) {
        $names[] = $node->getAttribute('name');
    }
    expect($names)->toBe(['_token', 'reason']);
    $csp = $response->headers->get('Content-Security-Policy');
    preg_match('/script-src ([^;]+)/', $csp, $script);
    expect($script[1])->toContain('nonce-', 'https://challenges.cloudflare.com')->not->toContain('unsafe-inline', 'unsafe-eval');
    expect($csp)->toContain('frame-src https://challenges.cloudflare.com');
    foreach (['/', '/login', '/bao-cao-da-nhan'] as $url) {
        expect($this->get($url)->headers->get('Content-Security-Policy'))->not->toContain('https://challenges.cloudflare.com', 'unsafe-eval');
    }
});

it('stores no reporter identity or arbitrary input in reports audit or flashed session', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.91'])->post('/bao-cao-tin/'.$job->id,
        reportInput(['name' => 'PRIVATE_REPORTER', 'email' => 'PRIVATE@example.test', 'phone' => '0912345678', 'note' => 'PRIVATE_NOTE']))->assertRedirect(route('reports.thanks'));
    expect(json_encode(DB::table('reports')->get()))->not->toContain('203.0.113.91', 'PRIVATE', '0912345678', 'fingerprint');
    expect(json_encode(DB::table('audit_logs')->get()))->not->toContain('203.0.113.91', 'PRIVATE', '0912345678');
    expect(session()->get('_old_input'))->toBeNull();
    $row = DB::table('report_rate_events')->sole();
    expect($row->fingerprint)->toBe(hash_hmac('sha256', inet_pton('203.0.113.91'), config('job-reports.hmac_key')));
    expect($row->fingerprint)->not->toBe(hash('sha256', '203.0.113.91'));
    $this->get('/bao-cao-da-nhan')->assertOk()->assertDontSee($job->title)->assertDontSee('PRIVATE_REPORTER');
});

it('limits to three valid reports per IP in a rolling hour', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.92']);
    $jobs = collect(range(1, 4))->map(fn () => publishManagedJob(managedJob(jobManager())));
    foreach ($jobs->take(3) as $job) {
        $this->post('/bao-cao-tin/'.$job->id, reportInput())->assertRedirect(route('reports.thanks'));
    }
    $this->postJson('/bao-cao-tin/'.$jobs->last()->id, reportInput())->assertStatus(429)->assertHeader('Retry-After', '3600');
    $this->travel(3599)->seconds();
    $this->postJson('/bao-cao-tin/'.$jobs->last()->id, reportInput())->assertStatus(429);
    $this->travel(1)->seconds();
    $this->post('/bao-cao-tin/'.$jobs->last()->id, reportInput())->assertRedirect(route('reports.thanks'));
    expect(DB::table('reports')->count())->toBe(4);
});

it('enforces the rolling 24 hour per job limit at the exact boundary', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->post('/bao-cao-tin/'.$job->id, reportInput())->assertRedirect(route('reports.thanks'));
    $this->travel(86399)->seconds();
    $this->postJson('/bao-cao-tin/'.$job->id, reportInput())->assertStatus(429)->assertHeader('Retry-After', '1');
    $this->travel(1)->seconds();
    $this->post('/bao-cao-tin/'.$job->id, reportInput())->assertRedirect(route('reports.thanks'));
    expect(DB::table('reports')->count())->toBe(2);
    expect(DB::table('report_rate_events')->count())->toBe(1);
});

it('canonicalizes IPv4 mapped IPv6 addresses before HMAC quota checks', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->withServerVariables(['REMOTE_ADDR' => '::ffff:203.0.113.93'])->post('/bao-cao-tin/'.$job->id, reportInput())->assertRedirect();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.93'])->postJson('/bao-cao-tin/'.$job->id, reportInput())->assertStatus(429);
});

it('deletes expired HMAC events after 24 hours without deleting anonymous reports', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->post('/bao-cao-tin/'.$job->id, reportInput())->assertRedirect();
    $this->travel(86399)->seconds();
    expect(app(PurgeJobReports::class)->identifiers(false))->toBe(0);
    $this->travel(1)->seconds();
    expect(app(PurgeJobReports::class)->identifiers(false))->toBe(1);
    expect(DB::table('report_rate_events')->count())->toBe(1);
    $this->artisan('reports:purge --identifiers --force')->assertSuccessful();
    expect(DB::table('report_rate_events')->count())->toBe(0);
    expect(DB::table('reports')->count())->toBe(1);
});

it('does not automatically hide a job after many reports', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    foreach (range(1, 8) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$i])->post('/bao-cao-tin/'.$job->id, reportInput())->assertRedirect();
    }
    expect(Job::publiclyVisible()->whereKey($job->id)->exists())->toBeTrue();
    expect(DB::table('reports')->where('status', 'pending')->count())->toBe(8);
    expect(DB::table('job_moderations')->count())->toBe(0);
});

it('fails closed when the report HMAC secret is missing', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    config(['job-reports.hmac_key' => '']);
    $this->postJson('/bao-cao-tin/'.$job->id, reportInput())->assertStatus(503);
    expect(DB::table('reports')->count())->toBe(0);
    Http::assertNothingSent();
});

it('rolls back a report and its quota when audit fails without leaking exception data', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->mock(RecordAudit::class)->shouldReceive('reportSubmitted')->andThrow(new RuntimeException('PRIVATE_ERROR'));
    $this->postJson('/bao-cao-tin/'.$job->id, reportInput())->assertStatus(503)->assertDontSee('PRIVATE_ERROR');
    expect(DB::table('reports')->count())->toBe(0)->and(DB::table('report_rate_events')->count())->toBe(0);
});

it('purges reports only after twelve calendar months with dry run force and production gates', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    foreach ([0, 1] as $seconds) {
        DB::table('reports')->insert(['job_id' => $job->id, 'reason' => 'other', 'created_at' => now()->subYear()->addSeconds($seconds)]);
    }
    expect(app(PurgeJobReports::class)->run(false, 50)['reports'])->toBe(1);
    expect(DB::table('reports')->count())->toBe(2);
    expect(app(PurgeJobReports::class)->run(true, 50)['reports'])->toBe(1);
    expect(DB::table('reports')->count())->toBe(1);
    $this->app->detectEnvironment(fn () => 'production');
    $this->artisan('reports:purge --force')->assertFailed();
    expect(DB::table('reports')->count())->toBe(1);
});

it('does not persist raw reporter IP or user agent through the database session driver', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    config(['session.driver' => 'database']);
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.94'])->withHeader('User-Agent', 'PRIVATE_REPORT_BROWSER')
        ->get('/bao-cao-tin/'.$job->id)->assertOk();
    expect(DB::table('sessions')->count())->toBeGreaterThan(0);
    expect(DB::table('sessions')->whereNotNull('ip_address')->count())->toBe(0);
    expect(DB::table('sessions')->where('user_agent', '<>', '')->count())->toBe(0);
    $this->withCookie(config('session.cookie'), app('session.store')->getId())->get('/')->assertOk();
    expect(DB::table('sessions')->pluck('ip_address')->all())->toBe(['203.0.113.94']);
});

it('accepts only the report Turnstile action and production hostname', function (string $action, string $hostname, bool $allowed) {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->app->detectEnvironment(fn () => 'production');
    config(['turnstile.site_key' => 'real-site-config', 'turnstile.secret_key' => 'real-secret-config', 'app.url' => 'https://jobs.example.test']);
    Http::swap(new Factory);
    Http::fake(fn () => Http::response(['success' => true, 'action' => $action, 'hostname' => $hostname]));
    try {
        app(SubmitJobReport::class)->submit((string) $job->id, '203.0.113.95', reportInput());
        expect($allowed)->toBeTrue();
    } catch (ValidationException) {
        expect($allowed)->toBeFalse();
    }
    expect(DB::table('reports')->count())->toBe($allowed ? 1 : 0);
})->with([['report_job', 'jobs.example.test', true], ['apply_job', 'jobs.example.test', false], ['report_job', 'foreign.test', false]]);

it('rejects captcha service errors and timeouts without storing a report or leaking the exception', function (bool $timeout) {
    $job = publishManagedJob(managedJob(jobManager()));
    Http::swap(new Factory);
    Http::fake(function () use ($timeout) {
        if ($timeout) {
            throw new ConnectionException('PRIVATE_CAPTCHA_SECRET');
        }

        return Http::response([], 500);
    });
    $this->postJson('/bao-cao-tin/'.$job->id, reportInput())->assertUnprocessable()->assertDontSee('PRIVATE_CAPTCHA_SECRET');
    expect(DB::table('reports')->count())->toBe(0)->and(DB::table('report_rate_events')->count())->toBe(0);
})->with([false, true]);

it('does not trust forged forwarded IP headers to bypass report limits', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->withHeader('X-Forwarded-For', '203.0.113.96')->post('/bao-cao-tin/'.$job->id, reportInput())->assertRedirect();
    $this->withHeader('X-Forwarded-For', '203.0.113.97')->postJson('/bao-cao-tin/'.$job->id, reportInput())->assertStatus(429);
});
