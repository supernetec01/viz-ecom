<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final class ApplicationRestriction
{
    /** Sole source for violation flag reads. Ordinary soft deletes remain in their existing scopes. */
    /** @phpstan-impure */
    public function blocked(int $companyId, int $jobId): bool
    {
        return $this->companyBlocked($companyId) || $this->jobRemoved($jobId);
    }

    /** @phpstan-impure */
    public function companyBlocked(int $companyId): bool
    {
        return DB::table('companies')->where('id', $companyId)->whereNotNull('violation_locked_at')->exists();
    }

    /** @phpstan-impure */
    public function jobRemoved(int $jobId): bool
    {
        return DB::table('jobs')->where('id', $jobId)->whereNotNull('moderation_removed_at')->exists();
    }

    /** @phpstan-impure */
    public function requiresReview(int $jobId): bool
    {
        return DB::table('jobs')->where('id', $jobId)->where('moderation_requires_review', true)->exists();
    }

    /** @phpstan-impure */
    public function accountBlocked(int $userId): bool
    {
        return DB::table('company_user')->where('user_id', $userId)->whereIn('company_id', DB::table('companies')->select('id')->whereNotNull('violation_locked_at'))->exists();
    }

    /** @phpstan-impure */
    public function suspendedByModeration(int $userId): bool
    {
        return DB::table('users')->where('id', $userId)->where('moderation_suspended', true)->exists();
    }

    /** @template T of \Illuminate\Database\Eloquent\Model
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public function jobs(Builder $query): Builder
    {
        return $query->whereIn('jobs.id', $this->jobIds());
    }

    public function jobIds(): QueryBuilder
    {
        return DB::table('jobs')->select('jobs.id')->whereNull('jobs.moderation_removed_at')->whereNotIn('jobs.company_id',
            DB::table('companies')->select('id')->whereNotNull('violation_locked_at'));
    }

    /** @template T of \Illuminate\Database\Eloquent\Model
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public function companies(Builder $query): Builder
    {
        return $query->whereNull('companies.violation_locked_at');
    }
}
