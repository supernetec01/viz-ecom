<?php

namespace App\Services;

use App\Jobs\ProcessLegalDeletion;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use App\Support\LegalDeletionInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class LegalDeletionWorker
{
    public function process(string $id): void
    {
        abort_unless(app()->runningInConsole(), 403);
        if (LegalDeletionInput::id($id) === null) {
            return;
        }
        $lease = Cache::lock('legal-deletion:'.$id, 100);
        if (! $lease->get()) {
            return;
        }
        try {
            $row = $this->claim($id);
            if (! $row) {
                return;
            }
            try {
                if (! app(PurgeExpiredApplications::class)->erase($row->application_id, $id)) {
                    throw new RuntimeException('deletion_missing');
                }
            } catch (Throwable $exception) {
                $known = ['file_busy', 'file_delete_failed', 'unsafe_path', 'storage_unavailable', 'file_shared', 'metadata_missing', 'metadata_changed', 'time_budget', 'legal_actor_unavailable'];
                $this->failure($id, in_array($exception->getMessage(), $known, true) ? $exception->getMessage() : 'deletion_failed');
            }
        } finally {
            $lease->release();
        }
    }

    private function claim(string $id): ?object
    {
        return DB::transaction(function () use ($id): ?object {
            $initial = DB::table('legal_deletion_requests')->where('id', $id)->first(['actor_id']);
            if (! $initial) {
                return null;
            }
            $actor = User::whereKey($initial->actor_id)->sharedLock()->first();
            $row = DB::table('legal_deletion_requests')->where('id', $id)->lockForUpdate()->first();
            if (! $row || $row->actor_id !== $initial->actor_id || ! in_array($row->status, ['pending', 'processing'], true)
                || ($row->next_attempt_at && CarbonImmutable::parse($row->next_attempt_at)->isFuture())) {
                return null;
            }
            if (! $actor || ! app(ApplicationPolicy::class)->manageLegalDeletions($actor) || ! app(LegalDeletionRequests::class)->enabled()) {
                $this->hold($row, $actor, 'awaiting_admin', 'authorization_required');

                return null;
            }
            if ($row->attempts >= 3) {
                $this->hold($row, $actor, 'failed', 'worker_interrupted');

                return null;
            }
            $at = CarbonImmutable::now('Asia/Ho_Chi_Minh');
            $day = $at->toDateString();
            DB::table('legal_deletion_limits')->insertOrIgnore(['actor_id' => $actor->id, 'day' => $day, 'accepted' => 0, 'executed' => 0]);
            $daily = DB::table('legal_deletion_limits')->where('actor_id', $actor->id)->where('day', $day)->lockForUpdate()->first();
            $limit = config('legal-deletion.daily_limit');
            if (! is_int($limit) || $limit < 1 || $limit > 1000) {
                $this->hold($row, $actor, 'awaiting_admin', 'configuration_required');

                return null;
            }
            if ($row->execution_day !== $day && $daily->executed >= $limit) {
                $next = $at->addDay()->startOfDay()->utc();
                DB::table('legal_deletion_requests')->where('id', $id)->update(['status' => 'pending', 'error_code' => 'daily_limit', 'next_attempt_at' => $next, 'dispatched_at' => now('UTC'), 'updated_at' => now('UTC')]);
                app(RecordAudit::class)->legalDeletion($actor, $row->application_id, $row->basis, $row->external_ticket, 'rejected_limit');
                if (! $daily->alerted_at) {
                    app(LegalDeletionAlerts::class)->send('limit', $actor->id);
                    DB::table('legal_deletion_limits')->where('actor_id', $actor->id)->where('day', $day)->update(['alerted_at' => now('UTC')]);
                }
                ProcessLegalDeletion::dispatch($id)->delay($next);

                return null;
            }
            if ($row->execution_day !== $day) {
                DB::table('legal_deletion_limits')->where('actor_id', $actor->id)->where('day', $day)->increment('executed');
            }
            DB::table('legal_deletion_requests')->where('id', $id)->update(['status' => 'processing', 'attempts' => $row->attempts + 1,
                'execution_day' => $day, 'next_attempt_at' => now('UTC')->addMinutes(10), 'error_code' => null, 'updated_at' => now('UTC')]);

            return $row;
        }, 3);
    }

    private function hold(object $row, ?User $actor, string $status, string $code): void
    {
        DB::table('legal_deletion_requests')->where('id', $row->id)->update(['status' => $status, 'error_code' => $code, 'next_attempt_at' => null, 'updated_at' => now('UTC')]);
        app(RecordAudit::class)->legalDeletion($actor, $row->application_id, $row->basis, $row->external_ticket, $status === 'awaiting_admin' ? 'awaiting_admin' : 'worker_failed');
        $this->alert($row);
    }

    private function failure(string $id, string $code): void
    {
        DB::transaction(function () use ($id, $code): void {
            $row = DB::table('legal_deletion_requests')->where('id', $id)->lockForUpdate()->first();
            if (! $row || ! in_array($row->status, ['pending', 'processing'], true)) {
                return;
            }
            $actor = User::find($row->actor_id);
            if ($code === 'legal_actor_unavailable') {
                $this->hold($row, $actor, 'awaiting_admin', $code);

                return;
            }
            $terminal = $row->attempts >= 3 || in_array($code, ['unsafe_path', 'file_shared', 'metadata_missing'], true);
            $next = $terminal ? null : now('UTC')->addSeconds($row->attempts <= 1 ? 60 : 300);
            DB::table('legal_deletion_requests')->where('id', $id)->update(['status' => $terminal ? 'failed' : 'pending', 'error_code' => $code,
                'next_attempt_at' => $next, 'dispatched_at' => now('UTC'), 'updated_at' => now('UTC')]);
            app(RecordAudit::class)->legalDeletion($actor, $row->application_id, $row->basis, $row->external_ticket, 'worker_failed');
            $this->alert($row);
            if ($next) {
                ProcessLegalDeletion::dispatch($id)->delay($next);
            }
        }, 3);
    }

    private function alert(object $row): void
    {
        if (! $row->alerted_at) {
            app(LegalDeletionAlerts::class)->send('failure');
            DB::table('legal_deletion_requests')->where('id', $row->id)->update(['alerted_at' => now('UTC')]);
        }
    }

    public function interrupted(string $id): void
    {
        $this->failure($id, 'worker_interrupted');
    }

    public function recover(bool $force = false, int $limit = 50): array
    {
        abort_unless(app()->runningInConsole() && $limit > 0 && $limit <= 50, 403);
        $ids = DB::table('legal_deletion_requests')->whereIn('status', ['pending', 'processing'])->where('next_attempt_at', '<=', now('UTC'))
            ->where(fn ($q) => $q->whereNull('dispatched_at')->orWhere('dispatched_at', '<=', now('UTC')->subMinutes(10)))
            ->orderBy('created_at')->limit($limit)->pluck('id')->all();
        $enabled = app(LegalDeletionRequests::class)->enabled();
        if ($force && $enabled) {
            foreach ($ids as $id) {
                DB::transaction(function () use ($id): void {
                    $row = DB::table('legal_deletion_requests')->where('id', $id)->lockForUpdate()->first();
                    if (! $row || ! in_array($row->status, ['pending', 'processing'], true) || ! $row->next_attempt_at || CarbonImmutable::parse($row->next_attempt_at)->isFuture()
                        || ($row->dispatched_at && CarbonImmutable::parse($row->dispatched_at)->gt(now()->subMinutes(10)))) {
                        return;
                    }
                    ProcessLegalDeletion::dispatch($id);
                    DB::table('legal_deletion_requests')->where('id', $id)->update(['dispatched_at' => now('UTC')]);
                });
            }
            DB::table('legal_deletion_limits')->where('day', '<', CarbonImmutable::now('Asia/Ho_Chi_Minh')->subDays(2)->toDateString())->delete();
        }

        return ['dry_run' => ! $force, 'enabled' => $enabled, 'request_ids' => $ids];
    }
}
