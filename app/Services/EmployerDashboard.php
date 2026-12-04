<?php

namespace App\Services;

use App\Models\AccessGrant;
use App\Models\Order;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use App\Support\GrantCoverage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

class EmployerDashboard
{
    public function report(User $actor, int $page = 1): array
    {
        Gate::forUser($actor)->authorize('viewEmployerDashboard');
        abort_unless($page > 0 && $page <= 1000000, 422);
        $access = app(RequestApplicationAccess::class);
        $jobs = $access->jobs($actor)->orderByDesc('jobs.id')->paginate(10, page: $page);
        $ids = $jobs->getCollection()->pluck('id')->all();
        $counts = app(ApplicationPolicy::class)->employerDashboardCounts($actor, $ids);
        $at = CarbonImmutable::now('UTC');
        $grants = AccessGrant::query()->eligible()->whereIn('job_id', $ids)->where('ends_at', '>', $at)
            ->whereIn('job_id', $access->jobs($actor)->select('jobs.id'))
            ->orderBy('starts_at')->orderBy('id')->get(['job_id', 'starts_at', 'ends_at'])->groupBy('job_id');
        $pending = Order::query()->where('type', 'access_grant')->where('status', 'pending')->whereIn('job_id', $ids)
            ->whereIn('job_id', $access->jobs($actor)->select('jobs.id'))->pluck('id', 'job_id');
        $rows = $jobs->getCollection()->map(fn ($job): array => [
            'id' => $job->id, 'title' => $job->title, 'company' => $job->getAttribute('company_name'), 'status' => $job->status->value,
            'new_applications' => (int) ($counts['by_job'][$job->id] ?? 0),
            'access' => app(GrantCoverage::class)->for($grants->get($job->id, collect()), $at),
            'pending_order_id' => $pending->get($job->id),
        ])->all();
        Gate::forUser($actor)->authorize('viewEmployerDashboard');

        return ['jobs' => $jobs->total(), 'new_applications' => $counts['total'], 'rows' => $rows,
            'page' => $jobs->currentPage(), 'last_page' => $jobs->lastPage()];
    }
}
