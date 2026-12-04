<?php

use App\Enums\Role;
use App\Filament\Pages\AdminStatisticsPage;
use App\Services\AdminStatistics;
use App\Support\Dong;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../Support/StatisticsFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    config(['app.debug' => false]);
    CarbonImmutable::setTestNow('2026-12-02 05:00:00 UTC');
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('denies the statistics page and direct Livewire access to staff and employers', function (Role $role) {
    $this->actingAs(jobManager($role))->get('/app/thong-ke')->assertForbidden();
    Livewire::test(AdminStatisticsPage::class)->assertForbidden();
})->with([Role::Staff, Role::Employer]);

it('rechecks admin access on a subsequent Livewire request before returning revenue', function () {
    $admin = jobManager(Role::Admin);
    $this->actingAs($admin);
    $page = Livewire::test(AdminStatisticsPage::class);
    DB::table('users')->where('id', $admin->id)->update(['role' => 'staff']);
    $page->call('refreshStatistics')->assertForbidden();
});

it('aggregates fixed live and archived applications and paid revenue at Vietnam month boundaries without identity data', function () {
    $f = statisticsFixture();
    $id = statisticsApplication($f, '2026-10-31 16:59:59+00', 'direct');
    statisticsApplication($f, '2026-10-31 17:00:00+00', 'zalo', 'hired', true);
    statisticsApplication($f, '2026-11-30 16:59:59+00', 'facebook', 'interview');
    statisticsApplication($f, '2026-11-30 17:00:00+00', 'zalo_nhom_1', 'rejected');
    DB::table('application_statistics')->insert(['submitted_month' => '2026-11-01', 'company_id' => $f['job']->company_id, 'job_id' => $f['job']->id, 'status' => 'viewed', 'source_group' => 'other', 'total' => 7]);
    statisticsOrder($f, '2026-10-31 16:59:59+00', amount: 999);
    statisticsOrder($f, '2026-10-31 17:00:00+00', amount: 123456);
    statisticsOrder($f, '2026-11-30 16:59:59+00', 'job_boost', 300000);
    statisticsOrder($f, '2026-11-30 17:00:00+00', amount: 50000);
    statisticsOrder($f, '2026-11-12 00:00:00+00', amount: 0, method: 'gift');
    statisticsOrder($f, '2026-11-12 00:00:00+00', amount: 0, method: 'free_trial');
    statisticsOrder($f, '2026-11-12 00:00:00+00', amount: 900000, status: 'pending');
    statisticsOrder($f, '2026-11-12 00:00:00+00', amount: 800000, status: 'cancelled');
    DB::table('job_page_opens')->insert([['job_id' => $f['job']->id, 'viewed_on' => '2026-11-01', 'total' => 5], ['job_id' => $f['job']->id, 'viewed_on' => '2026-12-01', 'total' => 3]]);
    $queries = [];
    DB::listen(function ($event) use (&$queries): void {
        $queries[] = $event->sql;
    });
    $report = app(AdminStatistics::class)->report($f['admin'], '2026-11', '2026-11');
    expect($report['total'])->toBe(['opens' => 5, 'applications' => 9, 'revenue' => '423456', 'access_grant' => '123456', 'job_boost' => '300000', 'gift' => 1, 'free_trial' => 1]);
    expect($report['statuses'])->toBe(['new' => 0, 'viewed' => 7, 'interview' => 1, 'hired' => 1, 'rejected' => 0]);
    expect($report['sources'])->toBe(['direct' => 0, 'zalo' => 1, 'facebook' => 1, 'other' => 7]);
    $applicationSql = array_values(array_filter($queries, fn ($sql) => str_contains($sql, '"applications"')));
    expect($applicationSql)->toHaveCount(1);
    expect(strtolower($applicationSql[0]))->toContain('union all')->not->toContain('full_name', 'phone_normalized', 'email', 'internal_notes', 'portfolio_url');
    $all = app(AdminStatistics::class)->report($f['admin'], '2026-10', '2026-12');
    expect($all['total']['applications'])->toBe(11)->and($all['total']['revenue'])->toBe('474455');
    $this->actingAs($f['admin'])->get('/app/thong-ke')->assertOk();
    $page = Livewire::test(AdminStatisticsPage::class)->set('fromMonth', '2026-11')->set('untilMonth', '2026-11')->call('refreshStatistics')
        ->assertSee('423.456 ₫')->assertSee('Chưa trừ hoàn tiền ngoài hệ thống')->assertSee('Lượt mở trang (gồm tải lại)');
    expect(json_encode([$page->snapshot, $page->effects]))->not->toContain('PRIVATE_', $id, 'phone_normalized', 'cv_file_id');
});

it('does not lose submitted applications or final statuses when T42 purges them', function () {
    $f = statisticsFixture();
    statisticsApplication($f, '2026-05-31 16:59:59+00', 'facebook', 'hired', true);
    statisticsApplication($f, '2026-05-31 17:00:00+00', 'zalo_nhom_1', 'rejected');
    $before = app(AdminStatistics::class)->report($f['admin'], '2026-05', '2026-06');
    $this->artisan('applications:purge-expired', ['--force' => true])->assertSuccessful();
    expect(DB::table('applications')->count())->toBe(0);
    $after = app(AdminStatistics::class)->report($f['admin'], '2026-05', '2026-06');
    expect($after)->toBe($before)->and($after['total']['applications'])->toBe(2)
        ->and($after['statuses']['hired'])->toBe(1)->and($after['sources']['other'])->toBe(1);
});

it('keeps paid revenue after grant revocation moderation and soft deletion and counts renewal orders separately', function () {
    $f = statisticsFixture();
    $originalOrder = statisticsOrder($f, '2026-12-01 00:00:00+00');
    $renewalOrder = statisticsOrder($f, '2026-12-01 00:00:00+00');
    DB::table('orders')->where('id', $renewalOrder)->update(['is_renewal' => true]);
    DB::table('access_grants')->insert(['order_id' => $originalOrder, 'company_id' => $f['job']->company_id, 'job_id' => $f['job']->id,
        'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'created_by' => $f['admin']->id,
        'status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $f['admin']->id, 'revoked_reason' => 'security']);
    DB::table('jobs')->where('id', $f['job']->id)->update(['moderation_removed_at' => now(), 'deleted_at' => now()]);
    DB::table('companies')->where('id', $f['job']->company_id)->update(['violation_locked_at' => now(), 'deleted_at' => now()]);
    expect(app(AdminStatistics::class)->report($f['admin'], '2026-12', '2026-12')['total']['revenue'])->toBe('200000');
});

it('uses exact integer dong even when paid totals exceed PHP integer capacity', function () {
    $f = statisticsFixture();
    statisticsOrder($f, '2026-12-01 00:00:00+00', amount: PHP_INT_MAX);
    statisticsOrder($f, '2026-12-01 00:00:00+00', amount: PHP_INT_MAX);
    $report = app(AdminStatistics::class)->report($f['admin'], '2026-12', '2026-12');
    expect($report['total']['revenue'])->toBe('18446744073709551614');
    expect(Dong::format($report['total']['revenue']))->toBe('18.446.744.073.709.551.614 ₫');
});

it('validates month ranges and renders zero months without inventing old views', function () {
    $f = statisticsFixture();
    $this->actingAs($f['admin']);
    $page = Livewire::test(AdminStatisticsPage::class)->assertSet('fromMonth', '2026-12');
    $page->set('fromMonth', '2026-13')->call('refreshStatistics')->assertHasErrors('from');
    $page->set('fromMonth', '2026-12')->set('untilMonth', '2026-11')->call('refreshStatistics')->assertHasErrors('until');
    $page->set('fromMonth', '2000-01')->set('untilMonth', '2026-12')->call('refreshStatistics')->assertHasErrors('until');
    $result = app(AdminStatistics::class)->report($f['admin'], '2026-11', '2026-12');
    expect(array_keys($result['months']))->toBe(['2026-11', '2026-12'])->and($result['total']['revenue'])->toBe('0');
});
