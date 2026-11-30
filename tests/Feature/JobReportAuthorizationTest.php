<?php

use App\Enums\Role;
use App\Models\JobReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    // This route is registered only by this test; no production endpoint is added.
    Route::get('/_test/t43/report-management', function () {
        Gate::authorize('viewAny', JobReport::class);

        return response()->noContent();
    });
});

it('denies report management to staff and employers with 403', function (Role $role) {
    $this->actingAs(jobManager($role))->get('/_test/t43/report-management')->assertForbidden();
})->with([Role::Staff, Role::Employer]);

it('denies report management to guests with 403', function () {
    $this->get('/_test/t43/report-management')->assertForbidden();
});

it('rechecks a cached admin actor after locking or changing role', function (string $change) {
    $actor = jobManager(Role::Admin);
    $this->actingAs($actor);
    DB::table('users')->where('id', $actor->id)->update($change === 'locked' ? ['status' => 'locked'] : ['role' => $change]);
    expect(Gate::forUser($actor)->allows('viewAny', JobReport::class))->toBeFalse();
    $this->get('/_test/t43/report-management')->assertForbidden();
})->with(['locked', 'staff', 'employer']);

it('allows only an active admin to manage reports', function () {
    $actor = jobManager(Role::Admin);
    expect(Gate::forUser($actor)->allows('viewAny', JobReport::class))->toBeTrue();
    $this->actingAs($actor)->get('/_test/t43/report-management')->assertNoContent();
});
