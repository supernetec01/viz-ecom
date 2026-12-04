<?php

use App\Models\Job;
use App\Models\JobBoost;
use App\Models\Location;
use App\Models\Plan;
use App\Services\ListPublicJobs;
use App\Services\ManageJobs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/BoostFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['access-payments.bank_name' => 'T41 TEST BANK', 'access-payments.account_number' => '000000000001', 'access-payments.account_holder' => 'T41 TEST HOLDER']);
    $this->travelTo(CarbonImmutable::parse('2026-11-28T16:30:00Z'));
});

function t41Job(array $f, string $title, bool $sameCompany = false): Job
{
    $job = publishManagedJob(managedJob($f['staff']));
    DB::table('jobs')->where('id', $job->id)->update(['title' => $title] + ($sameCompany ? ['company_id' => $f['job']->company_id] : []));

    return $job->fresh();
}

function t41Boost(array $f, Job $job, int $priority): JobBoost
{
    $plan = Plan::create(['name' => 'Gói thử nghiệm ưu tiên '.$priority, 'duration_days' => 3, 'priority' => $priority, 'price' => 225000]);
    $scope = array_replace($f, ['job' => $job, 'plan' => $plan]);

    return boostConfirm($scope, boostPending($scope))['boost'];
}

it('puts an older active boosted job ahead of newer ordinary jobs with a featured label', function () {
    $f = boostFixture();
    $old = $f['job'];
    $this->travel(1)->minutes();
    $new = t41Job($f, 'Tin thường mới');
    t41Boost($f, $old, 10);
    $response = $this->get('/viec-lam')->assertOk();
    expect($response->viewData('jobs')->pluck('id')->all())->toBe([$old->id, $new->id]);
    $response->assertSee(__('public.featured'));
});

it('sorts highest effective priority then publication time then descending id', function () {
    $f = boostFixture();
    $low = $f['job'];
    $highOld = t41Job($f, 'Ưu tiên cao cũ');
    $highNew = t41Job($f, 'Ưu tiên cao mới');
    $highTie = t41Job($f, 'Ưu tiên cao cùng giờ');
    DB::table('jobs')->where('id', $highOld->id)->update(['published_at' => now()->subHour()]);
    foreach ([[$low, 1], [$highOld, 30], [$highNew, 30], [$highTie, 30]] as [$job, $priority]) {
        t41Boost($f, $job, $priority);
    }
    expect($this->get('/viec-lam')->viewData('jobs')->pluck('id')->all())->toBe([$highTie->id, $highNew->id, $highOld->id, $low->id]);
});

it('takes the maximum overlapping boost rather than adding priorities or duplicating a job', function () {
    $f = boostFixture();
    $many = $f['job'];
    $winner = t41Job($f, 'Một gói ưu tiên cao hơn');
    t41Boost($f, $many, 10);
    t41Boost($f, $many, 10);
    t41Boost($f, $many, 12);
    t41Boost($f, $winner, 15);
    $jobs = $this->get('/viec-lam')->viewData('jobs');
    expect($jobs->pluck('id')->all())->toBe([$winner->id, $many->id]);
    expect($jobs->total())->toBe(2);
    expect($jobs->firstWhere('id', $many->id)->active_boost_priority)->toBe(12);
});

it('removes expired boosts and featured labels exactly at the end without running a scheduler', function () {
    $f = boostFixture();
    $this->travel(1)->minutes();
    $new = t41Job($f, 'Tin thường mới');
    $boost = t41Boost($f, $f['job'], 10);
    $this->travelTo($boost->ends_at->subSecond());
    expect($this->get('/viec-lam')->viewData('jobs')->pluck('id')->all())->toBe([$f['job']->id, $new->id]);
    $this->travelTo($boost->ends_at);
    $response = $this->get('/viec-lam')->assertOk()->assertDontSee('class="featured-tag"', false);
    expect($response->viewData('jobs')->pluck('id')->all())->toBe([$new->id, $f['job']->id]);
    expect($response->viewData('jobs')->firstWhere('id', $f['job']->id)->active_boost_priority)->toBeNull();
});

it('ignores future boosts until their inclusive start boundary', function () {
    $f = boostFixture();
    $new = t41Job($f, 'Tin thường');
    $at = CarbonImmutable::now('UTC');
    $this->travel(1)->days();
    $boost = t41Boost($f, $f['job'], 50);
    $this->travelTo($at);
    $response = $this->get('/viec-lam')->assertDontSee('class="featured-tag"', false);
    expect($response->viewData('jobs')->pluck('id')->all())->toBe([$new->id, $f['job']->id]);
    $this->travelTo($boost->starts_at);
    expect($this->get('/viec-lam')->viewData('jobs')->pluck('id')->all())->toBe([$f['job']->id, $new->id]);
});

it('applies the same ranking and label inside a public company while keeping other companies out', function () {
    $f = boostFixture();
    $same = t41Job($f, 'Cùng công ty', sameCompany: true);
    $foreign = t41Job($f, 'Công ty khác');
    t41Boost($f, $f['job'], 10);
    t41Boost($f, $foreign, 100);
    $response = $this->get('/cong-ty/'.$f['job']->company_id)->assertOk()->assertSee(__('public.featured'))->assertDontSee('Công ty khác');
    expect($response->viewData('jobs')->pluck('id')->all())->toBe([$f['job']->id, $same->id]);
});

it('falls back to the remaining lower boost when the highest one expires', function () {
    $f = boostFixture();
    $other = t41Job($f, 'Ưu tiên trung bình');
    $highest = t41Boost($f, $f['job'], 30);
    $this->travel(1)->days();
    t41Boost($f, $f['job'], 10);
    t41Boost($f, $other, 20);
    expect($this->get('/viec-lam')->viewData('jobs')->pluck('id')->all())->toBe([$f['job']->id, $other->id]);
    $this->travelTo($highest->ends_at);
    $jobs = $this->get('/viec-lam')->viewData('jobs');
    expect($jobs->pluck('id')->all())->toBe([$other->id, $f['job']->id]);
    expect($jobs->firstWhere('id', $f['job']->id)->active_boost_priority)->toBe(10);
});

it('keeps the ordinary publication and id order and no label when there are no active boosts', function () {
    $f = boostFixture();
    $same = t41Job($f, 'Cùng giờ đăng');
    $this->travel(1)->minutes();
    $latest = t41Job($f, 'Mới nhất');
    $response = $this->get('/viec-lam')->assertDontSee('class="featured-tag"', false);
    expect($response->viewData('jobs')->pluck('id')->all())->toBe([$latest->id, $same->id, $f['job']->id]);
});

it('does not promote a pending order or allow client supplied priority to alter ranking', function () {
    $f = boostFixture();
    $new = t41Job($f, 'Tin mới');
    boostPending($f);
    $response = $this->get('/viec-lam?active_boost_priority=999999&featured=1&sort=priority')->assertOk()->assertDontSee('class="featured-tag"', false);
    expect($response->viewData('jobs')->pluck('id')->all())->toBe([$new->id, $f['job']->id]);
    expect($response->viewData('jobs')->firstWhere('id', $f['job']->id)->active_boost_priority)->toBeNull();
});

it('keeps boosted nonpublic jobs out of the list regardless of their priority', function (string $reason) {
    $f = boostFixture();
    t41Boost($f, $f['job'], 1000000);
    match ($reason) {
        'job_deleted' => $f['job']->delete(),
        'company_deleted' => $f['job']->company->delete(),
        'unverified' => $f['job']->company->forceFill(['verified_at' => null])->save(),
        'partial_verification' => $f['job']->company->forceFill(['verified_by' => null])->save(),
        'overdue' => DB::table('jobs')->where('id', $f['job']->id)->update(['published_at' => now()->subHour(), 'expires_at' => now()]),
        'future_publication' => DB::table('jobs')->where('id', $f['job']->id)->update(['published_at' => now()->addHour()]),
        default => DB::table('jobs')->where('id', $f['job']->id)->update(['status' => $reason]),
    };
    $response = $this->get('/viec-lam')->assertOk()->assertDontSee('class="featured-tag"', false);
    expect($response->viewData('jobs')->total())->toBe(0);
})->with(['draft', 'pending', 'paused', 'expired', 'closed', 'job_deleted', 'company_deleted', 'unverified', 'partial_verification', 'overdue', 'future_publication']);

it('preserves boost time and ranking across pause resume and expiry while paused', function () {
    $f = boostFixture();
    $other = t41Job($f, 'Tin ưu tiên thấp hơn');
    $boost = t41Boost($f, $f['job'], 20);
    t41Boost($f, $other, 10);
    $before = $boost->fresh()->getAttributes();
    app(ManageJobs::class)->changeState($f['staff'], $f['job'], 'pause');
    expect($this->get('/viec-lam')->viewData('jobs')->pluck('id')->all())->toBe([$other->id]);
    $this->travel(1)->hours();
    app(ManageJobs::class)->changeState($f['staff'], $f['job']->fresh(), 'resume');
    expect($this->get('/viec-lam')->viewData('jobs')->pluck('id')->all())->toBe([$f['job']->id, $other->id]);
    expect($boost->fresh()->getAttributes())->toBe($before);
    app(ManageJobs::class)->changeState($f['staff'], $f['job']->fresh(), 'pause');
    $this->travelTo($boost->ends_at);
    app(ManageJobs::class)->changeState($f['staff'], $f['job']->fresh(), 'resume');
    $jobs = $this->get('/viec-lam')->viewData('jobs');
    expect($jobs->firstWhere('id', $f['job']->id)->active_boost_priority)->toBeNull();
    expect($boost->fresh()->getAttributes())->toBe($before);
});

it('applies filters and accent insensitive search before ranking the matching jobs', function () {
    $f = boostFixture();
    $match = t41Job($f, 'Nhân viên kế toán');
    $other = t41Job($f, 'Nhân viên kế toán khác tỉnh');
    $location = Location::create(['code' => '56', 'name' => 'Khánh Hòa']);
    DB::table('jobs')->where('id', $other->id)->update(['location_id' => $location->id]);
    t41Boost($f, $match, 10);
    t41Boost($f, $other, 1000000);
    $url = '/viec-lam?'.http_build_query(['q' => 'ke toan', 'dia_diem' => $match->location_id]);
    $response = $this->get($url)->assertOk();
    expect($response->viewData('jobs')->pluck('id')->all())->toBe([$match->id]);
    expect($response->viewData('filters')['q'])->toBe('ke toan');
});

it('paginates a mix of overlapping boosts and ordinary jobs without duplicates on both public lists', function () {
    $f = boostFixture();
    $rank = [];
    for ($index = 0; $index < 27; $index++) {
        $job = $index === 0 ? $f['job'] : t41Job($f, 'Phân trang '.$index, sameCompany: true);
        $priority = $index % 4 === 0 ? 0 : ($index % 3 + 1) * 10;
        if ($priority) {
            t41Boost($f, $job, $priority);
        }
        if ($index === 5) {
            t41Boost($f, $job, 1);
        }
        $rank[] = ['id' => $job->id, 'priority' => $priority];
    }
    $expected = collect($rank)->sort(fn ($left, $right) => ($right['priority'] <=> $left['priority']) ?: ($right['id'] <=> $left['id']))->pluck('id')->values()->all();
    foreach (['/viec-lam', '/cong-ty/'.$f['job']->company_id] as $base) {
        $seen = [];
        for ($page = 1; $page <= 3; $page++) {
            $response = $this->get($base.'?page='.$page)->assertOk();
            $jobs = $response->viewData('jobs');
            expect($jobs->total())->toBe(27);
            expect($jobs->pluck('id')->all())->toBe(array_slice($expected, ($page - 1) * ListPublicJobs::PER_PAGE, ListPublicJobs::PER_PAGE));
            expect(substr_count($response->getContent(), 'class="featured-tag"'))->toBe($jobs->whereNotNull('active_boost_priority')->count());
            $seen = array_merge($seen, $jobs->pluck('id')->all());
        }
        expect($seen)->toBe($expected);
        expect(count(array_unique($seen)))->toBe(27);
    }
});

it('keeps query count bounded and public projection free of financial details with multiple boosts', function () {
    $f = boostFixture();
    t41Boost($f, $f['job'], 10);
    t41Boost($f, $f['job'], 20);
    t41Job($f, 'Không có gói');
    DB::enableQueryLog();
    try {
        $jobs = app(ListPublicJobs::class)->paginate();
        foreach ($jobs as $job) {
            $job->workplaceAddress();
            $job->company->name;
            $job->category->name;
        }
        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(5);
    } finally {
        DB::disableQueryLog();
    }
    foreach ($jobs as $job) {
        expect(array_intersect(['order_id', 'plan_id', 'payment_instructions', 'transaction_reference', 'phone_normalized', 'cv_file_id', 'portfolio_url'], array_keys($job->getAttributes())))->toBe([]);
        expect($job->relationLoaded('boosts'))->toBeFalse();
    }
    $this->get('/viec-lam')->assertDontSee('T41 TEST BANK')->assertDontSee('T41 TEST HOLDER');
});

it('marks time sensitive public lists no store and does not enable script eval on public pages', function () {
    $f = boostFixture();
    t41Boost($f, $f['job'], 10);
    foreach (['/viec-lam', '/cong-ty/'.$f['job']->company_id] as $url) {
        $response = $this->get($url)->assertOk();
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        expect($response->headers->get('Content-Security-Policy'))->not->toContain('unsafe-eval');
    }
});

it('keeps ranking on the issued snapshot when the catalog priority changes or stops selling', function () {
    $f = boostFixture();
    $winner = t41Job($f, 'Gói đã cấp ưu tiên cao');
    $old = t41Boost($f, $f['job'], 10);
    t41Boost($f, $winner, 20);
    Plan::findOrFail($old->plan_id)->update(['priority' => 1000000, 'is_active' => false]);
    $jobs = $this->get('/viec-lam')->viewData('jobs');
    expect($jobs->pluck('id')->all())->toBe([$winner->id, $f['job']->id]);
    expect($jobs->firstWhere('id', $f['job']->id)->active_boost_priority)->toBe(10);
});

it('ignores an active dated boost whose order is no longer paid', function (string $status) {
    $f = boostFixture();
    $new = t41Job($f, 'Tin thường');
    $boost = t41Boost($f, $f['job'], 100);
    // Simulate inconsistent legacy/operator data without weakening the write guard.
    DB::table('orders')->where('id', $boost->order_id)->update(['status' => $status]);
    $response = $this->get('/viec-lam')->assertDontSee('class="featured-tag"', false);
    expect($response->viewData('jobs')->pluck('id')->all())->toBe([$new->id, $f['job']->id]);
})->with(['pending', 'cancelled']);
