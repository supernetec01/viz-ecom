<?php

namespace App\Policies;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AccessGrant;
use App\Models\Application;
use App\Models\CandidateFile;
use App\Models\Job;
use App\Models\User;
use App\Services\RequestApplicationAccess;
use App\Support\ApplicationRestriction;
use App\Support\ApplicationRetention;
use App\Support\FileReadiness;
use App\Support\LegalDeletionInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ApplicationPolicy
{
    /** Anonymous aggregates only, including soft-deleted/retention-pending rows; no identity projection. */
    public function statistics(User $actor, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        Gate::forUser($actor)->authorize('viewAdminStatistics');
        $source = app(ApplicationRetention::class)->sourceSql();
        $live = DB::table('applications')->where('submitted_at', '>=', $from->utc())->where('submitted_at', '<', $until->utc())
            ->selectRaw("date_trunc('month', submitted_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date AS month, status, {$source} AS source_group, count(*)::bigint AS total")
            ->groupByRaw('1,2,3');
        $archived = DB::table('application_statistics')->where('submitted_month', '>=', $from->toDateString())->where('submitted_month', '<', $until->toDateString())
            ->selectRaw('submitted_month AS month, status, source_group, total');

        // One SQL statement: one MVCC snapshot even while T42 atomically moves records.
        return DB::query()->fromSub($live->unionAll($archived), 'buckets')
            ->selectRaw('month, status, source_group, sum(total)::text AS total')->groupBy('month', 'status', 'source_group')->get();
    }

    public function viewAny(?User $actor): bool
    {
        return $this->activeActor($actor)?->role === Role::Employer;
    }

    /** Aggregate only; never project applicant identity or file columns to the dashboard. */
    public function employerDashboardCounts(User $actor, array $jobIds): array
    {
        Gate::forUser($actor)->authorize('viewEmployerDashboard');
        $query = $this->scopedApplications($this->activeActor($actor))->where('applications.status', 'new')
            ->whereIn('applications.job_id', app(RequestApplicationAccess::class)->jobs($actor)->select('jobs.id'));

        return ['total' => (clone $query)->count(), 'by_job' => (clone $query)->whereIn('applications.job_id', $jobIds)
            ->selectRaw('applications.job_id, count(*)::bigint AS total')->groupBy('applications.job_id')->pluck('total', 'job_id')->all()];
    }

    public function manageLegalDeletions(?User $actor): bool
    {
        return $this->activeActor($actor)?->role === Role::Admin;
    }

    private function summaryNameExpression(): string
    {
        return "replace(application_summary_name(applications.full_name), '[contact]', ?)";
    }

    /** @return Builder<Application> */
    public function employerSummaryQuery(User $actor): Builder
    {
        $current = $this->activeActor($actor);
        abort_unless($current && $current->role === Role::Employer, 403);

        return $this->scopedApplications($current)->join('jobs', 'jobs.id', '=', 'applications.job_id')
            ->select(['applications.id', 'applications.job_id', 'applications.submitted_at', 'jobs.title as job_title'])
            ->selectRaw($this->summaryNameExpression().' AS full_name', [__('applications.contact_hidden')]);
    }

    public function employerSummaryJobs(User $actor): array
    {
        return $this->employerSummaryQuery($actor)->reorder()->select(['jobs.id', 'jobs.title'])->distinct()->orderBy('jobs.title')
            ->get()->pluck('title', 'id')->all();
    }

    /** @param Builder<Application> $query @return Builder<Application> */
    public function searchSummaries(Builder $query, string $search): Builder
    {
        Validator::make(['search' => $search], ['search' => ['string', 'max:200', 'regex:/\A[^\x00-\x1F\x7F]*\z/u']], attributes: ['search' => __('applications.summary_search')])->validate();
        $pattern = '%'.addcslashes($search, '\\%_').'%';

        return $query->where(fn (Builder $where) => $where->whereRaw($this->summaryNameExpression().' ILIKE ?', [__('applications.contact_hidden'), $pattern])
            ->orWhere('jobs.title', 'ilike', $pattern));
    }

    /** @param Builder<Application> $query @return Builder<Application> */
    public function filterSummaryJob(Builder $query, mixed $jobId): Builder
    {
        Validator::make(['job' => $jobId], ['job' => ['nullable', 'integer', 'min:1']], attributes: ['job' => __('applications.summary_job')])->validate();

        return $jobId === null || $jobId === '' ? $query : $query->where('applications.job_id', $jobId);
    }

    /** @param Builder<Application> $query @return Builder<Application> */
    public function filterSummaryDates(Builder $query, array $dates): Builder
    {
        Validator::make($dates, ['from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d', ...(! empty($dates['from']) ? ['after_or_equal:from'] : [])]],
            attributes: ['from' => __('applications.summary_from'), 'until' => __('applications.summary_until')])->validate();
        $zone = config('app.display_timezone');
        if (! empty($dates['from'])) {
            $query->where('applications.submitted_at', '>=', CarbonImmutable::createFromFormat('!Y-m-d', $dates['from'], $zone)->utc());
        }
        if (! empty($dates['until'])) {
            $query->where('applications.submitted_at', '<', CarbonImmutable::createFromFormat('!Y-m-d', $dates['until'], $zone)->addDay()->utc());
        }

        return $query;
    }

    public function viewSummary(?User $actor, string $id): bool
    {
        return $this->context($this->activeActor($actor), $id) !== null;
    }

    public function viewDetails(?User $actor, string $id): bool
    {
        $current = $this->activeActor($actor);
        $application = $this->context($current, $id);
        if (! $current || ! $application) {
            return false;
        }

        if ($current->role !== Role::Admin && app(ApplicationRestriction::class)->blocked($application->company_id, $application->job_id)) {
            return false;
        }

        return $current->role !== Role::Employer || AccessGrant::query()->effective()
            ->where('company_id', $application->company_id)->where('job_id', $application->job_id)->exists();
    }

    public function download(?User $actor, string $id, int $fileId): bool
    {
        if ($fileId < 1 || ! $this->viewDetails($actor, $id)) {
            return false;
        }
        $attached = Application::query()->whereKey($id)->where(fn (Builder $query) => $query
            ->where('cv_file_id', $fileId)->orWhere('portfolio_file_id', $fileId))->exists();
        if (! $attached) {
            return false;
        }
        $file = CandidateFile::query()->whereKey($fileId)->first(['id', 'scan_status', 'preview_status']);

        return $file && FileReadiness::for($file)['can_download'];
    }

    public function detailRecord(User $actor, string $id, bool $lock = false): Application
    {
        abort_unless($this->viewDetails($actor, $id), 403);
        $query = $this->scopedApplications($this->activeActor($actor))->whereKey($id);
        if ($lock) {
            $query->lockForUpdate();
        }
        $record = $query->first(['id', 'company_id', 'job_id', 'full_name', 'phone_normalized', 'email', 'portfolio_url',
            'status', 'internal_notes', 'submitted_at', 'edit_version', 'note_updated_by', 'note_updated_role', 'note_updated_at']);
        abort_unless($record !== null, 403);
        Gate::forUser($actor)->authorize('viewDetails', [Application::class, $id]);

        return $record;
    }

    public function fileRecord(User $actor, string $id, int $fileId, bool $inline): CandidateFile
    {
        abort_unless($this->download($actor, $id, $fileId), 403);
        $context = $this->context($this->activeActor($actor), $id);
        abort_unless($context !== null, 403);
        $file = CandidateFile::query()->find($fileId);
        abort_unless($file !== null, 403);
        abort_unless(FileReadiness::for($file)[$inline ? 'can_view' : 'can_download'], 403);
        $prefix = '(?:cv|portfolio)/'.$context->company_id.'/'.$context->job_id.'/'.$id.'/';
        abort_unless(preg_match('~\A'.$prefix.'[a-f0-9-]{36}\.(?:docx|pdf|jpg|png)\z~D', $file->path) === 1, 403);
        $file->setAttribute('application_company_id', $context->company_id);

        return $file;
    }

    public function fileStates(User $actor, string $id): array
    {
        abort_unless($this->viewDetails($actor, $id), 403);
        $record = Application::query()->whereKey($id)->first(['id', 'cv_file_id', 'portfolio_file_id']);
        abort_unless($record !== null, 403);
        $states = [];
        foreach (['cv' => $record->cv_file_id, 'portfolio_file' => $record->portfolio_file_id] as $label => $fileId) {
            if ($fileId === null) {
                continue;
            }
            $file = CandidateFile::query()->find($fileId, ['id', 'mime_type', 'scan_status', 'preview_status']);
            if ($file) {
                $states[] = ['id' => $file->id, 'label' => __('applications.fields.'.$label), 'mime' => $file->mime_type] + FileReadiness::for($file);
            }
        }
        Gate::forUser($actor)->authorize('viewDetails', [Application::class, $id]);

        return $states;
    }

    public function saveDetailRecord(User $actor, string $id, array $values): void
    {
        $this->detailRecord($actor, $id, true)->forceFill($values)->save();
    }

    private function activeActor(?User $actor): ?User
    {
        return $actor ? User::query()->whereKey($actor->getKey())->where('status', UserStatus::Active->value)
            ->first(['id', 'role', 'status']) : null;
    }

    private function context(?User $actor, string $id): ?Application
    {
        if (! $actor || ! preg_match('/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/D', $id)) {
            return null;
        }

        return $this->scopedApplications($actor)->whereKey($id)->first(['applications.id', 'applications.company_id', 'applications.job_id']);
    }

    /** @return Builder<Application> */
    private function scopedApplications(User $current): Builder
    {
        $query = app(ApplicationRetention::class)->retained(Application::query())->whereHas('company');
        if ($current->role !== Role::Admin) {
            $query->whereIn('applications.job_id', app(ApplicationRestriction::class)->jobIds());
        }

        return match ($current->role) {
            Role::Admin => $query,
            Role::Staff => $query->whereIn('applications.company_id', $current->assignedCompanies()->select('companies.id')),
            Role::Employer => $query->whereIn('applications.company_id', $current->companies()->select('companies.id')),
        };
    }

    public function fileApplicationIds(User $actor, int $fileId): array
    {
        Gate::forUser($actor)->authorize('viewAny', CandidateFile::class);

        return app(ApplicationRetention::class)->retained(Application::query())->whereNull('deleted_at')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('companies')->whereColumn('companies.id', 'applications.company_id')->whereNull('companies.deleted_at'))
            ->where(fn ($query) => $query->where('cv_file_id', $fileId)->orWhere('portfolio_file_id', $fileId))->pluck('id')->all();
    }

    /**
     * Server maintenance only: no identity columns are selected.
     *
     * @return Builder<Application>
     */
    public function retentionDue(): Builder
    {
        abort_unless(app()->runningInConsole(), 403);

        return app(ApplicationRetention::class)->due(Application::withTrashed())->select(['id', 'company_id', 'job_id', 'submitted_at', 'source', 'status', 'cv_file_id', 'portfolio_file_id', 'retention_pending_at']);
    }

    public function legalDeletionPreview(?User $actor, string $id): ?object
    {
        Gate::forUser($actor)->authorize('manageLegalDeletions', Application::class);
        abort_unless(LegalDeletionInput::id($id) !== null, 422);

        return DB::table('applications')->join('jobs', 'jobs.id', '=', 'applications.job_id')->join('companies', 'companies.id', '=', 'applications.company_id')
            ->where('applications.id', $id)->first(['jobs.title as job_title', 'companies.name as company_name', 'applications.submitted_at']);
    }

    public function lockForLegalDeletion(User $actor, string $id): ?Application
    {
        Gate::forUser($actor)->authorize('manageLegalDeletions', Application::class);

        return Application::withTrashed()->whereKey($id)->lockForUpdate()->first(['id', 'retention_pending_at']);
    }

    public function markLegalDeletionPending(User $actor, string $id): void
    {
        abort_unless($this->lockForLegalDeletion($actor, $id) !== null, 403);
        Application::withTrashed()->whereKey($id)->update(['retention_pending_at' => now('UTC')]);
    }

    /** @return Builder<Application> */
    public function legalDeletionData(string $requestId): Builder
    {
        abort_unless(app()->runningInConsole(), 403);

        return Application::withTrashed()->whereNotNull('retention_pending_at')
            ->whereIn('id', DB::table('legal_deletion_requests')->where('id', $requestId)->where('status', 'processing')->select('application_id'))
            ->select(['id', 'company_id', 'job_id', 'submitted_at', 'source', 'status', 'cv_file_id', 'portfolio_file_id', 'retention_pending_at']);
    }

    public function deleteLegalRecord(string $id, string $requestId): void
    {
        abort_unless($this->legalDeletionData($requestId)->whereKey($id)->exists(), 403);
        DB::table('retention_deletions')->where('application_id', $id)->delete();
        DB::table('legal_deletion_requests')->where('id', $requestId)->where('application_id', $id)->delete();
        Application::withTrashed()->whereKey($id)->forceDelete();
    }

    public function markRetentionPending(string $id): void
    {
        $this->retentionDue()->whereKey($id)->update(['retention_pending_at' => now('UTC')]);
    }

    public function deleteRetainedRecord(string $id): void
    {
        abort_unless($this->retentionDue()->whereKey($id)->whereNotNull('retention_pending_at')->exists(), 403);
        // An outstanding legal request must never extend the independently approved six-month retention.
        DB::table('legal_deletion_requests')->where('application_id', $id)->delete();
        Application::withTrashed()->whereKey($id)->forceDelete();
    }

    public function legalAuditSubject(?string $id): ?string
    {
        if (LegalDeletionInput::id($id) === null) {
            return null;
        }
        if (Application::withTrashed()->whereKey($id)->exists()) {
            return $id;
        }

        return DB::table('audit_logs')->where('subject_type', 'application')->where('subject_id', $id)
            ->whereIn('action', ['application.legal_deletion', 'application.retention_deleted'])->exists() ? $id : null;
    }

    public function sharedFile(int $fileId, string $except): bool
    {
        abort_unless(app()->runningInConsole(), 403);

        return Application::withTrashed()->whereKeyNot($except)->where(fn (Builder $q) => $q->where('cv_file_id', $fileId)->orWhere('portfolio_file_id', $fileId))->exists();
    }

    /**
     * Database state can change while waiting for a file lease.
     *
     * @phpstan-impure
     */
    public function fileInRetention(int $fileId): bool
    {
        return Application::withTrashed()->where(fn (Builder $q) => $q->where('cv_file_id', $fileId)->orWhere('portfolio_file_id', $fileId))
            ->where(fn (Builder $q) => $q->whereNotNull('retention_pending_at')->orWhereRaw('('.ApplicationRetention::DEADLINE_SQL.') <= ?', [now('UTC')->format('Y-m-d H:i:s.uP')]))->exists();
    }

    /** System maintenance only; returns metadata IDs, never candidate identity data. */
    public function unattachedFileMetadataIds(): array
    {
        return DB::table('files')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('applications')
            ->whereColumn('applications.cv_file_id', 'files.id')->orWhereColumn('applications.portfolio_file_id', 'files.id'))
            ->pluck('id')->all();
    }

    // Guest submission; all application reads above are scoped by the current actor.
    public function assertMaySubmit(Job $job, ?string $phone = null): void
    {
        abort_unless($job->canReceiveApplications(), 403);
        if ($phone !== null && DB::table('applications')->where('job_id', $job->id)
            ->where('phone_normalized', $phone)->whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['phone' => __('applications.duplicate')]);
        }
    }
}
