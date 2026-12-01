<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Job;
use App\Models\JobReport;
use App\Models\User;
use App\Support\ApplicationRestriction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReportModeration
{
    public const REASONS = ['security', 'fraud', 'inaccurate', 'inappropriate', 'corrected', 'verified', 'unsubstantiated', 'duplicate', 'administrative', 'company_request', 'payment_review', 'other'];

    public function authorize(User $actor): void
    {
        Gate::forUser($actor)->authorize('viewAny', JobReport::class);
    }

    public function reason(array $input): string
    {
        return Validator::make($input, ['reason' => ['required', 'string', Rule::in(self::REASONS)]], attributes: ['reason' => __('reports.reason')])->validate()['reason'];
    }

    public function job(User $actor, string $id): Job
    {
        $this->authorize($actor);
        abort_unless(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 403);
        $job = Job::withTrashed()->find($id);
        abort_unless($job !== null, 403);

        return $job;
    }

    public function company(User $actor, string $id): Company
    {
        $this->authorize($actor);
        abort_unless(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 403);
        $company = Company::find($id);
        abort_unless($company !== null, 403);

        return $company;
    }

    public function changeJob(User $actor, string $id, string $action, array $input, Request $request): void
    {
        $job = $this->job($actor, $id);
        $reason = $this->reason($input);
        abort_unless(in_array($action, ['remove', 'restore'], true), 404);
        DB::transaction(function () use ($actor, $job, $action, $reason, $request): void {
            $fresh = User::whereKey($actor->id)->sharedLock()->firstOrFail();
            $this->authorize($fresh);
            $job = Job::withTrashed()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $removed = app(ApplicationRestriction::class)->jobRemoved($job->id);
            if (($action === 'remove') === $removed) {
                return;
            }
            if ($action === 'restore') {
                abort_if(app(ApplicationRestriction::class)->companyBlocked($job->company_id), 409, __('reports.blocked'));
                // A moderation-only override; ordinary state transitions remain unchanged.
                DB::table('jobs')->where('id', $job->id)->update(['moderation_removed_at' => null, 'moderation_requires_review' => true,
                    'status' => 'draft', 'published_at' => null, 'expires_at' => null, 'content_scan_reasons' => '[]', 'content_scanned_at' => null, 'updated_at' => now()]);
            } else {
                DB::table('jobs')->where('id', $job->id)->update(['moderation_removed_at' => now('UTC'), 'updated_at' => now()]);
                DB::table('reports')->where('job_id', $job->id)->where('status', 'pending')->update(['status' => 'removed', 'handled_by' => $actor->id, 'handled_at' => now('UTC')]);
            }
            $event = $action === 'remove' ? 'removed' : 'restored';
            DB::table('job_moderations')->insert(['job_id' => $job->id, 'company_id' => $job->company_id, 'actor_id' => $actor->id, 'action' => $event, 'reason' => $reason, 'created_at' => now('UTC')]);
            app(RecordAudit::class)->moderation($actor, 'job.'.$event, 'job', $job->id, $job->company_id, $reason, $request);
        }, 3);
    }

    public function dismiss(User $actor, string $id, array $input, Request $request): void
    {
        $this->authorize($actor);
        $reason = $this->reason($input);
        DB::transaction(function () use ($actor, $id, $reason, $request): void {
            $fresh = User::whereKey($actor->id)->sharedLock()->firstOrFail();
            $this->authorize($fresh);
            $report = JobReport::whereKey($id)->lockForUpdate()->first();
            abort_unless($report !== null, 403);
            if ($report->status !== 'pending') {
                return;
            }
            $companyId = Job::withTrashed()->whereKey($report->job_id)->value('company_id');
            $report->forceFill(['status' => 'dismissed', 'handled_by' => $actor->id, 'handled_at' => now('UTC')])->save();
            app(RecordAudit::class)->moderation($actor, 'job_report.dismissed', 'job_report', $report->id, $companyId, $reason, $request);
        }, 3);
    }
}
