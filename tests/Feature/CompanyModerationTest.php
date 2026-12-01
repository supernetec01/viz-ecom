<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Policies\ApplicationPolicy;
use App\Services\AccessGrantLifecycle;
use App\Services\ConfirmModerationMfa;
use App\Services\EmployerAccounts;
use App\Services\RecordAudit;
use App\Support\ApplicationRestriction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Support/ApplicationPolicyFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.debug' => false]);
    Cache::flush();
    $this->mock(TwoFactorAuthenticationProvider::class)->shouldReceive('verify')->andReturnUsing(fn ($secret, $code) => in_array($code, ['123456', '654321'], true));
});

it('locks company accounts sessions and remember cookies immediately without revoking rights', function () {
    $f = applicationAccessFixture();
    $grant = applicationAccessGrant($f);
    $f['employer']->forceFill(['remember_token' => 'old-token'])->saveQuietly();
    $this->actingAs($f['employer']);
    DB::table('sessions')->insert(['id' => 'old-browser', 'user_id' => $f['employer']->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $this->actingAs($f['admin'])->postJson('/app/kiem-duyet-cong-ty/'.$f['job']->company_id.'/lock', ['reason' => 'security'])->assertOk();
    expect($f['employer']->fresh()->status)->toBe(UserStatus::Locked);
    expect($f['employer']->fresh()->remember_token)->not->toBe('old-token');
    expect(DB::table('sessions')->where('user_id', $f['employer']->id)->count())->toBe(0);
    expect(DB::table('employer_sessions')->where('user_id', $f['employer']->id)->whereNull('revoked_at')->count())->toBe(0);
    expect(app(ApplicationPolicy::class)->viewDetails($f['employer'], $f['applicationId']))->toBeFalse();
    expect(app(ApplicationPolicy::class)->viewDetails($f['admin'], $f['applicationId']))->toBeTrue();
    $this->get('/cong-ty/'.$f['job']->company_id)->assertNotFound();
    $this->get(route('jobs.show', ['slug' => $f['job']->slug, 'id' => $f['job']->id]))->assertNotFound();
    expect($grant->fresh()->status)->toBe('active')->and($grant->order->fresh()->status)->toBe('paid');
    expect(DB::table('audit_logs')->where('action', 'company.locked')->count())->toBe(1);
});

it('requires a reason and fresh valid MFA to unlock and does not reactivate old sessions', function (mixed $code) {
    $f = applicationAccessFixture();
    $base = '/app/kiem-duyet-cong-ty/'.$f['job']->company_id;
    $this->actingAs($f['admin'])->postJson($base.'/lock', ['reason' => 'security'])->assertOk();
    $this->postJson($base.'/unlock', ['reason' => 'verified', 'code' => $code])->assertUnprocessable();
    expect(app(ApplicationRestriction::class)->companyBlocked($f['job']->company_id))->toBeTrue();
    $this->postJson($base.'/unlock', ['code' => '123456'])->assertUnprocessable();
    $this->postJson($base.'/unlock', ['reason' => 'verified', 'code' => '123456'])->assertOk();
    expect($f['employer']->fresh()->status)->toBe(UserStatus::Active);
    expect(DB::table('employer_sessions')->where('user_id', $f['employer']->id)->whereNull('revoked_at')->count())->toBe(0);
    expect(DB::table('audit_logs')->where('action', 'company.unlocked')->count())->toBe(1);
})->with([null, '', '000000']);

it('does not accept the same MFA code twice for company unlock', function () {
    $f = applicationAccessFixture();
    $base = '/app/kiem-duyet-cong-ty/'.$f['job']->company_id;
    $this->actingAs($f['admin']);
    foreach (range(1, 2) as $round) {
        $this->postJson($base.'/lock', ['reason' => 'security'])->assertOk();
        $response = $this->postJson($base.'/unlock', ['reason' => 'verified', 'code' => '123456']);
        $round === 1 ? $response->assertOk() : $response->assertUnprocessable();
    }
    expect(app(ApplicationRestriction::class)->companyBlocked($f['job']->company_id))->toBeTrue();
});

it('keeps previously manually locked accounts locked after unlocking a company', function () {
    $f = applicationAccessFixture();
    $f['employer']->forceFill(['status' => UserStatus::Locked])->save();
    $base = '/app/kiem-duyet-cong-ty/'.$f['job']->company_id;
    $this->actingAs($f['admin'])->postJson($base.'/lock', ['reason' => 'security'])->assertOk();
    $this->postJson($base.'/unlock', ['reason' => 'verified', 'code' => '123456'])->assertOk();
    expect($f['employer']->fresh()->status)->toBe(UserStatus::Locked);
});

it('does not unlock shared accounts while another linked company is still locked', function () {
    $f = applicationAccessFixture();
    $other = applicationAccessFixture();
    $other['job']->company->employers()->attach($f['employer']);
    $this->actingAs($f['admin']);
    foreach ([$f, $other] as $scope) {
        $this->postJson('/app/kiem-duyet-cong-ty/'.$scope['job']->company_id.'/lock', ['reason' => 'security'])->assertOk();
    }
    $this->postJson('/app/kiem-duyet-cong-ty/'.$f['job']->company_id.'/unlock', ['reason' => 'verified', 'code' => '123456'])->assertOk();
    expect($f['employer']->fresh()->status)->toBe(UserStatus::Locked);
    $this->postJson('/app/kiem-duyet-cong-ty/'.$other['job']->company_id.'/unlock', ['reason' => 'verified', 'code' => '654321'])->assertOk();
    expect($f['employer']->fresh()->status)->toBe(UserStatus::Active);
});

it('revokes current and scheduled grants only through the separate irreversible company action', function () {
    $f = applicationAccessFixture();
    $current = applicationAccessGrant($f);
    $next = applicationAccessGrant($f, ['starts_at' => $current->ends_at, 'ends_at' => $current->ends_at->addDays(3)]);
    $otherJob = managedJob($f['admin']);
    $otherJob->update(['company_id' => $f['job']->company_id]);
    $otherJob = publishManagedJob($otherJob);
    $otherGrant = applicationAccessGrant(array_replace($f, ['job' => $otherJob]));
    $foreign = applicationAccessFixture();
    $foreignGrant = applicationAccessGrant($foreign);
    $base = '/app/kiem-duyet-cong-ty/'.$f['job']->company_id;
    $this->actingAs($f['admin'])->postJson($base.'/lock', ['reason' => 'security'])->assertOk();
    expect($current->fresh()->status)->toBe('active')->and($next->fresh()->status)->toBe('active');
    $lifecycle = app(AccessGrantLifecycle::class);
    $signature = $lifecycle->companySignature($f['admin'], $f['job']->company_id, $lifecycle->companyAffected($f['job']->company_id));
    $this->get($base)->assertOk()->assertSee((string) $current->id)->assertSee((string) $next->id)->assertDontSee('PRIVATE_CONTACT');
    $this->postJson($base.'/thu-hoi', ['preview_signature' => $signature])->assertUnprocessable();
    $this->postJson($base.'/thu-hoi', ['preview_signature' => $signature, 'reason' => 'security'])->assertOk();
    expect($current->fresh()->status)->toBe('revoked')->and($next->fresh()->status)->toBe('revoked');
    expect($otherGrant->fresh()->status)->toBe('revoked')->and($foreignGrant->fresh()->status)->toBe('active');
    $this->postJson($base.'/unlock', ['reason' => 'verified', 'code' => '123456'])->assertOk();
    expect($current->fresh()->status)->toBe('revoked')->and($next->fresh()->status)->toBe('revoked');
    expect($current->order->fresh()->status)->toBe('paid')->and($next->order->fresh()->status)->toBe('paid');
    expect(app(ApplicationPolicy::class)->viewDetails($f['employer'], $f['applicationId']))->toBeFalse();
    expect(DB::table('audit_logs')->where('action', 'access_grant.revoked')->count())->toBe(3);
    expect(DB::table('audit_logs')->where('action', 'company.grants_revoked')->count())->toBe(1);
});

it('requires a new preview if grants changed before company revocation', function () {
    $f = applicationAccessFixture();
    $current = applicationAccessGrant($f);
    $lifecycle = app(AccessGrantLifecycle::class);
    $signature = $lifecycle->companySignature($f['admin'], $f['job']->company_id, $lifecycle->companyAffected($f['job']->company_id));
    applicationAccessGrant($f, ['starts_at' => $current->ends_at, 'ends_at' => $current->ends_at->addDays(3)]);
    $this->actingAs($f['admin'])->postJson('/app/kiem-duyet-cong-ty/'.$f['job']->company_id.'/thu-hoi', ['preview_signature' => $signature, 'reason' => 'security'])->assertConflict();
    expect(DB::table('access_grants')->where('status', 'revoked')->count())->toBe(0);
});

it('rolls back company flag account session and token changes when audit fails', function () {
    $f = applicationAccessFixture();
    $f['employer']->forceFill(['remember_token' => 'old-token'])->saveQuietly();
    DB::table('sessions')->insert(['id' => 'keep-browser', 'user_id' => $f['employer']->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $this->mock(RecordAudit::class)->shouldReceive('moderation')->andThrow(new RuntimeException('PRIVATE_ERROR'));
    $this->actingAs($f['admin'])->postJson('/app/kiem-duyet-cong-ty/'.$f['job']->company_id.'/lock', ['reason' => 'security'])->assertStatus(503)->assertDontSee('PRIVATE_ERROR');
    expect(app(ApplicationRestriction::class)->companyBlocked($f['job']->company_id))->toBeFalse();
    expect($f['employer']->fresh()->status)->toBe(UserStatus::Active);
    expect($f['employer']->fresh()->remember_token)->toBe('old-token');
    expect(DB::table('sessions')->where('id', 'keep-browser')->exists())->toBeTrue();
    expect(DB::table('company_moderations')->count())->toBe(0);
});

it('prevents staff from manually enabling an account whose company remains blocked', function () {
    $f = applicationAccessFixture();
    $this->actingAs($f['admin'])->postJson('/app/kiem-duyet-cong-ty/'.$f['job']->company_id.'/lock', ['reason' => 'security'])->assertOk();
    try {
        app(EmployerAccounts::class)->setStatus($f['admin'], $f['job']->company, $f['employer'], UserStatus::Active);
        test()->fail('Blocked account cannot be enabled through the old account UI');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(403);
    }
});

it('uses the real Fortify provider for a fresh authenticator challenge and refuses replay', function () {
    app()->forgetInstance(TwoFactorAuthenticationProvider::class);
    $actor = jobManager(Role::Admin);
    $code = (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP');
    app(ConfirmModerationMfa::class)->verify($actor, $code);
    expect(fn () => app(ConfirmModerationMfa::class)->verify($actor, $code))->toThrow(ValidationException::class);
});

it('throttles repeated invalid company unlock codes', function () {
    $f = applicationAccessFixture();
    $base = '/app/kiem-duyet-cong-ty/'.$f['job']->company_id;
    $this->actingAs($f['admin'])->postJson($base.'/lock', ['reason' => 'security'])->assertOk();
    foreach (range(1, 5) as $attempt) {
        $this->postJson($base.'/unlock', ['reason' => 'verified', 'code' => '000000'])->assertUnprocessable();
    }
    $this->postJson($base.'/unlock', ['reason' => 'verified', 'code' => '123456'])->assertStatus(429)->assertHeader('Retry-After');
    expect(app(ApplicationRestriction::class)->companyBlocked($f['job']->company_id))->toBeTrue();
});
