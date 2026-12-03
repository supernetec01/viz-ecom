<?php

use App\Enums\Role;
use App\Models\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Registered only by this test; this is not a deletion endpoint.
    Route::get('/_test/t46/legal-deletion-access', function () {
        Gate::authorize('manageLegalDeletions', Application::class);

        return response()->noContent();
    });
});

it('denies legal deletion management to staff and employers with 403', function (Role $role) {
    $this->actingAs(jobManager($role))->get('/_test/t46/legal-deletion-access')->assertForbidden();
})->with([Role::Staff, Role::Employer]);

it('denies legal deletion management to guests with 403', function () {
    $this->get('/_test/t46/legal-deletion-access')->assertForbidden();
});

it('rechecks a cached admin role and status before allowing legal deletion management', function (string $change) {
    $actor = jobManager(Role::Admin);
    $this->actingAs($actor);
    DB::table('users')->where('id', $actor->id)->update($change === 'locked' ? ['status' => 'locked'] : ['role' => $change]);
    expect(Gate::forUser($actor)->allows('manageLegalDeletions', Application::class))->toBeFalse();
    $this->get('/_test/t46/legal-deletion-access')->assertForbidden();
})->with(['locked', 'staff', 'employer']);

it('allows only an active admin to manage legal deletion requests', function () {
    $actor = jobManager(Role::Admin);
    expect(Gate::forUser($actor)->allows('manageLegalDeletions', Application::class))->toBeTrue();
    $this->actingAs($actor)->get('/_test/t46/legal-deletion-access')->assertNoContent();
});
