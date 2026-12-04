<?php

use App\Services\ApplicationFormToken;
use App\Services\VerifyTurnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Cache::flush();
    config(['demo.enabled' => true, 'turnstile.site_key' => '1x00000000000000000000AA', 'turnstile.secret_key' => '1x0000000000000000000000000000000AA']);
});

it('rejects dummy token replay outside the exact approved Docker local boundary', function (string $case) {
    app()->detectEnvironment(fn () => $case === 'testing' ? 'testing' : 'local');
    if ($case === 'disabled') {
        config(['demo.enabled' => false]);
    }
    if ($case === 'real_keys') {
        config(['turnstile.site_key' => 'real-site', 'turnstile.secret_key' => 'real-secret']);
    }
    Http::fake(['*' => Http::response(['success' => true])]);
    $token = $case === 'different_token' ? 'different-dummy-token' : 'XXXX.DUMMY.TOKEN.XXXX';
    $action = $case === 'report_action' ? 'report_job' : 'apply_job';
    app(VerifyTurnstile::class)->verify($token, $action);
    try {
        app(VerifyTurnstile::class)->verify($token, $action);
        test()->fail('Replay outside the narrow demo exception must fail');
    } catch (ValidationException) {
        Http::assertSentCount(1);
    }
})->with(['testing', 'disabled', 'real_keys', 'different_token', 'report_action']);

it('still refuses test keys in production even if the Docker demo flag is true', function () {
    app()->detectEnvironment(fn () => 'production');
    Http::fake();
    try {
        app(VerifyTurnstile::class)->verify('XXXX.DUMMY.TOKEN.XXXX');
        test()->fail('Production must not accept dummy keys');
    } catch (ValidationException) {
        Http::assertNothingSent();
    }
});

it('verifies each repeated official dummy token remotely only in the local Docker demo', function () {
    app()->detectEnvironment(fn () => 'local');
    Http::fake(['*' => Http::response(['success' => true])]);
    app(VerifyTurnstile::class)->verify('XXXX.DUMMY.TOKEN.XXXX');
    app(VerifyTurnstile::class)->verify('XXXX.DUMMY.TOKEN.XXXX');
    Http::assertSentCount(2);
});

it('does not turn a failed Siteverify response into success in the demo', function () {
    app()->detectEnvironment(fn () => 'local');
    Http::fake(['*' => Http::response(['success' => false])]);
    expect(fn () => app(VerifyTurnstile::class)->verify('XXXX.DUMMY.TOKEN.XXXX'))->toThrow(ValidationException::class);
});

it('keeps each application form token single use in the repeatable captcha demo', function () {
    app()->detectEnvironment(fn () => 'local');
    $request = Request::create('/');
    $request->setLaravelSession(app('session.store'));
    $service = app(ApplicationFormToken::class);
    $token = $service->issue($request, 1);
    $calls = 0;
    $submit = function () use (&$calls): void {
        $calls++;
    };
    $service->submit($request, 1, $token, $submit);
    expect(fn () => $service->submit($request, 1, $token, $submit))->toThrow(ValidationException::class);
    expect($calls)->toBe(1);
});
