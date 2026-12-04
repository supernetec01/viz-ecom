<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use App\Support\ApplicationRestriction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CompanyModeration
{
    public function change(User $actor, string $id, string $action, array $input, Request $request): void
    {
        $moderation = app(ReportModeration::class);
        $company = $moderation->company($actor, $id);
        $reason = $moderation->reason($input);
        abort_unless(in_array($action, ['lock', 'unlock'], true), 404);
        DB::transaction(function () use ($moderation, $actor, $company, $action, $input, $reason, $request): void {
            $fresh = User::whereKey($actor->id)->sharedLock()->firstOrFail();
            $moderation->authorize($fresh);
            $company = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $restriction = app(ApplicationRestriction::class);
            if (($action === 'lock') === $restriction->companyBlocked($company->id)) {
                return;
            }
            if ($action === 'unlock') {
                app(ConfirmModerationMfa::class)->verify($fresh, $input['code'] ?? null);
            }
            DB::table('companies')->where('id', $company->id)->update(['violation_locked_at' => $action === 'lock' ? now('UTC') : null, 'updated_at' => now()]);
            foreach ($company->employers()->where('role', 'employer')->orderBy('users.id')->lockForUpdate()->get() as $employer) {
                if ($action === 'lock') {
                    if ($employer->status === UserStatus::Active) {
                        $employer->forceFill(['status' => UserStatus::Locked, 'moderation_suspended' => true])->save();
                    }
                    // Revoke even accounts already locked; do not remove their original lock reason.
                    DB::table('sessions')->where('user_id', $employer->id)->delete();
                    DB::table('employer_sessions')->where('user_id', $employer->id)->whereNull('revoked_at')->update(['revoked_at' => now('UTC')]);
                    $employer->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
                    Password::deleteToken($employer);
                } elseif ($restriction->suspendedByModeration($employer->id) && ! $restriction->accountBlocked($employer->id)) {
                    $employer->forceFill(['status' => UserStatus::Active, 'moderation_suspended' => false])->save();
                }
            }
            $event = $action === 'lock' ? 'locked' : 'unlocked';
            DB::table('company_moderations')->insert(['company_id' => $company->id, 'actor_id' => $actor->id, 'action' => $event, 'reason' => $reason, 'created_at' => now('UTC')]);
            app(RecordAudit::class)->moderation($actor, 'company.'.$event, 'company', $company->id, $company->id, $reason, $request);
        }, 3);
    }
}
