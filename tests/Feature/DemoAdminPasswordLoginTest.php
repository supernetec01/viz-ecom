<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\ConfirmModerationMfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->detectEnvironment(fn () => 'local');
    config(['demo.enabled' => true, 'demo.admin_password_only' => true]);
    $this->withSession(['_token' => 'demo-admin-csrf-fixture']);
});

it('keeps mandatory MFA outside the exact local demo admin boundary', function (string $case) {
    $role = $case === 'staff' ? Role::Staff : Role::Admin;
    $email = $case === 'other_admin' ? 'other-admin@viz-ecom.test' : 'admin@viz-ecom.test';
    $user = User::factory()->create(['role' => $role, 'email' => $email]);
    if (in_array($case, ['production', 'staging', 'testing'], true)) {
        app()->detectEnvironment(fn () => $case);
    }
    if ($case === 'demo_off') {
        config(['demo.enabled' => false]);
    }
    if ($case === 'option_off') {
        config(['demo.admin_password_only' => false]);
    }
    $response = $this->actingAs($user)->get($case === 'production' ? 'https://localhost:8000/app' : '/app');
    $response->assertRedirect(route('security'));
})->with(['production', 'staging', 'testing', 'demo_off', 'option_off', 'staff', 'other_admin']);

it('does not allow a locked admin through the local demo exception', function () {
    $user = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@viz-ecom.test', 'status' => UserStatus::Locked]);
    $this->actingAs($user)->get('/app')->assertRedirect('/app/login');
    $this->assertGuest();
});

it('rechecks the current role before allowing the local demo admin exception', function () {
    $user = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@viz-ecom.test']);
    $this->actingAs($user);
    DB::table('users')->where('id', $user->id)->update(['role' => 'staff']);
    $this->get('/app')->assertRedirect(route('security'));
});

it('allows password login directly to the local demo admin panel when MFA is disabled', function () {
    $user = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@viz-ecom.test']);
    $this->post('/login', ['_token' => 'demo-admin-csrf-fixture', 'email' => $user->email, 'password' => 'password'])->assertRedirect('/app');
    $this->assertAuthenticatedAs($user);
    $this->get('/app')->assertOk();
});

it('lets only the opted in demo admin disable MFA through the existing Fortify action', function () {
    $user = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@viz-ecom.test',
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete('/user/two-factor-authentication', ['_token' => 'demo-admin-csrf-fixture'])->assertRedirect();
    $fresh = $user->fresh();
    expect($fresh->two_factor_secret)->toBeNull()->and($fresh->two_factor_recovery_codes)->toBeNull()->and($fresh->two_factor_confirmed_at)->toBeNull();
    $this->get('/app')->assertOk();
});

it('still challenges the demo admin if an enrolled factor has not been disabled', function () {
    $user = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@viz-ecom.test',
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()]);
    $this->post('/login', ['_token' => 'demo-admin-csrf-fixture', 'email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
});

it('does not bypass fresh MFA for sensitive administrative operations', function () {
    $user = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@viz-ecom.test']);
    expect(fn () => app(ConfirmModerationMfa::class)->verify($user, '123456'))->toThrow(ValidationException::class);
});

it('keeps CSRF protection enabled for password only demo login', function () {
    $user = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@viz-ecom.test']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(419);
    $this->assertGuest();
});

it('refuses the demo disable command outside its approved scope without changing MFA', function (string $case) {
    $user = User::factory()->create(['role' => $case === 'staff' ? Role::Staff : Role::Admin, 'email' => 'admin@viz-ecom.test',
        'status' => $case === 'locked' ? UserStatus::Locked : UserStatus::Active,
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()]);
    $before = $user->getRawOriginal('two_factor_secret');
    $database = config('database.connections.pgsql.database');
    if ($case === 'production') {
        app()->detectEnvironment(fn () => 'production');
    }
    if ($case === 'demo_off') {
        config(['demo.enabled' => false]);
    }
    if ($case === 'option_off') {
        config(['demo.admin_password_only' => false]);
    }
    if ($case === 'wrong_database') {
        config(['database.connections.pgsql.database' => 'viz_ecom']);
    }
    $this->artisan('demo:disable-admin-mfa')->assertFailed();
    config(['database.connections.pgsql.database' => $database]);
    expect($user->fresh()->getRawOriginal('two_factor_secret'))->toBe($before);
})->with(['production', 'demo_off', 'option_off', 'wrong_database', 'staff', 'locked']);

it('disables only the selected demo admins MFA and sessions idempotently while preserving the password', function () {
    $user = User::factory()->create(['role' => Role::Admin, 'email' => 'admin@viz-ecom.test',
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()]);
    $other = User::factory()->create(['role' => Role::Admin, 'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()]);
    foreach ([$user, $other] as $actor) {
        DB::table('sessions')->insert(['id' => 'fixture-session-'.$actor->id, 'user_id' => $actor->id, 'payload' => '', 'last_activity' => time()]);
    }
    $password = $user->password;
    $this->artisan('demo:disable-admin-mfa')->assertSuccessful();
    $fresh = $user->fresh();
    expect($fresh->two_factor_secret)->toBeNull()->and($fresh->two_factor_recovery_codes)->toBeNull()->and($fresh->two_factor_confirmed_at)->toBeNull();
    expect($fresh->password)->toBe($password)->and($other->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();
    expect(DB::table('sessions')->where('user_id', $other->id)->exists())->toBeTrue();
    $this->artisan('demo:disable-admin-mfa')->assertSuccessful();
    expect($user->fresh()->password)->toBe($password);
});
