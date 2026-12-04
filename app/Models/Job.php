<?php

namespace App\Models;

use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Services\ContentScanner;
use App\Support\ApplicationRestriction;
use App\Support\JobData;
use App\Support\JobHtml;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property JobStatus $status
 * @property EmploymentType $employment_type
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $content_scanned_at
 * @property int|null $active_boost_priority
 * @property array $content_scan_reasons
 */
#[Fillable(['company_id', 'category_id', 'location_id', 'ward_name', 'work_address', 'title', 'description', 'requirements', 'benefits', 'salary_min', 'salary_max', 'negotiable', 'cv_required', 'experience_years', 'vacancies', 'employment_type', 'expires_at'])]
#[Hidden(['content_scan_reasons', 'content_scanned_at', 'latestReview', 'search_text'])]
class Job extends Model
{
    use SoftDeletes;

    protected $attributes = ['status' => 'draft', 'negotiable' => false, 'cv_required' => false, 'experience_years' => 0, 'vacancies' => 1, 'employment_type' => 'full_time'];

    protected function casts(): array
    {
        return ['active_boost_priority' => 'integer', 'status' => JobStatus::class, 'employment_type' => EmploymentType::class, 'negotiable' => 'boolean', 'cv_required' => 'boolean', 'salary_min' => 'integer', 'salary_max' => 'integer', 'published_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'content_scan_reasons' => 'array', 'content_scanned_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $job): void {
            if ($job->exists && DB::table('jobs')->where('id', $job->getKey())->lockForUpdate()->value('status') !== $job->getRawOriginal('status')) {
                throw ValidationException::withMessages(['status' => __('ui.jobs.stale_state')]);
            }
            foreach (['description', 'requirements', 'benefits'] as $field) {
                if ($job->isDirty($field)) {
                    Validator::make([$field => $job->{$field}], [$field => ['required', 'string', 'max:50000']])->validate();
                    $job->{$field} = JobHtml::clean((string) $job->{$field});
                }
            }
            $originalStatus = $job->getRawOriginal('status');
            $contentChanged = $job->isDirty(['company_id', 'category_id', 'location_id', 'ward_name', 'work_address', 'title', 'description', 'requirements', 'benefits', 'salary_min', 'salary_max', 'negotiable', 'cv_required', 'experience_years', 'vacancies', 'employment_type']);
            $datesChanged = in_array($originalStatus, ['published', 'paused'], true) && $job->isDirty(['published_at', 'expires_at']);
            if ($job->exists && $originalStatus !== JobStatus::Draft->value && ($contentChanged || $datesChanged)) {
                throw ValidationException::withMessages(['status' => __('ui.jobs.edit_draft_only')]);
            }
            $validated = JobData::validate($job->getAttributes(), ! $job->exists || $originalStatus === JobStatus::Draft->value);
            if (! $job->exists || ($job->isDirty('status') && in_array($job->status, [JobStatus::Pending, JobStatus::Published], true))) {
                $company = Company::whereKey($job->company_id)->sharedLock()->first(['id', 'verified_at', 'verified_by']);
                if (! $company || ! $company->isVerified()) {
                    throw ValidationException::withMessages(['company_id' => __('validation.exists', ['attribute' => __('ui.jobs.company')])]);
                }
                if (app(ApplicationRestriction::class)->companyBlocked($job->company_id) || ($job->exists && app(ApplicationRestriction::class)->jobRemoved($job->id))) {
                    throw ValidationException::withMessages(['status' => __('reports.blocked')]);
                }
            }
            $job->fill(array_intersect_key($validated, array_flip(['ward_name', 'work_address'])));
            $previous = $job->exists ? JobStatus::from($job->getRawOriginal('status')) : JobStatus::Draft;
            if ((! $job->exists && $job->status !== JobStatus::Draft) || ($job->exists && $job->isDirty('status') && ! $previous->canTransitionTo($job->status))) {
                throw ValidationException::withMessages(['status' => __('ui.jobs.invalid_transition')]);
            }
            if ($job->isDirty(ContentScanner::FIELDS) || ($job->isDirty('status') && $job->status === JobStatus::Draft)) {
                $job->content_scan_reasons = [];
                $job->content_scanned_at = null;
            }
            if ($job->exists && $previous === JobStatus::Draft && $job->isDirty('status') && in_array($job->status, [JobStatus::Pending, JobStatus::Published], true)) {
                $result = app(ContentScanner::class)->scan(array_intersect_key($job->getAttributes(), array_flip(ContentScanner::FIELDS)));
                $job->content_scan_reasons = $result->findings;
                $job->content_scanned_at = CarbonImmutable::now();
                if ($result->requiresReview() || app(ApplicationRestriction::class)->requiresReview($job->id)) {
                    $job->status = JobStatus::Pending;
                    $job->published_at = null;
                }
            }
            if ($job->exists && $job->isDirty('status') && $job->status === JobStatus::Draft) {
                $job->published_at = null;
                $job->expires_at = null;
            }
            if ($job->status === JobStatus::Published) {
                $job->published_at ??= CarbonImmutable::now();
                if (! $job->expires_at || $job->expires_at->lte($job->published_at) || ($job->isDirty('status') && $job->expires_at->isPast())) {
                    throw ValidationException::withMessages(['expires_at' => __('ui.jobs.invalid_expiry')]);
                }
            }
            if (! $job->exists) {
                $base = Str::limit(Str::slug($job->title), 175, '') ?: 'viec-lam';
                // Serialize equal titles until insertion commits, so concurrent drafts get suffixes too.
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['job-slug:'.$base]);
                $slug = $base;
                for ($suffix = 2; static::withTrashed()->where('slug', $slug)->exists(); $suffix++) {
                    $slug = $base.'-'.$suffix;
                }
                $job->slug = $slug;
            }
        });
    }

    public function save(array $options = []): bool
    {
        return DB::transaction(fn (): bool => parent::save($options));
    }

    public function transitionTo(JobStatus $status): void
    {
        $this->status = $status;
        $this->save();
    }

    public function workplaceAddress(): ?string
    {
        if (blank($this->ward_name) || blank($this->work_address)) {
            return null;
        }

        return implode(', ', [$this->work_address, $this->ward_name, $this->location->name]);
    }

    public function canReceiveApplications(): bool
    {
        $now = CarbonImmutable::now();

        return ! $this->trashed() && $this->status === JobStatus::Published
            && $this->published_at !== null && $this->published_at->lte($now)
            && $this->expires_at !== null && $this->expires_at->gt($now)
            && (! $this->exists || ! app(ApplicationRestriction::class)->blocked($this->company_id, $this->id));
    }

    /** @return HasOne<JobReview, $this> */
    public function latestReview(): HasOne
    {
        return $this->hasOne(JobReview::class)->latestOfMany();
    }

    /** @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $actor = $user->fresh();
        if (! $actor || $actor->status !== UserStatus::Active || $actor->role === Role::Employer) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('company_id', Company::visibleTo($actor)->select('companies.id'));
    }

    /** @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->publiclyViewable()->where('status', JobStatus::Published)->where('expires_at', '>', CarbonImmutable::now());
    }

    /** @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopePubliclyViewable(Builder $query): Builder
    {
        // T43 adds its removal flag here, shared by detail, list, and future submission lookup.
        // Historical pages must have actually been published, even when their state is now closed/expired.
        return app(ApplicationRestriction::class)->jobs($query)->whereIn('status', [JobStatus::Published, JobStatus::Paused, JobStatus::Expired, JobStatus::Closed])
            ->where('published_at', '<=', CarbonImmutable::now())
            ->whereHas('company', fn (Builder $company) => $company->whereNotNull('verified_at')->whereNotNull('verified_by'));
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<JobCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
