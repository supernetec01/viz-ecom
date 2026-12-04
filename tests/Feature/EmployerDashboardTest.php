<?php

use App\Enums\Role;
use App\Filament\Pages\EmployerDashboardPage;
use App\Models\Order;
use App\Services\EmployerDashboard;
use App\Services\RequestApplicationAccess;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../Support/ApplicationPolicyFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    config(['app.debug' => false]);
    CarbonImmutable::setTestNow('2026-12-04 05:00:00 UTC');
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('denies the actual employer page and direct Livewire access to admins and staff', function (Role $role) {
    $this->actingAs(jobManager($role))->get('/app/tong-quan-tuyen-dung')->assertForbidden();
    Livewire::test(EmployerDashboardPage::class)->assertForbidden();
})->with([Role::Admin, Role::Staff]);

it('rechecks dashboard permissions on the next Livewire request', function (string $case) {
    $f = applicationAccessFixture();
    $this->actingAs($f['employer']);
    $page = Livewire::test(EmployerDashboardPage::class);
    if ($case === 'company') {
        DB::table('companies')->where('id', $f['job']->company_id)->update(['violation_locked_at' => now()]);
    } else {
        DB::table('users')->where('id', $f['employer']->id)->update($case === 'locked' ? ['status' => 'locked'] : ['role' => 'staff']);
    }
    $page->call('$refresh')->assertForbidden();
})->with(['role', 'locked', 'company']);

it('shows only its allowed jobs and new retained applications without projecting identity fields', function () {
    $f = applicationAccessFixture();
    $other = applicationAccessFixture();
    DB::table('applications')->where('id', $f['applicationId'])->update(['submitted_at' => now()->subDays(30)]);
    foreach (['viewed', 'interview', 'hired', 'rejected', 'soft', 'pending', 'expired'] as $index => $status) {
        $record = (array) DB::table('applications')->where('id', $f['applicationId'])->first();
        $record['id'] = (string) Str::ulid();
        $record['phone_normalized'] = '09000000'.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
        $record['status'] = in_array($status, ['soft', 'pending', 'expired'], true) ? 'new' : $status;
        $record['deleted_at'] = $status === 'soft' ? now() : null;
        $record['retention_pending_at'] = $status === 'pending' ? now() : null;
        $record['submitted_at'] = $status === 'expired' ? now()->subMonthsNoOverflow(6) : now();
        DB::table('applications')->insert($record);
    }
    DB::table('application_statistics')->insert(['submitted_month' => '2026-11-01', 'company_id' => $f['job']->company_id, 'job_id' => $f['job']->id, 'status' => 'new', 'source_group' => 'direct', 'total' => 30]);
    $queries = [];
    DB::listen(function ($event) use (&$queries): void {
        $queries[] = $event->sql;
    });
    $report = app(EmployerDashboard::class)->report($f['employer']);
    expect($report['jobs'])->toBe(1)->and($report['new_applications'])->toBe(1)->and($report['rows'][0]['new_applications'])->toBe(1);
    expect(array_column($report['rows'], 'id'))->toBe([$f['job']->id]);
    expect(implode("\n", $queries))->not->toContain('full_name', 'phone_normalized', 'internal_notes', 'cv_file_id', 'portfolio_url');
    $this->actingAs($f['employer'])->get('/app/tong-quan-tuyen-dung')->assertOk()->assertSee(__('employer-dashboard.title'))
        ->assertDontSee('PRIVATE_')->assertDontSee('CANDIDATE_VISIBLE_NAME')->assertDontSee('0912345678')
        ->assertDontSee($other['applicationId'])->assertHeader('Cache-Control', 'no-store, private')->assertSee('noindex');
    $live = Livewire::test(EmployerDashboardPage::class);
    $live->assertDontSee('PRIVATE_')->assertDontSee('0912345678');
    expect(json_encode($live->snapshot))->not->toContain('PRIVATE_', '0912345678', $f['applicationId']);
    expect(DB::table('applications')->where('id', $f['applicationId'])->value('status'))->toBe('new');
});

it('does not expose unpublished removed or deleted job scopes', function (string $case) {
    $f = applicationAccessFixture();
    match ($case) {
        'draft', 'pending' => DB::table('jobs')->where('id', $f['job']->id)->update(['status' => $case]),
        'removed' => DB::table('jobs')->where('id', $f['job']->id)->update(['moderation_removed_at' => now()]),
        'job_deleted' => DB::table('jobs')->where('id', $f['job']->id)->update(['deleted_at' => now()]),
        'company_deleted' => DB::table('companies')->where('id', $f['job']->company_id)->update(['deleted_at' => now()]),
        'unlinked' => DB::table('company_user')->where('user_id', $f['employer']->id)->delete(),
    };
    $report = app(EmployerDashboard::class)->report($f['employer']);
    expect($report['jobs'])->toBe(0)->and($report['new_applications'])->toBe(0)->and($report['rows'])->toBe([]);
})->with(['draft', 'pending', 'removed', 'job_deleted', 'company_deleted', 'unlinked']);

it('keeps all T37 approved job states visible without widening access to other companies', function (string $state) {
    $f = applicationAccessFixture();
    DB::table('jobs')->where('id', $f['job']->id)->update(['status' => $state]);
    $report = app(EmployerDashboard::class)->report($f['employer']);
    expect($report['jobs'])->toBe(1)->and($report['rows'][0]['status'])->toBe($state);
})->with(['published', 'paused', 'expired', 'closed']);

it('shows active adjacent renewal coverage and immediately drops it after expiry or revocation', function () {
    $f = applicationAccessFixture();
    $first = applicationAccessGrant($f, ['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    $second = applicationAccessGrant($f, ['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(3)]);
    $future = applicationAccessGrant($f, ['starts_at' => now()->addDays(7), 'ends_at' => now()->addDays(10)]);
    $access = app(EmployerDashboard::class)->report($f['employer'])['rows'][0]['access'];
    expect($access['state'])->toBe('active')->and($access['days'])->toBe(3)->and($access['ends_at']->equalTo(now()->addDays(3)))->toBeTrue();
    DB::table('access_grants')->where('id', $second->id)->update(['status' => 'revoked']);
    expect(app(EmployerDashboard::class)->report($f['employer'])['rows'][0]['access']['days'])->toBe(1);
    CarbonImmutable::setTestNow($first->ends_at);
    $access = app(EmployerDashboard::class)->report($f['employer'])['rows'][0]['access'];
    expect($access['state'])->toBe('scheduled')->and($access['starts_at']->equalTo($future->starts_at))->toBeTrue()->and($access['days'])->toBe(0);
});

it('never calls unpaid revoked or expired grants active', function (string $case) {
    $f = applicationAccessFixture();
    if ($case !== 'none') {
        $grant = applicationAccessGrant($f);
        match ($case) {
            'revoked' => DB::table('access_grants')->where('id', $grant->id)->update(['status' => 'revoked']),
            'expired' => DB::table('access_grants')->where('id', $grant->id)->update(['starts_at' => now()->subDays(2), 'ends_at' => now()]),
            'unpaid' => DB::table('orders')->where('id', $grant->order_id)->update(['status' => 'pending']),
        };
    }
    $this->actingAs($f['employer'])->get('/app/tong-quan-tuyen-dung')->assertOk()->assertSee(__('employer-dashboard.locked'))
        ->assertSee(route('access-orders.store', $f['job']->id), false);
    expect(app(EmployerDashboard::class)->report($f['employer'])['rows'][0]['access']['state'])->toBe('locked');
})->with(['none', 'revoked', 'expired', 'unpaid']);

it('uses existing T37 pending orders without creating orders on GET or offering self renewal', function () {
    $f = applicationAccessFixture();
    config(['access-payments.amount_vnd' => 123000, 'access-payments.duration_days' => 30, 'access-payments.bank_name' => 'TEST BANK', 'access-payments.account_number' => '000000000001', 'access-payments.account_holder' => 'TEST HOLDER']);
    $pending = app(RequestApplicationAccess::class)->request($f['employer'], (string) $f['job']->id);
    $this->actingAs($f['employer'])->get('/app/tong-quan-tuyen-dung')->assertOk()->assertSee(route('access-orders.show', $pending->id), false)
        ->assertDontSee(route('access-orders.store', $f['job']->id), false);
    expect(Order::count())->toBe(1);
    applicationAccessGrant($f, ['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
    $this->get('/app/tong-quan-tuyen-dung')->assertOk()->assertSee(__('employer-dashboard.scheduled'))
        ->assertDontSee(route('access-orders.store', $f['job']->id), false)->assertDontSee('/gia-han');
});

it('renders an empty state and routes the employer home to its overview', function () {
    $actor = jobManager(Role::Employer);
    $this->actingAs($actor)->get('/app/tong-quan-tuyen-dung')->assertOk()->assertSee(__('employer-dashboard.empty'));
    $this->get('/app')->assertRedirect('/app/tong-quan-tuyen-dung');
});

it('keeps the existing admin and staff home available without employer data', function (Role $role) {
    $this->actingAs(jobManager($role))->get('/app')->assertOk()->assertDontSee(__('employer-dashboard.new'));
})->with([Role::Admin, Role::Staff]);

it('paginates ten jobs with bounded queries and keeps company scope after pagination', function () {
    $f = applicationAccessFixture();
    $foreign = applicationAccessFixture();
    $secondCompany = publishManagedJob(managedJob($f['admin']));
    $secondCompany->company->employers()->attach($f['employer']);
    for ($index = 0; $index < 10; $index++) {
        $record = (array) DB::table('jobs')->where('id', $f['job']->id)->first();
        unset($record['id']);
        $record['title'] = 'OWN_POSITION_'.$index;
        $record['slug'] = 'own-position-'.$index;
        DB::table('jobs')->insert($record);
    }
    $queries = [];
    DB::listen(function ($event) use (&$queries): void {
        $queries[] = $event->sql;
    });
    $one = app(EmployerDashboard::class)->report($f['employer']);
    $queryCount = count($queries);
    expect($one['jobs'])->toBe(12)->and($one['rows'])->toHaveCount(10)->and($one['last_page'])->toBe(2);
    expect($queryCount)->toBeLessThan(30);
    $queries = [];
    $two = app(EmployerDashboard::class)->report($f['employer'], 2);
    expect($two['rows'])->toHaveCount(2)->and(count($queries))->toBe($queryCount);
    $all = array_merge(array_column($one['rows'], 'id'), array_column($two['rows'], 'id'));
    expect(array_unique($all))->toHaveCount(12)->and($all)->not->toContain($foreign['job']->id);
    $this->actingAs($f['employer']);
    Livewire::test(EmployerDashboardPage::class)->call('nextPage')->assertViewHas('overview', fn ($view) => $view['page'] === 2 && count($view['rows']) === 2);
    $this->get('/app/tong-quan-tuyen-dung?company_id='.$foreign['job']->company_id.'&job_id='.$foreign['job']->id)
        ->assertOk()->assertDontSee(route('access-orders.store', $foreign['job']->id), false);
    Livewire::withQueryParams(['company_id' => $foreign['job']->company_id, 'job_id' => $foreign['job']->id])->test(EmployerDashboardPage::class)
        ->assertViewHas('overview', fn ($view) => $view['jobs'] === 12 && count($view['rows']) === 10);
});

it('drops detached company rows and newly locked applications on refresh without exposing cached data', function () {
    $f = applicationAccessFixture();
    $this->actingAs($f['employer']);
    $page = Livewire::test(EmployerDashboardPage::class)->assertViewHas('overview', fn ($view) => $view['new_applications'] === 1);
    DB::table('applications')->where('id', $f['applicationId'])->update(['retention_pending_at' => now()]);
    $page->call('$refresh')->assertViewHas('overview', fn ($view) => $view['new_applications'] === 0);
    DB::table('company_user')->where('user_id', $f['employer']->id)->delete();
    $page->call('$refresh')->assertViewHas('overview', fn ($view) => $view['jobs'] === 0 && $view['rows'] === []);
});

it('does not create an order when the overview has no payment configuration', function () {
    $f = applicationAccessFixture();
    config(['access-payments.amount_vnd' => null, 'access-payments.bank_name' => null]);
    $this->actingAs($f['employer'])->get('/app/tong-quan-tuyen-dung')->assertOk();
    expect(Order::count())->toBe(0);
    $this->post('/app/mo-ho-so/'.$f['job']->id)->assertStatus(503);
    expect(Order::count())->toBe(0);
});
