<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('refuses demo seeding without explicit flags or on a real database or production', function (string $case) {
    config(['demo.enabled' => true, 'seeding.sample_password' => 'Only-Demo-Password-2026']);
    match ($case) {
        'flag' => config(['demo.enabled' => false]),
        'database' => config(['database.connections.pgsql.database' => 'viz_ecom']),
        'password' => config(['seeding.sample_password' => null]),
        'production' => app()->detectEnvironment(fn () => 'production'),
    };
    try {
        app(DemoSeeder::class)->run();
        test()->fail('Unsafe demo seeding must be denied');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toContain('restricted');
    }
    expect(User::count())->toBe(0);
    $this->artisan('demo:setup')->assertFailed();
})->with(['flag', 'database', 'password', 'production']);

it('seeds a useful isolated demo idempotently without resetting passwords or MFA', function () {
    config(['demo.enabled' => true, 'seeding.sample_password' => 'Only-Demo-Password-2026']);
    app(DemoSeeder::class)->run();
    $admin = User::where('email', 'admin@viz-ecom.test')->sole();
    $admin->forceFill(['password' => 'Changed-Demo-Password-2026', 'two_factor_secret' => encrypt('DEMO_SECRET'), 'two_factor_confirmed_at' => now()])->save();
    DB::table('companies')->update(['verified_at' => null, 'verified_by' => null]);
    DB::table('users')->where('role', 'employer')->update(['status' => 'locked']);
    app(DemoSeeder::class)->run();
    expect(User::count())->toBe(3)->and(DB::table('jobs')->count())->toBe(2)->and(DB::table('orders')->count())->toBe(1)->and(DB::table('access_grants')->count())->toBe(1);
    expect(Hash::check('Changed-Demo-Password-2026', $admin->fresh()->password))->toBeTrue();
    expect(decrypt($admin->fresh()->two_factor_secret))->toBe('DEMO_SECRET');
    expect(DB::table('applications')->count())->toBe(0);
    expect(DB::table('companies')->whereNotNull('verified_at')->count())->toBe(0);
    expect(User::where('role', 'employer')->sole()->status->value)->toBe('locked');
});
