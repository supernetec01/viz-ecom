<?php

use App\Contracts\VirusScanner;
use App\Enums\Role;
use App\Policies\ApplicationPolicy;
use App\Services\CandidateFileLease;
use App\Services\ProcessStoredFile;
use App\Services\PurgeExpiredApplications;
use App\Services\RecordAudit;
use App\Services\RetentionFiles;
use App\Support\ApplicationRetention;
use App\Support\MaintenanceDeletion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ApplicationPolicyFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.debug' => false]);
    Storage::fake('candidate-files');
    CarbonImmutable::setTestNow('2026-11-30 05:00:00 UTC');
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    Livewire::flushState();
});

function retentionFixture(string $submitted = '2026-05-30 05:00:00 UTC'): array
{
    $f = applicationAccessFixture();
    $path = 'cv/'.$f['job']->company_id.'/'.$f['job']->id.'/'.$f['applicationId'].'/'.Str::uuid().'.pdf';
    Storage::disk('candidate-files')->put($path, 'PRIVATE_BYTES');
    DB::table('files')->where('id', $f['fileId'])->update(['path' => $path, 'preview_path' => $path]);
    DB::table('applications')->where('id', $f['applicationId'])->update(['submitted_at' => CarbonImmutable::parse($submitted)]);

    return $f + compact('path');
}

it('denies expired retention detail edits and signed downloads to every role despite a paid grant', function (Role $role) {
    $f = retentionFixture();
    applicationAccessGrant($f);
    $actor = match ($role) {
        Role::Admin => $f['admin'], Role::Employer => $f['employer'], default => jobManager(Role::Staff)
    };
    if ($role === Role::Staff) {
        $f['job']->company->staff()->attach($actor);
    }
    $this->actingAs($actor)->get('/app/ho-so/'.$f['applicationId'])->assertForbidden()->assertDontSee('PRIVATE_CONTACT');
    $this->postJson('/app/ho-so/'.$f['applicationId'], ['status' => 'hired', 'edit_version' => 0])->assertForbidden();
    foreach (['download', 'inline'] as $mode) {
        $url = URL::temporarySignedRoute('applications.file', now()->addMinutes(5), ['id' => $f['applicationId'], 'file' => $f['fileId'], 'mode' => $mode, 'actor' => $actor->id]);
        $this->get($url)->assertForbidden()->assertDontSee('PRIVATE_BYTES');
    }
    expect(DB::table('audit_logs')->count())->toBe(0);
    expect(app(ApplicationPolicy::class)->fileInRetention($f['fileId']))->toBeTrue();
})->with([Role::Admin, Role::Staff, Role::Employer]);

it('denies nonadmins the deletion journal page', function (Role $role) {
    $this->actingAs(jobManager($role))->get('/app/xoa-ho-so-can-xu-ly')->assertForbidden();
})->with([Role::Employer, Role::Staff]);

it('uses the same clamped Vietnam calendar deadline in PHP and PostgreSQL', function (string $submitted, string $expected) {
    $f = retentionFixture($submitted);
    $deadline = CarbonImmutable::parse($expected, 'Asia/Ho_Chi_Minh')->utc();
    expect(app(ApplicationRetention::class)->deadline(CarbonImmutable::parse($submitted))->equalTo($deadline))->toBeTrue();
    foreach ([-1, 0, 1] as $offset) {
        CarbonImmutable::setTestNow($deadline->addSeconds($offset));
        expect(app(ApplicationPolicy::class)->retentionDue()->whereKey($f['applicationId'])->exists())->toBe($offset >= 0);
        expect(app(ApplicationPolicy::class)->viewSummary($f['employer'], $f['applicationId']))->toBe($offset < 0);
    }
})->with([
    ['2026-05-31 16:30:00 UTC', '2026-11-30 23:30:00'],
    ['2026-08-31 01:02:03 UTC', '2027-02-28 08:02:03'],
    ['2027-08-31 01:02:03 UTC', '2028-02-29 08:02:03'],
    ['2026-12-31 17:00:00 UTC', '2027-07-01 00:00:00'],
]);

it('hides expired summaries and pending deletion records before physical deletion', function () {
    $old = retentionFixture();
    $fresh = retentionFixture('2026-06-01 05:00:00 UTC');
    DB::table('applications')->where('id', $fresh['applicationId'])->update(['retention_pending_at' => now()]);
    expect(app(ApplicationPolicy::class)->employerSummaryQuery($old['employer'])->count())->toBe(0);
    expect(app(ApplicationPolicy::class)->viewDetails($fresh['admin'], $fresh['applicationId']))->toBeFalse();
});

it('dry runs without changing records files journal or statistics', function () {
    $f = retentionFixture();
    $report = app(PurgeExpiredApplications::class)->run();
    expect($report['ids'])->toBe([$f['applicationId']]);
    expect(DB::table('applications')->where('id', $f['applicationId'])->value('retention_pending_at'))->toBeNull();
    expect(DB::table('retention_deletions')->count())->toBe(0);
    expect(DB::table('application_statistics')->count())->toBe(0);
    Storage::disk('candidate-files')->assertExists($f['path']);
});

it('purges soft deleted applications and all file variants once while preserving paid history', function () {
    $f = retentionFixture();
    $grant = applicationAccessGrant($f);
    DB::table('applications')->where('id', $f['applicationId'])->update(['deleted_at' => now(), 'source' => 'private_source']);
    $preview = 'previews/'.$f['fileId'].'/'.str_repeat('a', 64).'.pdf';
    $older = 'previews/'.$f['fileId'].'/'.str_repeat('b', 64).'.pdf';
    Storage::disk('candidate-files')->put($preview, 'PRIVATE_PREVIEW');
    Storage::disk('candidate-files')->put($older, 'PRIVATE_OLD_PREVIEW');
    DB::table('files')->where('id', $f['fileId'])->update(['preview_path' => $preview]);
    $first = app(PurgeExpiredApplications::class)->run(true);
    $second = app(PurgeExpiredApplications::class)->run(true);
    expect($first['deleted'])->toBe(1)->and($second['deleted'])->toBe(0);
    expect(DB::table('applications')->count())->toBe(0);
    expect(DB::table('files')->count())->toBe(0);
    expect(DB::table('retention_deletions')->count())->toBe(0);
    foreach ([$f['path'], $preview, $older] as $path) {
        Storage::disk('candidate-files')->assertMissing($path);
    }
    $stat = DB::table('application_statistics')->first();
    expect($stat->total)->toBe(1)->and($stat->source_group)->toBe('other');
    expect(json_encode($stat))->not->toContain($f['applicationId'], 'PRIVATE', '0912345678');
    $audit = DB::table('audit_logs')->sole();
    expect($audit->action)->toBe('application.retention_deleted')->and($audit->actor_role)->toBe('system')->and($audit->actor_id)->toBeNull();
    expect($audit->metadata)->not->toContain('PRIVATE', '0912345678');
    expect($grant->fresh()->status)->toBe('active')->and($grant->order->fresh()->status)->toBe('paid');
});

it('rolls back statistics and identity deletion when audit fails and safely resumes after unlink', function () {
    $f = retentionFixture();
    $this->mock(RecordAudit::class)->shouldReceive('retentionDeleted')->once()->andThrow(new RuntimeException('PRIVATE_FAILURE'));
    expect(app(PurgeExpiredApplications::class)->run(true)['failed'])->toBe(1);
    Storage::disk('candidate-files')->assertMissing($f['path']);
    expect(DB::table('applications')->where('id', $f['applicationId'])->exists())->toBeTrue();
    expect(DB::table('application_statistics')->count())->toBe(0);
    expect(app(ApplicationPolicy::class)->viewDetails($f['admin'], $f['applicationId']))->toBeFalse();
    $this->app->forgetInstance(RecordAudit::class);
    CarbonImmutable::setTestNow(now()->addMinute());
    expect(app(PurgeExpiredApplications::class)->run(true)['deleted'])->toBe(1);
    expect((int) DB::table('application_statistics')->sum('total'))->toBe(1);
});

it('keeps busy files locked for bounded delayed retries and raises one admin alert', function () {
    $f = retentionFixture();
    $lease = CandidateFileLease::acquire('candidate:'.$f['path'], false);
    try {
        foreach ([0, 60, 300] as $delay) {
            CarbonImmutable::setTestNow(now()->addSeconds($delay));
            expect(app(PurgeExpiredApplications::class)->run(true)['failed'])->toBe(1);
            Storage::disk('candidate-files')->assertExists($f['path']);
        }
        expect(DB::table('retention_deletions')->value('attempts'))->toBe(3);
        expect(DB::table('retention_deletions')->value('manual_review'))->toBeTrue();
        expect(DB::table('notifications')->count())->toBe(1);
        expect(app(PurgeExpiredApplications::class)->run(true)['selected'])->toBe(0);
    } finally {
        $lease->release();
    }
});

it('refuses paths outside the applicant scope without deleting either record or file', function (string $path) {
    $f = retentionFixture();
    DB::table('files')->where('id', $f['fileId'])->update(['path' => $path]);
    expect(app(PurgeExpiredApplications::class)->run(true)['failed'])->toBe(1);
    expect(DB::table('retention_deletions')->value('error_code'))->toBe('unsafe_path');
    Storage::disk('candidate-files')->assertExists($f['path']);
    expect(DB::table('applications')->count())->toBe(1);
})->with(['../outside.pdf', 'cv/1/1/wrong/00000000-0000-0000-0000-000000000000.pdf']);

it('caps a force batch and keeps younger applications', function () {
    retentionFixture();
    retentionFixture();
    retentionFixture('2026-06-01 05:00:00 UTC');
    expect(app(PurgeExpiredApplications::class)->run(true, 1)['deleted'])->toBe(1);
    expect(DB::table('applications')->count())->toBe(2);
});

it('does not allow production deletion without the explicit production gate', function () {
    retentionFixture();
    $this->app->detectEnvironment(fn () => 'production');
    $this->artisan('applications:purge-expired --force')->assertFailed();
    expect(DB::table('applications')->count())->toBe(1);
    expect(DB::table('retention_deletions')->count())->toBe(0);
});

it('uses only closed source groups', function (?string $source, string $group) {
    expect(app(ApplicationRetention::class)->source($source))->toBe($group);
})->with([[null, 'other'], ['', 'other'], ['direct', 'direct'], ['zalo', 'zalo'], ['facebook', 'facebook'], ['https://private.test', 'other']]);

it('deletes both CV and portfolio and treats already missing files as successfully removed', function () {
    $f = retentionFixture();
    $row = (array) DB::table('files')->where('id', $f['fileId'])->first();
    unset($row['id']);
    $path = str_replace('cv/', 'portfolio/', $f['path']);
    $row['path'] = $row['preview_path'] = $path;
    $portfolioId = DB::table('files')->insertGetId($row);
    DB::table('applications')->where('id', $f['applicationId'])->update(['portfolio_file_id' => $portfolioId, 'portfolio_url' => null]);
    Storage::disk('candidate-files')->delete($f['path']);
    expect(app(PurgeExpiredApplications::class)->run(true)['deleted'])->toBe(1);
    expect(DB::table('files')->count())->toBe(0);
});

it('preserves a file referenced by another application and requests manual handling', function () {
    $f = retentionFixture();
    $other = retentionFixture('2026-06-01 05:00:00 UTC');
    DB::table('applications')->where('id', $other['applicationId'])->update(['cv_file_id' => $f['fileId']]);
    expect(app(PurgeExpiredApplications::class)->run(true)['failed'])->toBe(1);
    expect(DB::table('retention_deletions')->value('error_code'))->toBe('file_shared');
    Storage::disk('candidate-files')->assertExists($f['path']);
});

it('bounds retries when a purging process repeatedly dies without reporting its failure', function () {
    $f = retentionFixture();
    DB::table('retention_deletions')->insert(['application_id' => $f['applicationId'], 'attempts' => 3, 'next_attempt_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);
    expect(app(PurgeExpiredApplications::class)->run(true)['manual_review'])->toBe(1);
    expect(DB::table('retention_deletions')->value('attempts'))->toBe(3);
    expect(DB::table('notifications')->count())->toBe(1);
    Storage::disk('candidate-files')->assertExists($f['path']);
});

it('does not recreate files through a queued processing job after retention starts', function () {
    $f = retentionFixture();
    DB::table('files')->where('id', $f['fileId'])->update(['scan_status' => 'pending', 'preview_status' => 'pending']);
    $this->mock(VirusScanner::class)->shouldNotReceive('scan');
    expect(app(ProcessStoredFile::class)->process($f['fileId'], 0))->toBeNull();
    expect(DB::table('files')->value('processing_attempts'))->toBe(0);
    expect(app(PurgeExpiredApplications::class)->run(true)['deleted'])->toBe(1);
    expect(app(ProcessStoredFile::class)->process($f['fileId'], 0))->toBeNull();
    Storage::disk('candidate-files')->assertMissing($f['path']);
});

it('shows only safe deletion state to administrators', function () {
    $f = retentionFixture();
    DB::table('retention_deletions')->insert(['application_id' => $f['applicationId'], 'attempts' => 1, 'error_code' => 'file_busy', 'next_attempt_at' => now()->addMinute(), 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($f['admin'])->get('/app/xoa-ho-so-can-xu-ly')->assertOk()->assertSee($f['applicationId'])->assertSee('file_busy')->assertSee('30/11/2026 12:01')
        ->assertDontSee('PRIVATE_CONTACT')->assertDontSee('0912345678')->assertDontSee('CANDIDATE_VISIBLE_NAME')->assertDontSee('PRIVATE_CV_NAME');
});

it('does not follow symlinks to outside files', function () {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('Symlink creation requires Windows privileges; exercised by Ubuntu CI.');
    }
    $f = retentionFixture();
    Storage::fake('retention-outside');
    Storage::disk('retention-outside')->put('keep.pdf', 'OUTSIDE_PRIVATE');
    Storage::disk('candidate-files')->delete($f['path']);
    $link = Storage::disk('candidate-files')->path($f['path']);
    symlink(Storage::disk('retention-outside')->path('keep.pdf'), $link);
    try {
        expect(app(PurgeExpiredApplications::class)->run(true)['failed'])->toBe(1);
        expect(DB::table('retention_deletions')->value('error_code'))->toBe('unsafe_path');
        Storage::disk('retention-outside')->assertExists('keep.pdf');
        expect(is_link($link))->toBeTrue();
    } finally {
        unlink($link);
    }
});

it('stops on the time budget without counting a partly completed deletion', function () {
    $f = retentionFixture();
    $files = new RetentionFiles;
    $this->partialMock(RetentionFiles::class)->shouldReceive('delete')->once()->andReturnUsing(function ($path) use ($files) {
        $files->delete($path);
        usleep(1100000);
    });
    expect(app(PurgeExpiredApplications::class)->run(true, 50, 1)['deleted'])->toBe(0);
    expect(DB::table('retention_deletions')->value('error_code'))->toBe('time_budget');
    expect(DB::table('applications')->count())->toBe(1);
    expect(DB::table('application_statistics')->count())->toBe(0);
});

it('caps production deletion at fifty even if a larger batch is requested', function () {
    config(['maintenance.production_delete_enabled' => true]);
    $this->app->detectEnvironment(fn () => 'production');
    expect(app(MaintenanceDeletion::class)->limit(200, true))->toBe(50);
});
