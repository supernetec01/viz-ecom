<?php

use App\Enums\Role;
use App\Jobs\QueueApplicationSummaries;
use App\Mail\GrantReminderMail;
use App\Models\User;
use App\Services\CleanExpiredSessions;
use App\Services\DeliverGrantReminder;
use App\Services\ExpireJobs;
use App\Services\GrantReminders;
use App\Services\MarkExpiredGrants;
use App\Services\NightlyMaintenance;
use App\Services\PurgeExpiredLogs;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/ApplicationPolicyFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-30 05:00:00 UTC');
    config(['app.debug' => false]);
    Storage::fake('candidate-files');
    Queue::fake();
    Mail::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function grantReminderFixture(int $hours = 48): array
{
    $f = applicationAccessFixture();
    $grant = applicationAccessGrant($f, ['ends_at' => now()->addHours($hours)]);

    return $f + compact('grant');
}

it('rechecks reminder recipient status role membership and company before delivery', function (string $change) {
    $f = grantReminderFixture();
    app(GrantReminders::class)->run(true, 50);
    $id = DB::table('grant_reminders')->value('id');
    match ($change) {
        'locked' => DB::table('users')->where('id', $f['employer']->id)->update(['status' => 'locked']),
        'role' => DB::table('users')->where('id', $f['employer']->id)->update(['role' => 'admin']),
        'membership' => $f['job']->company->employers()->detach($f['employer']),
        default => $f['job']->company->delete(),
    };
    app(DeliverGrantReminder::class)->send($id);
    Mail::assertNothingSent();
    expect(DB::table('notifications')->count())->toBe(0);
    expect(DB::table('grant_reminders')->value('email_status'))->toBe('cancelled');
})->with(['locked', 'role', 'membership', 'company']);

it('does not remind foreign admin or staff accounts even if incorrectly linked to the company', function () {
    $f = grantReminderFixture();
    $staff = jobManager(Role::Staff);
    $foreign = jobManager(Role::Employer);
    $f['job']->company->employers()->attach([$f['admin']->id, $staff->id]);
    app(GrantReminders::class)->run(true, 50);
    expect(DB::table('grant_reminders')->pluck('user_id')->all())->toBe([$f['employer']->id])->not->toContain($foreign->id);
});

it('reminds once within three days including missed schedules and short grants', function (int $hours) {
    $f = grantReminderFixture($hours);
    app(GrantReminders::class)->run(false, 50);
    expect(DB::table('grant_reminders')->count())->toBe(0);
    app(GrantReminders::class)->run(true, 50);
    $id = DB::table('grant_reminders')->value('id');
    app(DeliverGrantReminder::class)->send($id);
    app(DeliverGrantReminder::class)->send($id);
    app(GrantReminders::class)->run(true, 50);
    Mail::assertSent(GrantReminderMail::class, 1);
    Mail::assertSent(GrantReminderMail::class, function ($mail) use ($f) {
        $html = $mail->render();
        expect($html)->toContain($f['job']->title, 'Managed company', url('/app'))
            ->not->toContain('PRIVATE_CONTACT', '0912345678', 'CANDIDATE_VISIBLE_NAME', $f['applicationId']);

        return $mail->hasTo($f['employer']->email);
    });
    expect(DB::table('notifications')->count())->toBe(1);
    expect(DB::table('grant_reminders')->value('email_status'))->toBe('sent');
})->with([72, 48, 1]);

it('does not remind expired revoked or distant grants', function (string $case) {
    $f = grantReminderFixture($case === 'distant' ? 73 : 48);
    if ($case !== 'distant') {
        DB::table('access_grants')->where('id', $f['grant']->id)->update($case === 'revoked' ? ['status' => 'revoked'] : ['ends_at' => now()]);
    }
    expect(app(GrantReminders::class)->run(true, 50)['grants'])->toBe(0);
    expect(DB::table('grant_reminders')->count())->toBe(0);
})->with(['expired', 'revoked', 'distant']);

it('suppresses queued reminders if a consecutive grant has since been confirmed', function () {
    $f = grantReminderFixture();
    app(GrantReminders::class)->run(true, 50);
    $id = DB::table('grant_reminders')->value('id');
    applicationAccessGrant($f, ['starts_at' => $f['grant']->ends_at, 'ends_at' => $f['grant']->ends_at->addDays(7)]);
    app(DeliverGrantReminder::class)->send($id);
    expect(app(GrantReminders::class)->run(true, 50)['grants'])->toBe(0);
    Mail::assertNothingSent();
    expect(DB::table('notifications')->count())->toBe(0);
});

it('does not replay mail after an ambiguous SMTP failure', function () {
    grantReminderFixture();
    app(GrantReminders::class)->run(true, 50);
    $id = DB::table('grant_reminders')->value('id');
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('PRIVATE_SMTP_SECRET'));
    app(DeliverGrantReminder::class)->send($id);
    app(DeliverGrantReminder::class)->send($id);
    expect(DB::table('grant_reminders')->value('email_status'))->toBe('uncertain');
    expect(DB::table('notifications')->count())->toBe(1);
    expect(app(GrantReminders::class)->run(true, 50)['recipients'])->toBe(0);
});

it('bounds pre-send failures with delayed retries', function () {
    grantReminderFixture();
    app(GrantReminders::class)->run(true, 50);
    $id = DB::table('grant_reminders')->value('id');
    Event::listen(NotificationSending::class, fn () => throw new RuntimeException('PRIVATE_NOTIFICATION_ERROR'));
    foreach ([0, 60, 300] as $delay) {
        CarbonImmutable::setTestNow(now()->addSeconds($delay));
        app(DeliverGrantReminder::class)->send($id);
    }
    expect(DB::table('grant_reminders')->value('attempts'))->toBe(3);
    expect(DB::table('grant_reminders')->value('email_status'))->toBe('failed');
    Mail::assertNothingSent();
    expect(DB::table('notifications')->count())->toBe(0);
});

it('marks expired grants once without revoking them or changing the paid order', function () {
    $f = grantReminderFixture();
    DB::table('access_grants')->where('id', $f['grant']->id)->update(['ends_at' => now()]);
    expect(app(MarkExpiredGrants::class)->run(false, 50)['marked'])->toBe(1);
    expect(DB::table('access_grants')->value('expiry_noted_at'))->toBeNull();
    expect(app(MarkExpiredGrants::class)->run(true, 50)['marked'])->toBe(1);
    expect(app(MarkExpiredGrants::class)->run(true, 50)['marked'])->toBe(0);
    expect($f['grant']->fresh()->status)->toBe('active')->and($f['grant']->fresh()->isEffective())->toBeFalse();
    expect($f['grant']->order->fresh()->status)->toBe('paid');
});

it('purges audit and alert records at exactly twelve calendar months while keeping unrelated notifications', function () {
    $f = grantReminderFixture();
    foreach ([0, 1] as $second) {
        $created = now()->subYear()->addSeconds($second);
        DB::table('audit_logs')->insert(['actor_id' => $f['admin']->id, 'actor_role' => 'admin', 'action' => 'test.safe', 'subject_type' => 'job', 'subject_id' => (string) $f['job']->id, 'metadata' => '{}', 'created_at' => $created]);
        DB::table('access_alerts')->insert(['actor_id' => $f['employer']->id, 'actor_role' => 'employer', 'company_id' => $f['job']->company_id, 'bucket' => 'file', 'limit' => 10, 'created_at' => $created]);
        DB::table('notifications')->insert(['id' => Str::uuid(), 'type' => 'test', 'notifiable_type' => User::class, 'notifiable_id' => $f['admin']->id,
            'data' => json_encode(['retention_group' => 'access_alert']), 'created_at' => $created, 'updated_at' => $created]);
    }
    DB::table('notifications')->insert(['id' => Str::uuid(), 'type' => 'test', 'notifiable_type' => User::class, 'notifiable_id' => $f['admin']->id,
        'data' => json_encode(['actions' => [['url' => 'https://previous-host.test/app/canh-bao-truy-cap']]]), 'created_at' => now()->subYears(2), 'updated_at' => now()]);
    DB::table('notifications')->insert(['id' => Str::uuid(), 'type' => 'test', 'notifiable_type' => User::class, 'notifiable_id' => $f['admin']->id,
        'data' => json_encode(['title' => 'UNRELATED_JOB_REVIEW']), 'created_at' => now()->subYears(2), 'updated_at' => now()]);
    $dry = app(PurgeExpiredLogs::class)->run(false, 50);
    expect($dry['audit_logs'])->toBe(1)->and($dry['notifications'])->toBe(2);
    expect(DB::table('audit_logs')->count())->toBe(2);
    app(PurgeExpiredLogs::class)->run(true, 50);
    expect(DB::table('audit_logs')->count())->toBe(1)->and(DB::table('access_alerts')->count())->toBe(1);
    expect(DB::table('notifications')->count())->toBe(2);
    expect(app(PurgeExpiredLogs::class)->run(true, 50)['audit_logs'])->toBe(0);
});

it('preserves active session and rate-limit windows including alert cooldown', function () {
    config(['session.lifetime' => 120, 'access-limits.window_seconds' => 60, 'access-limits.alert_cooldown_seconds' => 900]);
    foreach ([-1, 0, 1] as $offset) {
        $actor = jobManager(Role::Employer);
        DB::table('sessions')->insert(['id' => (string) Str::uuid(), 'payload' => '', 'last_activity' => now()->subMinutes(120)->addSeconds($offset)->timestamp]);
        DB::table('employer_sessions')->insert(['user_id' => $actor->id, 'credential_stamp' => str_repeat('a', 64), 'created_at' => now()->subDays(2), 'last_seen_at' => now()->subMinutes(120)->addSeconds($offset)]);
        DB::table('access_limit_states')->insert(['actor_id' => $actor->id, 'file_started_at' => now()->subMinute(), 'details_started_at' => now()->subMinute(), 'alerted_at' => now()->subSeconds(900)->addSeconds($offset)]);
    }
    expect(app(CleanExpiredSessions::class)->run(false, 50)['sessions'])->toBe(2);
    expect(DB::table('sessions')->count())->toBe(3);
    app(CleanExpiredSessions::class)->run(true, 50);
    foreach (['sessions', 'employer_sessions', 'access_limit_states'] as $table) {
        expect(DB::table($table)->count())->toBe(1);
    }
});

it('continues other tasks after a failure and records only safe task results', function () {
    $f = grantReminderFixture();
    DB::table('access_grants')->where('id', $f['grant']->id)->update(['ends_at' => now()]);
    $this->mock(ExpireJobs::class)->shouldReceive('run')->andThrow(new RuntimeException('PRIVATE_ERROR'));
    $result = app(NightlyMaintenance::class)->run(true, 50, 60);
    expect($result['expire_jobs']['status'])->toBe('error');
    expect($result['mark_grants']['result']['marked'])->toBe(1);
    expect($result['sessions']['status'])->toBe('ok');
    expect(DB::table('maintenance_runs')->count())->toBe(1);
    expect(DB::table('maintenance_runs')->value('results'))->not->toContain('PRIVATE', '0912345678', $f['applicationId']);
});

it('never writes during a default maintenance dry run', function () {
    grantReminderFixture();
    $this->artisan('maintenance:run')->assertSuccessful();
    expect(DB::table('grant_reminders')->count())->toBe(0);
    expect(DB::table('maintenance_runs')->count())->toBe(0);
    expect(DB::table('retention_deletions')->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('keeps production deletion gates off while running operational work', function () {
    $f = grantReminderFixture();
    DB::table('applications')->where('id', $f['applicationId'])->update(['submitted_at' => now()->subYear()]);
    config(['maintenance.retention_scheduled' => true, 'maintenance.audit_scheduled' => true]);
    $this->app->detectEnvironment(fn () => 'production');
    $result = app(NightlyMaintenance::class)->run(true, 50, 60);
    expect($result['application_retention']['result']['dry_run'])->toBeTrue();
    expect($result['log_retention']['result']['dry_run'])->toBeTrue();
    expect(DB::table('applications')->count())->toBe(1);
    expect(DB::table('grant_reminders')->count())->toBe(1);
});

it('prevents overlapping maintenance runs', function () {
    $lock = Cache::lock('nightly-maintenance', 7200);
    expect($lock->get())->toBeTrue();
    try {
        $this->artisan('maintenance:run')->assertFailed();
    } finally {
        $lock->release();
    }
});

it('schedules maintenance at 0200 Vietnam time with cross-worker locks', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'maintenance:run'));
    expect($event)->not->toBeNull();
    expect($event->expression)->toBe('0 2 * * *')->and($event->timezone)->toBe('Asia/Ho_Chi_Minh');
    expect($event->withoutOverlapping)->toBeTrue()->and($event->onOneServer)->toBeTrue();
});

it('does not starve later recipients behind already delivered reminders in a bounded batch', function () {
    $f = grantReminderFixture();
    $other = jobManager(Role::Employer);
    $f['job']->company->employers()->attach($other);
    app(GrantReminders::class)->run(true, 1);
    app(DeliverGrantReminder::class)->send(DB::table('grant_reminders')->value('id'));
    app(GrantReminders::class)->run(true, 1);
    $second = DB::table('grant_reminders')->where('email_status', 'pending')->sole();
    app(DeliverGrantReminder::class)->send($second->id);
    Mail::assertSent(GrantReminderMail::class, 2);
    expect(app(GrantReminders::class)->run(true, 1)['recipients'])->toBe(0);
});

it('round trips the new schema without losing existing data and refuses dropping maintenance history', function () {
    $f = grantReminderFixture();
    $legalSchema = require database_path('migrations/2026_12_02_000029_add_legal_deletion_requests.php');
    $legalSchema->down();
    $statisticsSchema = require database_path('migrations/2026_12_02_000028_add_admin_statistics.php');
    $statisticsSchema->down();
    $reportSchema = require database_path('migrations/2026_11_30_000027_add_job_reports_and_moderation.php');
    $reportSchema->down();
    $migration = require database_path('migrations/2026_11_30_000026_add_nightly_maintenance.php');
    $migration->down();
    $migration->up();
    $reportSchema->up();
    $statisticsSchema->up();
    $legalSchema->up();
    expect($f['grant']->fresh()->isEffective())->toBeTrue();
    expect(DB::table('applications')->where('id', $f['applicationId'])->exists())->toBeTrue();
    app(GrantReminders::class)->run(true, 50);
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
});

it('does not starve reminders behind deleted companies or jobs and counts pending delivery in dry runs', function (string $deleted) {
    $first = grantReminderFixture();
    $next = grantReminderFixture();
    if ($deleted === 'company') {
        $first['job']->company->delete();
    } else {
        $first['job']->delete();
    }
    app(GrantReminders::class)->run(true, 1);
    expect(DB::table('grant_reminders')->value('grant_id'))->toBe($next['grant']->id);
    expect(app(GrantReminders::class)->run(false, 1)['recipients'])->toBe(1);
})->with(['company', 'job']);

it('continues every task when the logging channel fails', function () {
    Log::shouldReceive('info')->andThrow(new RuntimeException('PRIVATE_LOG_ERROR'));
    $results = app(NightlyMaintenance::class)->run(false, 50, 60);
    expect($results)->toHaveCount(9);
    foreach ($results as $result) {
        expect($result['status'])->toBe('attention');
        expect($result['logging_error'])->toBe('log_failed');
    }
});

it('recovers pending T28 counters without letting delivered or deleted jobs block later work', function () {
    $sent = grantReminderFixture();
    $deleted = grantReminderFixture();
    $pending = grantReminderFixture();
    foreach ([$sent, $deleted, $pending] as $f) {
        DB::table('application_mail_totals')->insert(['job_id' => $f['job']->id, 'company_id' => $f['job']->company_id, 'total' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('application_mail_receipts')->insert(['job_id' => $sent['job']->id, 'user_id' => $sent['employer']->id, 'notified_total' => 1, 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()]);
    $deleted['job']->company->delete();
    $results = app(NightlyMaintenance::class)->run(true, 1, 60);
    expect($results['application_summaries']['result']['queued'])->toBe(1);
    Queue::assertPushed(QueueApplicationSummaries::class, fn ($job) => $job->jobId === $pending['job']->id);
    Queue::assertPushed(QueueApplicationSummaries::class, 1);
});

it('never reopens a completed or ambiguous reminder after a transient receipt read failure', function (string $status) {
    grantReminderFixture();
    app(GrantReminders::class)->run(true, 50);
    $id = DB::table('grant_reminders')->value('id');
    DB::table('grant_reminders')->where('id', $id)->update(['email_status' => $status, 'attempts' => 1]);
    $failedOnce = false;
    DB::listen(function ($event) use (&$failedOnce): void {
        if (! $failedOnce && str_contains($event->sql, 'from "grant_reminders"')) {
            $failedOnce = true;
            throw new RuntimeException('PRIVATE_TRANSIENT_DATABASE_ERROR');
        }
    });
    app(DeliverGrantReminder::class)->send($id);
    expect($failedOnce)->toBeTrue();
    expect(DB::table('grant_reminders')->value('email_status'))->toBe($status);
    expect(DB::table('grant_reminders')->value('attempts'))->toBe(1);
    Mail::assertNothingSent();
})->with(['sent', 'sending', 'uncertain', 'cancelled', 'failed']);

it('rejects a reminder whose stored grant does not belong to the stored company and job', function () {
    $f = grantReminderFixture();
    $foreign = grantReminderFixture();
    app(GrantReminders::class)->run(true, 50);
    $id = DB::table('grant_reminders')->where('user_id', $f['employer']->id)->value('id');
    DB::table('grant_reminders')->where('id', $id)->update(['grant_id' => $foreign['grant']->id]);
    app(DeliverGrantReminder::class)->send($id);
    Mail::assertNothingSent();
    expect(DB::table('notifications')->count())->toBe(0);
    expect(DB::table('grant_reminders')->where('id', $id)->value('email_status'))->toBe('cancelled');
});
