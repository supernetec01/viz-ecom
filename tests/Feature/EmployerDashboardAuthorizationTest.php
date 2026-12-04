<?php

use App\Enums\Role;
use App\Support\ApplicationRestriction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/../Support/ApplicationPolicyFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    // This probe is registered only by the test, never by a production route file.
    Route::get('/_test/t47/employer-dashboard', function () {
        Gate::authorize('viewEmployerDashboard');

        return response()->noContent();
    });
});

it('denies the employer dashboard to admins and staff with 403', function (Role $role) {
    $this->actingAs(jobManager($role))->get('/_test/t47/employer-dashboard')->assertForbidden();
})->with([Role::Admin, Role::Staff]);

it('denies the employer dashboard to guests with 403', function () {
    $this->get('/_test/t47/employer-dashboard')->assertForbidden();
});

it('rechecks a cached employer role and status before allowing the dashboard', function (string $change) {
    $actor = jobManager(Role::Employer);
    $this->actingAs($actor);
    DB::table('users')->where('id', $actor->id)->update($change === 'locked' ? ['status' => 'locked'] : ['role' => $change]);
    expect(Gate::forUser($actor)->allows('viewEmployerDashboard'))->toBeFalse();
    $this->get('/_test/t47/employer-dashboard')->assertForbidden();
})->with(['locked', 'admin', 'staff']);

it('denies an employer belonging to a violation locked company even when the cached account says active', function () {
    $f = applicationAccessFixture();
    $this->actingAs($f['employer']);
    DB::table('companies')->where('id', $f['job']->company_id)->update(['violation_locked_at' => now()]);
    expect(app(ApplicationRestriction::class)->accountBlocked($f['employer']->id))->toBeTrue();
    $this->get('/_test/t47/employer-dashboard')->assertForbidden();
});

it('allows an active unblocked employer to enter the dashboard', function () {
    $actor = jobManager(Role::Employer);
    expect(Gate::forUser($actor)->allows('viewEmployerDashboard'))->toBeTrue();
    $this->actingAs($actor)->get('/_test/t47/employer-dashboard')->assertNoContent();
});
