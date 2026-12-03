<?php

namespace App\Services;

use App\Models\Application;
use App\Models\CandidateFile;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use App\Support\ApplicationRetention;
use App\Support\MaintenanceDeletion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class PurgeExpiredApplications
{
    public function __construct(private ApplicationPolicy $policy, private RetentionFiles $files) {}

    public function run(bool $force = false, int $limit = 50, int $maxSeconds = 60): array
    {
        $limit = app(MaintenanceDeletion::class)->limit($limit, $force);
        abort_unless($maxSeconds > 0 && $maxSeconds <= 300, 422);
        $deadline = microtime(true) + $maxSeconds;
        $ids = $this->policy->retentionDue()->whereNotExists(fn ($q) => $q->selectRaw('1')->from('retention_deletions')
            ->whereColumn('retention_deletions.application_id', 'applications.id')->where(fn ($blocked) => $blocked
            ->where('manual_review', true)->orWhere('next_attempt_at', '>', now())))->orderBy('submitted_at')->orderBy('id')->limit($limit)->pluck('id')->all();
        $result = ['dry_run' => ! $force, 'total_due' => $this->policy->retentionDue()->count(), 'selected' => count($ids), 'deleted' => 0, 'failed' => 0, 'skipped' => 0, 'ids' => $ids, 'manual_review' => DB::table('retention_deletions')->where('manual_review', true)->count()];
        if (! $force) {
            return $result;
        }
        foreach ($ids as $id) {
            if (microtime(true) >= $deadline) {
                break;
            }
            if (! $this->claim($id)) {
                $result['skipped']++;

                continue;
            }
            try {
                if ($this->erase($id, null, $deadline)) {
                    $result['deleted']++;
                } else {
                    $result['skipped']++;
                }
            } catch (Throwable $exception) {
                $result['failed']++;
                $known = ['file_busy', 'file_delete_failed', 'unsafe_path', 'storage_unavailable', 'file_shared', 'metadata_missing', 'metadata_changed', 'time_budget'];
                $code = in_array($exception->getMessage(), $known, true) ? $exception->getMessage() : 'deletion_failed';
                $this->failed($id, $code);
            }
        }

        $result['remaining'] = $this->policy->retentionDue()->count();
        $result['manual_review'] = DB::table('retention_deletions')->where('manual_review', true)->count();

        return $result;
    }

    /** One physical erasure path for both T42 retention and approved T46 requests. */
    public function erase(string $id, ?string $legalRequest = null, ?float $deadline = null): bool
    {
        abort_unless(app()->runningInConsole(), 403);
        $deadline ??= microtime(true) + 60;
        $context = $this->deletionScope($legalRequest)->whereKey($id)->first();
        if (! $context) {
            return false;
        }
        $fileIds = $this->fileIds($context);
        $leases = [];
        try {
            foreach (CandidateFile::query()->whereIn('id', $fileIds)->orderBy('id')->get(['id', 'path']) as $file) {
                $lease = CandidateFileLease::acquire('candidate:'.$file->path, false);
                if (! $lease) {
                    throw new RuntimeException('file_busy');
                }
                $leases[] = $lease;
            }

            return DB::transaction(function () use ($id, $fileIds, &$leases, $deadline, $legalRequest): bool {
                $remaining = max(1, (int) ceil(($deadline - microtime(true)) * 1000));
                DB::select("SELECT set_config('statement_timeout', ?, true), set_config('lock_timeout', '1000ms', true)", [$remaining.'ms']);
                $actor = $legal = null;
                if ($legalRequest !== null) {
                    $legal = DB::table('legal_deletion_requests')->where('id', $legalRequest)->first();
                    $actor = $legal ? User::whereKey($legal->actor_id)->sharedLock()->first() : null;
                    if (! $actor || ! $this->policy->manageLegalDeletions($actor)) {
                        throw new RuntimeException('legal_actor_unavailable');
                    }
                }
                $application = $this->deletionScope($legalRequest)->whereKey($id)->lockForUpdate()->first();
                if (! $application) {
                    return false;
                }
                if ($legalRequest !== null) {
                    $legal = DB::table('legal_deletion_requests')->where('id', $legalRequest)->lockForUpdate()->first();
                    if (! $legal || $legal->status !== 'processing' || $legal->actor_id !== $actor->id) {
                        throw new RuntimeException('legal_actor_unavailable');
                    }
                }
                $freshIds = $this->fileIds($application);
                if ($freshIds !== $fileIds) {
                    throw new RuntimeException('metadata_changed');
                }
                $metadata = CandidateFile::query()->whereIn('id', $fileIds)->orderBy('id')->lockForUpdate()->get(['id', 'path', 'preview_path']);
                if ($metadata->count() !== count($fileIds)) {
                    throw new RuntimeException('metadata_missing');
                }
                $paths = $this->files->applicationPaths($application);
                foreach ($metadata as $file) {
                    if ($this->policy->sharedFile($file->id, $id)) {
                        throw new RuntimeException('file_shared');
                    }
                    $paths += $this->files->paths($application, $file);
                }
                foreach ($paths as $relative => $absolute) {
                    if (microtime(true) >= $deadline) {
                        throw new RuntimeException('time_budget');
                    }
                    // Original paths are already held, flock is not reentrant across handles.
                    $original = $metadata->contains(fn (CandidateFile $file) => $file->path === $relative);
                    if (! $original) {
                        $lease = CandidateFileLease::acquire('candidate:'.$relative, false);
                        if (! $lease) {
                            throw new RuntimeException('file_busy');
                        }
                        $leases[] = $lease;
                    }
                    if (DB::table('files')->whereNotIn('id', $fileIds)->where(fn ($q) => $q->where('path', $relative)->orWhere('preview_path', $relative))->exists()) {
                        throw new RuntimeException('file_shared');
                    }
                    $this->files->delete($relative);
                }
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('time_budget');
                }
                if ($this->files->applicationPaths($application) !== []) {
                    throw new RuntimeException('metadata_changed');
                }
                $bucket = ['submitted_month' => CarbonImmutable::parse($application->submitted_at)->setTimezone('Asia/Ho_Chi_Minh')->startOfMonth()->toDateString(),
                    'company_id' => $application->company_id, 'job_id' => $application->job_id, 'status' => $application->status,
                    'source_group' => app(ApplicationRetention::class)->source($application->source)];
                DB::table('application_statistics')->insertOrIgnore($bucket + ['total' => 0]);
                DB::table('application_statistics')->where($bucket)->increment('total');
                if ($legalRequest === null) {
                    app(RecordAudit::class)->retentionDeleted($id, $application->company_id);
                } else {
                    app(RecordAudit::class)->legalDeletion($actor, $id, $legal->basis, $legal->external_ticket, 'completed');
                }
                DB::table('retention_deletions')->where('application_id', $id)->delete();
                if ($legalRequest === null) {
                    $this->policy->deleteRetainedRecord($id);
                } else {
                    $this->policy->deleteLegalRecord($id, $legalRequest);
                }
                DB::table('files')->whereIn('id', $fileIds)->delete();

                return true;
            }, 3);
        } finally {
            foreach ($leases as $lease) {
                $lease->release();
            }
        }
    }

    /** @return Builder<Application> */
    private function deletionScope(?string $legalRequest): Builder
    {
        return $legalRequest === null ? $this->policy->retentionDue() : $this->policy->legalDeletionData($legalRequest);
    }

    private function fileIds(Application $application): array
    {
        $ids = array_filter([$application->cv_file_id, $application->portfolio_file_id]);
        $scoped = CandidateFile::query()->where(function ($query) use ($application): void {
            foreach ($this->files->prefixes($application) as $prefix) {
                $query->orWhere('path', 'like', $prefix.'%');
            }
        })->limit(1001)->pluck('id')->all();
        if (count($scoped) > 1000) {
            throw new RuntimeException('metadata_changed');
        }
        $ids = array_values(array_unique(array_merge($ids, $scoped)));
        sort($ids);

        return $ids;
    }

    private function claim(string $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            DB::select("SELECT set_config('statement_timeout', '5000ms', true), set_config('lock_timeout', '1000ms', true)");
            $record = $this->policy->retentionDue()->whereKey($id)->lockForUpdate()->first();
            if (! $record) {
                return false;
            }
            DB::table('retention_deletions')->insertOrIgnore(['application_id' => $id, 'attempts' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('retention_deletions')->where('application_id', $id)->lockForUpdate()->first();
            if ($row->manual_review || ($row->next_attempt_at && CarbonImmutable::parse($row->next_attempt_at)->isFuture())) {
                return false;
            }
            if ($row->attempts >= 3) {
                $this->failed($id, 'worker_interrupted');

                return false;
            }
            $this->policy->markRetentionPending($id);
            DB::table('retention_deletions')->where('application_id', $id)->update(['attempts' => $row->attempts + 1,
                'next_attempt_at' => now()->addMinutes(10), 'updated_at' => now()]);

            return true;
        });
    }

    private function failed(string $id, string $code): void
    {
        DB::transaction(function () use ($id, $code): void {
            DB::select("SELECT set_config('statement_timeout', '5000ms', true), set_config('lock_timeout', '1000ms', true)");
            $row = DB::table('retention_deletions')->where('application_id', $id)->lockForUpdate()->first();
            if (! $row) {
                return;
            }
            $manual = $row->attempts >= 3 || in_array($code, ['unsafe_path', 'file_shared', 'metadata_missing'], true);
            DB::table('retention_deletions')->where('application_id', $id)->update(['manual_review' => $manual, 'error_code' => $code,
                'next_attempt_at' => $manual ? null : now()->addSeconds($row->attempts === 1 ? 60 : 300), 'updated_at' => now()]);
            if (! $row->alerted_at) {
                app(MaintenanceAlerts::class)->retention();
                DB::table('retention_deletions')->where('application_id', $id)->update(['alerted_at' => now()]);
            }
        });
    }
}
