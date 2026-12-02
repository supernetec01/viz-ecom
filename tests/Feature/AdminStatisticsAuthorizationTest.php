<?php

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Only this test registers the probe, never routes/web.php or production.
    Route::get('/_test/t45/statistics', function () {
        Gate::authorize('viewAdminStatistics');

        return response()->noContent();
    });
});

it('denies statistics to staff and employers with 403', function (Role $role) {
    $this->actingAs(jobManager($role))->get('/_test/t45/statistics')->assertForbidden();
})->with([Role::Staff, Role::Employer]);

it('denies statistics to guests with 403', function () {
    $this->get('/_test/t45/statistics')->assertForbidden();
});

it('rechecks the database before allowing a cached admin actor to view statistics', function (string $change) {
    $actor = jobManager(Role::Admin);
    $this->actingAs($actor);
    DB::table('users')->where('id', $actor->id)->update($change === 'locked' ? ['status' => 'locked'] : ['role' => $change]);
    expect(Gate::forUser($actor)->allows('viewAdminStatistics'))->toBeFalse();
    $this->get('/_test/t45/statistics')->assertForbidden();
})->with(['locked', 'staff', 'employer']);

it('allows only an active admin to view statistics', function () {
    $actor = jobManager(Role::Admin);
    expect(Gate::forUser($actor)->allows('viewAdminStatistics'))->toBeTrue();
    $this->actingAs($actor)->get('/_test/t45/statistics')->assertNoContent();
});
