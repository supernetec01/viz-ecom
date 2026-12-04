<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Jobs\SendGrantReminder;
use App\Models\AccessGrant;
use App\Models\Company;
use App\Support\ApplicationRestriction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class GrantReminders
{
    /** @return Builder<AccessGrant> */
    public function due(): Builder
    {
        return AccessGrant::query()->effective()->whereIn('access_grants.job_id', app(ApplicationRestriction::class)->jobIds())->whereHas('company')->whereHas('job')->where('ends_at', '<=', now('UTC')->addDays(3)->format('Y-m-d H:i:s.uP'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('access_grants as later')
                ->whereColumn('later.company_id', 'access_grants.company_id')->whereColumn('later.job_id', 'access_grants.job_id')
                ->where('later.status', '<>', 'revoked')->where(fn ($tail) => $tail->whereColumn('later.ends_at', '>', 'access_grants.ends_at')
                ->orWhere(fn ($tie) => $tie->whereColumn('later.ends_at', 'access_grants.ends_at')->whereColumn('later.id', '>', 'access_grants.id'))));
    }

    public function run(bool $force, int $limit): array
    {
        $grants = $this->due()->whereExists(fn ($q) => $this->pendingRecipients($q->selectRaw('1')->from('company_user')
            ->join('users', 'users.id', '=', 'company_user.user_id')->whereColumn('company_user.company_id', 'access_grants.company_id')))
            ->orderBy('ends_at')->orderBy('id')->limit($limit)->get(['access_grants.id', 'access_grants.company_id', 'access_grants.job_id']);
        $count = 0;
        foreach ($grants as $grant) {
            $company = Company::find($grant->company_id);
            if (! $company) {
                continue;
            }
            $recipients = $this->pendingRecipients($company->employers()->getQuery()->toBase(), $grant->id)->limit($limit - $count)->pluck('users.id');
            foreach ($recipients as $userId) {
                $key = ['grant_id' => $grant->id, 'user_id' => $userId, 'kind' => 'expires_soon'];
                if (! $force) {
                    $count++;

                    continue;
                }
                DB::table('grant_reminders')->insertOrIgnore($key + ['job_id' => $grant->job_id, 'company_id' => $grant->company_id, 'created_at' => now(), 'updated_at' => now()]);
                $receipt = DB::table('grant_reminders')->where($key)->where('email_status', 'pending')->where('attempts', '<', 3)
                    ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))->first(['id']);
                if ($receipt) {
                    app(ApplicationSummaryQueue::class)->push(new SendGrantReminder($receipt->id));
                    $count++;
                }
            }
            if ($count >= $limit) {
                break;
            }
        }

        return ['grants' => $grants->count(), 'recipients' => $count, 'dry_run' => ! $force];
    }

    private function pendingRecipients(QueryBuilder $query, ?int $grantId = null): QueryBuilder
    {
        return $query->where('users.role', Role::Employer->value)->where('users.status', UserStatus::Active->value)
            ->whereNotExists(function ($receipt) use ($grantId): void {
                $receipt->selectRaw('1')->from('grant_reminders')->whereColumn('grant_reminders.user_id', 'users.id')->where('kind', 'expires_soon');
                $grantId === null ? $receipt->whereColumn('grant_reminders.grant_id', 'access_grants.id') : $receipt->where('grant_id', $grantId);
                $receipt->where(fn ($done) => $done->where('email_status', '<>', 'pending')->orWhere('attempts', '>=', 3)->orWhere('next_attempt_at', '>', now()));
            });
    }
}
