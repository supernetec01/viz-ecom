<?php

namespace App\Services;

use App\Jobs\ProcessLegalDeletion;
use App\Models\Application;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use App\Support\LegalDeletionInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LegalDeletionRequests
{
    public function enabled(): bool
    {
        return ! app()->isProduction() || config('legal-deletion.production_enabled') === true;
    }

    public function submit(?User $actor, string $id, array $input, bool $retry, Request $request): array
    {
        $request->attributes->set('legal-deletion-result', 'rejected_access');
        Gate::forUser($actor)->authorize('manageLegalDeletions', Application::class);
        abort_unless($actor instanceof User, 403);
        $request->attributes->set('legal-deletion-result', 'rejected_config');
        abort_unless($this->enabled(), 503, __('legal.production_disabled'));
        $limit = config('legal-deletion.daily_limit');
        abort_unless(is_int($limit) && $limit > 0 && $limit <= 1000, 503);
        // The database queue must participate in the application transaction.
        abort_unless(config('queue.connections.database.driver') === 'database'
            && DB::connection(config('queue.connections.database.connection'))->getPdo() === DB::connection()->getPdo(), 503);
        $request->attributes->set('legal-deletion-result', 'rejected_validation');
        abort_unless(LegalDeletionInput::id($id) !== null, 422, __('legal.invalid'));
        $data = Validator::make($input, [
            'basis' => ['required', 'string', Rule::in(LegalDeletionInput::BASES)],
            'external_ticket' => ['required', 'string', function ($attribute, $value, $fail): void {
                if (LegalDeletionInput::ticket($value) === null) {
                    $fail(__('legal.ticket_invalid'));
                }
            }],
            'confirm_ulid' => ['required', 'string', Rule::in([$id])],
            'identity_confirmed' => ['required', 'accepted'], 'code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/D'],
        ], attributes: ['basis' => __('legal.basis'), 'external_ticket' => __('legal.ticket'), 'confirm_ulid' => __('legal.confirm_ulid'), 'identity_confirmed' => __('legal.identity'), 'code' => __('legal.code')])->validate();
        $data['external_ticket'] = LegalDeletionInput::ticket($data['external_ticket']);
        // Consume the fresh OTP outside the mutation transaction so rollback cannot make it reusable.
        $request->attributes->set('legal-deletion-result', 'rejected_mfa');
        $actor = $actor->fresh();
        abort_unless($actor !== null, 403);
        app(ConfirmModerationMfa::class)->verify($actor, $data['code']);
        $request->attributes->set('legal-deletion-result', 'rejected_access');
        $result = DB::transaction(function () use ($actor, $id, $data, $retry, $request, $limit): array {
            $fresh = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($fresh)->authorize('manageLegalDeletions', Application::class);
            if (! $fresh->hasEnabledTwoFactorAuthentication() || $fresh->two_factor_secret !== $actor->two_factor_secret) {
                throw ValidationException::withMessages(['code' => __('reports.code_failed')]);
            }
            $application = app(ApplicationPolicy::class)->lockForLegalDeletion($fresh, $id);
            $request->attributes->set('legal-deletion-result', 'not_found');
            abort_unless($application !== null, 404, __('legal.not_found'));
            $previous = DB::table('legal_deletion_requests')->where('application_id', $id)->lockForUpdate()->first();
            $day = CarbonImmutable::now('Asia/Ho_Chi_Minh')->toDateString();
            DB::table('legal_deletion_limits')->insertOrIgnore(['actor_id' => $fresh->id, 'day' => $day, 'accepted' => 0]);
            $daily = DB::table('legal_deletion_limits')->where('actor_id', $fresh->id)->where('day', $day)->lockForUpdate()->first();
            if ($daily->accepted >= $limit) {
                app(RecordAudit::class)->legalDeletion($fresh, $id, $data['basis'], $data['external_ticket'], 'rejected_limit');
                if (! $daily->alerted_at) {
                    app(LegalDeletionAlerts::class)->send('limit', $fresh->id);
                    DB::table('legal_deletion_limits')->where('actor_id', $fresh->id)->where('day', $day)->update(['alerted_at' => now('UTC')]);
                }

                return ['error' => 429];
            }
            $request->attributes->set('legal-deletion-result', 'rejected_validation');
            if ($previous && in_array($previous->status, ['pending', 'processing'], true)) {
                app(RecordAudit::class)->legalDeletion($fresh, $id, $data['basis'], $data['external_ticket'], 'already_pending');

                return ['status' => 'pending'];
            }
            abort_if($previous && ! $retry, 409, __('legal.retry_required'));
            abort_if($retry && ! $previous, 409, __('legal.not_found'));
            if ($previous) {
                abort_unless($previous->basis === $data['basis'] && $previous->external_ticket === $data['external_ticket'], 422, __('legal.reference_changed'));
            }
            $requestId = $previous->id ?? (string) Str::ulid();
            $attributes = ['actor_id' => $fresh->id, 'basis' => $data['basis'], 'external_ticket' => $data['external_ticket'],
                'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now('UTC'), 'dispatched_at' => now('UTC'),
                'execution_day' => null, 'error_code' => null, 'alerted_at' => null, 'updated_at' => now('UTC')];
            if ($previous) {
                DB::table('legal_deletion_requests')->where('id', $requestId)->update($attributes);
            } else {
                DB::table('legal_deletion_requests')->insert($attributes + ['id' => $requestId, 'application_id' => $id, 'created_at' => now('UTC')]);
            }
            app(ApplicationPolicy::class)->markLegalDeletionPending($fresh, $id);
            DB::table('legal_deletion_limits')->where('actor_id', $fresh->id)->where('day', $day)->increment('accepted');
            app(RecordAudit::class)->legalDeletion($fresh, $id, $data['basis'], $data['external_ticket'], $previous ? 'retry_requested' : 'requested');
            ProcessLegalDeletion::dispatch($requestId);

            return ['status' => 'pending'];
        }, 3);
        $request->attributes->set('legal-deletion-audited', true);
        if (isset($result['error'])) {
            abort(429, __('legal.daily_limit'), ['Retry-After' => (string) max(1, (int) CarbonImmutable::now('Asia/Ho_Chi_Minh')->diffInSeconds(CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDay()->startOfDay()))]);
        }

        return $result;
    }

    public function status(?User $actor, string $id): array
    {
        Gate::forUser($actor)->authorize('manageLegalDeletions', Application::class);
        abort_unless(LegalDeletionInput::id($id) !== null, 422, __('legal.invalid'));
        $active = DB::table('legal_deletion_requests')->where('application_id', $id)->first(['status', 'basis', 'external_ticket', 'attempts', 'error_code']);
        if ($active) {
            return ['state' => in_array($active->status, ['pending', 'processing'], true) ? 'pending' : 'failed', 'active' => $active];
        }
        $deleted = DB::table('audit_logs')->where('subject_type', 'application')->where('subject_id', $id)
            ->where(fn ($q) => $q->where('action', 'application.retention_deleted')->orWhere(fn ($q) => $q->where('action', 'application.legal_deletion')->where('metadata->result', 'completed')))->exists();

        return ['state' => $deleted ? 'completed' : 'none', 'active' => null];
    }
}
