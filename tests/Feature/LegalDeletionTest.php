<?php

use App\Enums\Role;
use App\Policies\ApplicationPolicy;
use App\Services\AdminStatistics;
use App\Services\CandidateFileLease;
use App\Services\LegalDeletionWorker;
use App\Services\PurgeExpiredApplications;
use App\Services\RecordAudit;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;

require_once __DIR__.'/../Support/ApplicationPolicyFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.debug' => false]);
    Cache::flush();
    Storage::fake('candidate-files');
    CarbonImmutable::setTestNow('2026-12-03 05:00:00 UTC');
    $this->mock(TwoFactorAuthenticationProvider::class)->shouldReceive('verify')->andReturnUsing(fn ($secret, $code) => in_array($code, ['123456', '654321'], true));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function legalFixture(): array
{
    $f = applicationAccessFixture();
    $path = 'cv/'.$f['job']->company_id.'/'.$f['job']->id.'/'.$f['applicationId'].'/'.Str::uuid().'.pdf';
    Storage::disk('candidate-files')->put($path, 'PRIVATE_CV_BYTES');
    DB::table('files')->where('id', $f['fileId'])->update(['path' => $path, 'preview_path' => $path]);

    return $f + compact('path');
}

function legalInput(array $f, array $overrides = []): array
{
    return array_replace(['basis' => 'data_subject_request', 'external_ticket' => 'REQ-AB12',
        'confirm_ulid' => $f['applicationId'], 'identity_confirmed' => true, 'code' => '123456'], $overrides);
}

it('denies legal deletion pages and attempts to staff and employers and records the failed attempt', function (Role $role) {
    $f = applicationAccessFixture();
    $this->actingAs(jobManager($role))->get('/app/xoa-ho-so-phap-ly')->assertForbidden();
    $this->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertForbidden();
    expect(DB::table('audit_logs')->where('action', 'application.legal_deletion')->count())->toBe(1);
    expect(DB::table('applications')->where('id', $f['applicationId'])->value('retention_pending_at'))->toBeNull();
})->with([Role::Staff, Role::Employer]);

it('rejects missing or forged confirmation fields and audits every refusal without personal input', function (array $overrides) {
    $f = legalFixture();
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f, $overrides))->assertUnprocessable();
    expect(DB::table('legal_deletion_requests')->count())->toBe(0);
    expect(DB::table('applications')->where('id', $f['applicationId'])->value('retention_pending_at'))->toBeNull();
    $audit = DB::table('audit_logs')->where('action', 'application.legal_deletion')->sole();
    expect($audit->ip)->toBeNull()->and($audit->user_agent)->toBeNull()->and($audit->company_id)->toBeNull();
    expect($audit->metadata)->not->toContain('PRIVATE_', '0912345678', '@', 'Nguyen Van A');
    expect(array_keys(json_decode($audit->metadata, true)))->toEqualCanonicalizing(['basis', 'ticket', 'result']);
})->with([
    'missing basis' => [['basis' => null]], 'unknown basis' => [['basis' => 'PRIVATE_FREE_TEXT']],
    'missing ticket' => [['external_ticket' => null]], 'phone ticket' => [['external_ticket' => '0912345678']],
    'email ticket' => [['external_ticket' => 'PRIVATE_CONTACT@example.test']], 'name ticket' => [['external_ticket' => 'Nguyen Van A']],
    'array ticket' => [['external_ticket' => ['PRIVATE_CONTACT']]], 'identity unchecked' => [['identity_confirmed' => false]],
    'identity missing' => [['identity_confirmed' => null]], 'wrong ULID confirmation' => [['confirm_ulid' => 'WRONG']],
    'wrong MFA' => [['code' => '000000']], 'missing MFA' => [['code' => null]],
]);

it('refuses OTP replay and never uses a previous login challenge as deletion confirmation', function () {
    $f = legalFixture();
    $url = '/app/xoa-ho-so-phap-ly/'.$f['applicationId'];
    $this->actingAs($f['admin'])->postJson($url, legalInput($f))->assertAccepted();
    $this->postJson($url, legalInput($f))->assertUnprocessable();
    expect(DB::table('audit_logs')->where('action', 'application.legal_deletion')->count())->toBe(2);
    expect(DB::table('legal_deletion_limits')->value('accepted'))->toBe(1);
    expect(DB::table('legal_deletion_requests')->count())->toBe(1);
});

it('requires a new real Fortify OTP after one has been used for login', function () {
    app()->forgetInstance(TwoFactorAuthenticationProvider::class);
    $f = legalFixture();
    $secret = decrypt($f['admin']->two_factor_secret);
    $code = (new Google2FA)->getCurrentOtp($secret);
    expect(app(TwoFactorAuthenticationProvider::class)->verify($secret, $code))->toBeTrue();
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f, ['code' => $code]))->assertUnprocessable();
    expect(DB::table('legal_deletion_requests')->count())->toBe(0);
    expect(json_decode(DB::table('audit_logs')->where('action', 'application.legal_deletion')->sole()->metadata, true)['result'])->toBe('rejected_mfa');
});

it('locks detail file and summary access immediately for every role before the worker runs', function () {
    $f = legalFixture();
    applicationAccessGrant($f);
    $staff = jobManager(Role::Staff);
    $f['job']->company->staff()->attach($staff);
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    foreach ([$f['admin'], $staff, $f['employer']] as $actor) {
        $policy = app(ApplicationPolicy::class);
        expect($policy->viewDetails($actor, $f['applicationId']))->toBeFalse()->and($policy->viewSummary($actor, $f['applicationId']))->toBeFalse();
        $this->actingAs($actor)->get('/app/ho-so/'.$f['applicationId'])->assertForbidden();
        foreach (['inline', 'download'] as $mode) {
            $url = URL::temporarySignedRoute('applications.file', now()->addMinutes(5), ['id' => $f['applicationId'], 'file' => $f['fileId'], 'mode' => $mode, 'actor' => $actor->id]);
            $this->get($url)->assertForbidden()->assertDontSee('PRIVATE_CV_BYTES');
        }
    }
    expect(app(ApplicationPolicy::class)->employerSummaryQuery($f['employer'])->count())->toBe(0);
    expect(app(ApplicationPolicy::class)->fileInRetention($f['fileId']))->toBeTrue();
    Storage::disk('candidate-files')->assertExists($f['path']);
});

it('uses the same T42 eraser to remove rows all attachments and metadata exactly once while preserving statistics and paid rights', function () {
    $f = legalFixture();
    $grant = applicationAccessGrant($f);
    $orderBefore = (array) DB::table('orders')->where('id', $grant->order_id)->first();
    $grantBefore = (array) DB::table('access_grants')->where('id', $grant->id)->first();
    $before = app(AdminStatistics::class)->report($f['admin'], '2026-11', '2026-12');
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    $id = DB::table('legal_deletion_requests')->sole()->id;
    app(LegalDeletionWorker::class)->process($id);
    app(LegalDeletionWorker::class)->process($id);
    expect(DB::table('applications')->count())->toBe(0)->and(DB::table('files')->count())->toBe(0)->and(DB::table('legal_deletion_requests')->count())->toBe(0);
    Storage::disk('candidate-files')->assertMissing($f['path']);
    expect(app(AdminStatistics::class)->report($f['admin'], '2026-11', '2026-12'))->toBe($before);
    expect((int) DB::table('application_statistics')->sum('total'))->toBe(1);
    expect((array) DB::table('orders')->where('id', $grant->order_id)->first())->toBe($orderBefore);
    expect((array) DB::table('access_grants')->where('id', $grant->id)->first())->toBe($grantBefore);
    $audits = DB::table('audit_logs')->where('action', 'application.legal_deletion')->get();
    expect($audits)->toHaveCount(2);
    expect(json_encode($audits))->not->toContain('PRIVATE_', '0912345678', 'portfolio', 'full_name');
    expect(DB::table('application_statistics')->first())->not->toHaveProperty('application_id');
    $this->get('/app/xoa-ho-so-phap-ly?ulid='.$f['applicationId'])->assertOk()->assertSee(__('legal.states.completed'));
});

it('supports soft deleted scopes without opening identity data on the confirmation page', function () {
    $f = legalFixture();
    DB::table('applications')->where('id', $f['applicationId'])->update(['deleted_at' => now()]);
    DB::table('companies')->where('id', $f['job']->company_id)->update(['deleted_at' => now(), 'violation_locked_at' => now()]);
    $this->actingAs($f['admin'])->get('/app/xoa-ho-so-phap-ly?ulid='.$f['applicationId'])->assertOk()->assertSee($f['job']->title)
        ->assertDontSee('PRIVATE_CONTACT')->assertDontSee('CANDIDATE_VISIBLE_NAME')->assertDontSee('0912345678')->assertDontSee('PRIVATE_CV');
    $this->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    app(LegalDeletionWorker::class)->process(DB::table('legal_deletion_requests')->sole()->id);
    expect(DB::table('applications')->count())->toBe(0);
});

it('keeps a failing worker locked with bounded retries and allows only freshly confirmed retry', function () {
    $f = legalFixture();
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    $id = DB::table('legal_deletion_requests')->sole()->id;
    $lease = CandidateFileLease::acquire('candidate:'.$f['path']);
    try {
        foreach ([0, 60, 300] as $index => $wait) {
            CarbonImmutable::setTestNow(now()->addSeconds($wait));
            app(LegalDeletionWorker::class)->process($id);
            $row = DB::table('legal_deletion_requests')->sole();
            expect($row->attempts)->toBe($index + 1)->and($row->status)->toBe($index === 2 ? 'failed' : 'pending');
            app(LegalDeletionWorker::class)->process($id);
            expect(DB::table('legal_deletion_requests')->value('attempts'))->toBe($index + 1);
        }
    } finally {
        $lease->release();
    }
    expect(app(ApplicationPolicy::class)->viewDetails($f['admin'], $f['applicationId']))->toBeFalse();
    Storage::disk('candidate-files')->assertExists($f['path']);
    $this->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'].'/thu-lai', legalInput($f, ['code' => '000000']))->assertUnprocessable();
    $this->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'].'/thu-lai', legalInput($f, ['code' => '654321']))->assertAccepted();
    app(LegalDeletionWorker::class)->process($id);
    expect(DB::table('applications')->count())->toBe(0);
});

it('blocks the daily request limit and alerts other active admins once without applicant data', function () {
    config(['legal-deletion.daily_limit' => 1]);
    $f = legalFixture();
    $other = jobManager(Role::Admin);
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    $this->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f, ['code' => '654321']))->assertStatus(429)->assertHeader('Retry-After');
    expect(DB::table('notifications')->where('notifiable_id', $other->id)->count())->toBe(1);
    expect(DB::table('notifications')->where('notifiable_id', $f['admin']->id)->count())->toBe(0);
    expect(DB::table('notifications')->sole()->data)->not->toContain('PRIVATE_', $f['applicationId'], '0912345678');
    expect(DB::table('legal_deletion_limits')->value('accepted'))->toBe(1);
});

it('requires the worker actor to remain active and permits a new admin to confirm again', function () {
    $f = legalFixture();
    $other = jobManager(Role::Admin);
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    $id = DB::table('legal_deletion_requests')->sole()->id;
    DB::table('users')->where('id', $f['admin']->id)->update(['role' => 'staff']);
    app(LegalDeletionWorker::class)->process($id);
    expect(DB::table('legal_deletion_requests')->value('status'))->toBe('awaiting_admin');
    Storage::disk('candidate-files')->assertExists($f['path']);
    $this->actingAs($other)->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'].'/thu-lai', legalInput($f))->assertAccepted();
    app(LegalDeletionWorker::class)->process($id);
    expect(DB::table('applications')->count())->toBe(0);
});

it('fails closed on request audit failure without unlocking or creating a queued request', function () {
    $f = legalFixture();
    $this->mock(RecordAudit::class)->shouldReceive('legalDeletion')->andThrow(new RuntimeException('PRIVATE_ERROR'));
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertStatus(503)->assertDontSee('PRIVATE_ERROR');
    expect(DB::table('legal_deletion_requests')->count())->toBe(0);
    expect(DB::table('applications')->where('id', $f['applicationId'])->value('retention_pending_at'))->toBeNull();
    Storage::disk('candidate-files')->assertExists($f['path']);
    app()->forgetInstance(RecordAudit::class);
    $this->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertUnprocessable();
});

it('keeps production deletion disabled independently of the T42 production gate', function () {
    $f = legalFixture();
    app()->detectEnvironment(fn () => 'production');
    $this->withoutMiddleware(PreventRequestForgery::class);
    config(['maintenance.production_delete_enabled' => true, 'legal-deletion.production_enabled' => false]);
    $this->actingAs($f['admin'])->postJson('https://localhost/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertStatus(503);
    expect(DB::table('legal_deletion_requests')->count())->toBe(0);
    expect(DB::table('audit_logs')->where('action', 'application.legal_deletion')->count())->toBe(1);
});

it('removes scoped orphan uploads unattached metadata and old previews but preserves other scopes', function () {
    $f = legalFixture();
    $disk = Storage::disk('candidate-files');
    $orphan = dirname($f['path']).'/'.Str::uuid().'.pdf';
    $unattached = dirname($f['path']).'/'.Str::uuid().'.docx';
    $foreign = 'cv/foreign/'.Str::uuid().'.pdf';
    foreach ([$orphan, $unattached, $foreign] as $path) {
        $disk->put($path, 'PRIVATE_BYTES');
    }
    $values = (array) DB::table('files')->where('id', $f['fileId'])->first();
    unset($values['id']);
    $extraId = DB::table('files')->insertGetId(array_replace($values, ['path' => $unattached, 'preview_path' => null]));
    $oldPreview = 'previews/'.$extraId.'/'.str_repeat('a', 64).'.pdf';
    $disk->put($oldPreview, 'PRIVATE_PREVIEW');
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    app(LegalDeletionWorker::class)->process(DB::table('legal_deletion_requests')->sole()->id);
    foreach ([$f['path'], $orphan, $unattached, $oldPreview] as $path) {
        $disk->assertMissing($path);
    }
    $disk->assertExists($foreign);
    expect(DB::table('files')->count())->toBe(0)->and(DB::table('applications')->count())->toBe(0);
});

it('keeps identity locked after completion audit rollback and resumes missing files exactly once', function () {
    $f = legalFixture();
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    $id = DB::table('legal_deletion_requests')->sole()->id;
    $this->partialMock(RecordAudit::class)->shouldReceive('legalDeletion')->withArgs(fn ($actor, $app, $basis, $ticket, $result) => $result === 'completed')->once()->andThrow(new RuntimeException('PRIVATE_ERROR'));
    app(LegalDeletionWorker::class)->process($id);
    Storage::disk('candidate-files')->assertMissing($f['path']);
    expect(DB::table('applications')->count())->toBe(1)->and(DB::table('application_statistics')->count())->toBe(0);
    expect(app(ApplicationPolicy::class)->viewDetails($f['admin'], $f['applicationId']))->toBeFalse();
    expect(DB::table('legal_deletion_requests')->value('status'))->toBe('pending');
    app()->forgetInstance(RecordAudit::class);
    CarbonImmutable::setTestNow(now()->addMinute());
    app(LegalDeletionWorker::class)->process($id);
    app(LegalDeletionWorker::class)->process($id);
    expect(DB::table('applications')->count())->toBe(0)->and((int) DB::table('application_statistics')->sum('total'))->toBe(1);
    expect(DB::table('audit_logs')->where('metadata->result', 'completed')->count())->toBe(1);
});

it('enforces the execution budget for yesterday backlog until the next Vietnam day', function () {
    $f = legalFixture();
    $other = jobManager(Role::Admin);
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    $id = DB::table('legal_deletion_requests')->sole()->id;
    CarbonImmutable::setTestNow('2026-12-04 16:59:59 UTC');
    config(['legal-deletion.daily_limit' => 1]);
    DB::table('legal_deletion_limits')->insert(['actor_id' => $f['admin']->id, 'day' => '2026-12-04', 'executed' => 1]);
    app(LegalDeletionWorker::class)->process($id);
    $row = DB::table('legal_deletion_requests')->sole();
    expect($row->status)->toBe('pending')->and($row->attempts)->toBe(0)->and($row->error_code)->toBe('daily_limit');
    expect(CarbonImmutable::parse($row->next_attempt_at)->utc()->format('Y-m-d H:i:s'))->toBe('2026-12-04 17:00:00');
    Storage::disk('candidate-files')->assertExists($f['path']);
    expect(DB::table('notifications')->where('notifiable_id', $other->id)->count())->toBe(1);
    CarbonImmutable::setTestNow('2026-12-04 17:00:00 UTC');
    app(LegalDeletionWorker::class)->process($id);
    expect(DB::table('applications')->count())->toBe(0);
    expect(DB::table('legal_deletion_limits')->where('day', '2026-12-05')->value('executed'))->toBe(1);
});

it('recovers only stale accepted jobs with dry run and bounds interrupted attempts', function () {
    $f = legalFixture();
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    $id = DB::table('legal_deletion_requests')->sole()->id;
    $payload = DB::table('queue_jobs')->where('queue', 'legal-deletions')->sole()->payload;
    expect($payload)->not->toContain('PRIVATE_', '0912345678', $f['applicationId']);
    $initial = DB::table('queue_jobs')->count();
    CarbonImmutable::setTestNow(now()->addMinutes(10));
    expect(app(LegalDeletionWorker::class)->recover()['request_ids'])->toBe([$id]);
    expect(DB::table('queue_jobs')->count())->toBe($initial);
    app(LegalDeletionWorker::class)->recover(true);
    expect(DB::table('queue_jobs')->count())->toBe($initial + 1);
    app(LegalDeletionWorker::class)->recover(true);
    expect(DB::table('queue_jobs')->count())->toBe($initial + 1);
    DB::table('legal_deletion_requests')->where('id', $id)->update(['status' => 'processing', 'attempts' => 3, 'next_attempt_at' => now()]);
    app(LegalDeletionWorker::class)->process($id);
    expect(DB::table('legal_deletion_requests')->value('status'))->toBe('failed');
    Storage::disk('candidate-files')->assertExists($f['path']);
});

it('never extends six month retention while a legal request awaits a different admin', function () {
    $f = legalFixture();
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    expect(app(PurgeExpiredApplications::class)->run()['selected'])->toBe(0);
    DB::table('applications')->where('id', $f['applicationId'])->update(['submitted_at' => now()->subMonthsNoOverflow(6)]);
    DB::table('users')->where('id', $f['admin']->id)->update(['role' => 'staff']);
    app(LegalDeletionWorker::class)->process(DB::table('legal_deletion_requests')->sole()->id);
    expect(DB::table('legal_deletion_requests')->value('status'))->toBe('awaiting_admin');
    expect(app(PurgeExpiredApplications::class)->run(true)['deleted'])->toBe(1);
    expect(DB::table('legal_deletion_requests')->count())->toBe(0);
    Storage::disk('candidate-files')->assertMissing($f['path']);
});

it('audits guest inactive and invalid bulk transport attempts without adding a deletion route', function () {
    $f = legalFixture();
    $this->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertUnauthorized();
    $this->actingAs($f['admin']);
    DB::table('users')->where('id', $f['admin']->id)->update(['status' => 'locked']);
    $this->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertRedirect('/app/login');
    $this->postJson('/app/xoa-ho-so-phap-ly/bulk', ['ids' => [$f['applicationId']], 'external_ticket' => 'PRIVATE_EMAIL@example.test'])->assertNotFound();
    $this->postJson('/app/xoa-ho-so-phap-ly', ['ids' => [$f['applicationId']]])->assertStatus(405);
    expect(DB::table('audit_logs')->where('action', 'application.legal_deletion')->count())->toBe(4);
    expect(DB::table('audit_logs')->where('actor_id', $f['admin']->id)->count())->toBe(1);
    expect(DB::table('legal_deletion_requests')->count())->toBe(0);
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'xoa-ho-so-phap-ly'));
    expect($routes)->toHaveCount(3);
    expect($routes->every(fn ($route) => in_array('auth', $route->middleware(), true)))->toBeTrue();
});

it('audits CSRF rejection without accepting or locking the application', function () {
    $f = legalFixture();
    app()->detectEnvironment(fn () => 'local');
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertStatus(419);
    expect(DB::table('audit_logs')->where('action', 'application.legal_deletion')->count())->toBe(1);
    expect(DB::table('legal_deletion_requests')->count())->toBe(0);
});

it('fails closed before deleting any bytes when the owned folder contains an unsafe entry', function () {
    $f = legalFixture();
    $unsafe = dirname($f['path']).'/unexpected-subfolder/private.pdf';
    Storage::disk('candidate-files')->put($unsafe, 'PRIVATE_OTHER');
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    app(LegalDeletionWorker::class)->process(DB::table('legal_deletion_requests')->sole()->id);
    expect(DB::table('legal_deletion_requests')->value('status'))->toBe('failed');
    expect(DB::table('legal_deletion_requests')->value('error_code'))->toBe('unsafe_path');
    Storage::disk('candidate-files')->assertExists($f['path']);
    Storage::disk('candidate-files')->assertExists($unsafe);
    expect(DB::table('application_statistics')->count())->toBe(0);
});

it('rolls back the request and lock when the database queue cannot be inserted', function () {
    $f = legalFixture();
    config(['queue.connections.database.table' => 'missing_legal_test_queue']);
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertStatus(503);
    expect(DB::table('applications')->where('id', $f['applicationId'])->value('retention_pending_at'))->toBeNull();
    expect(DB::table('legal_deletion_requests')->count())->toBe(0)->and(DB::table('legal_deletion_limits')->count())->toBe(0);
    expect(DB::table('audit_logs')->where('action', 'application.legal_deletion')->count())->toBe(1);
    Storage::disk('candidate-files')->assertExists($f['path']);
});

it('holds a previously accepted request if production deletion is disabled before worker execution', function () {
    $f = legalFixture();
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertAccepted();
    app()->detectEnvironment(fn () => 'production');
    config(['legal-deletion.production_enabled' => false]);
    app(LegalDeletionWorker::class)->process(DB::table('legal_deletion_requests')->sole()->id);
    expect(DB::table('legal_deletion_requests')->value('status'))->toBe('awaiting_admin');
    expect(DB::table('applications')->count())->toBe(1);
    Storage::disk('candidate-files')->assertExists($f['path']);
    expect(app(LegalDeletionWorker::class)->recover(true)['enabled'])->toBeFalse();
});

it('refuses a confirmation if the Authenticator secret changes between verification and the row lock', function () {
    $f = legalFixture();
    $this->mock(TwoFactorAuthenticationProvider::class)->shouldReceive('verify')->once()->andReturnUsing(function () use ($f): bool {
        DB::table('users')->where('id', $f['admin']->id)->update(['two_factor_secret' => encrypt('NEW_SECRET')]);

        return true;
    });
    $this->actingAs($f['admin'])->postJson('/app/xoa-ho-so-phap-ly/'.$f['applicationId'], legalInput($f))->assertUnprocessable();
    expect(DB::table('legal_deletion_requests')->count())->toBe(0);
    expect(DB::table('applications')->where('id', $f['applicationId'])->value('retention_pending_at'))->toBeNull();
    expect(json_decode(DB::table('audit_logs')->where('action', 'application.legal_deletion')->sole()->metadata, true)['result'])->toBe('rejected_mfa');
});
