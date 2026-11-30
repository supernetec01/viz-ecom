<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Mail\GrantReminderMail;
use App\Models\Company;
use App\Models\Job;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DeliverGrantReminder
{
    public function send(int $id): void
    {
        $lock = Cache::lock('grant-reminder:'.$id, 120);
        if (! $lock->get()) {
            return;
        }
        $transportStarted = false;
        try {
            $delivery = DB::transaction(function () use ($id): ?array {
                $receipt = DB::table('grant_reminders')->where('id', $id)->lockForUpdate()->first();
                if (! $receipt || $receipt->email_status !== 'pending' || $receipt->attempts >= 3
                    || ($receipt->next_attempt_at && CarbonImmutable::parse($receipt->next_attempt_at)->isFuture())) {
                    return null;
                }
                // Same job lock as grant confirmation/revocation; re-evaluate the tail now.
                $job = Job::query()->where('company_id', $receipt->company_id)->whereKey($receipt->job_id)->sharedLock()->first();
                $grant = app(GrantReminders::class)->due()->whereKey($receipt->grant_id)
                    ->where('access_grants.company_id', $receipt->company_id)->where('access_grants.job_id', $receipt->job_id)->first();
                $company = Company::find($receipt->company_id);
                $recipient = $company?->employers()->whereKey($receipt->user_id)->where('role', Role::Employer->value)->where('status', UserStatus::Active->value)->first();
                if (! $job || ! $grant || ! $company || ! $recipient) {
                    DB::table('grant_reminders')->where('id', $id)->update(['email_status' => 'cancelled', 'updated_at' => now()]);

                    return null;
                }
                $end = $grant->ends_at->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s');
                if (! $receipt->notified_at) {
                    $message = Notification::make()->warning()->title(__('maintenance.reminder_title'))
                        ->body(e(__('maintenance.reminder_body', ['company' => $company->name, 'job' => $job->title, 'end' => $end])))
                        ->actions([Action::make('open')->label(__('maintenance.open_app'))->url(url('/app'))])->toDatabase();
                    $message->data['retention_group'] = 'grant_reminder';
                    $recipient->notifyNow($message);
                }
                // Commit a send marker BEFORE SMTP. Ambiguous delivery must never be replayed.
                DB::table('grant_reminders')->where('id', $id)->update(['notified_at' => $receipt->notified_at ?? now(),
                    'email_status' => 'sending', 'attempts' => $receipt->attempts + 1, 'error_code' => null, 'updated_at' => now()]);

                return ['email' => $recipient->email, 'company' => $company->name, 'job' => $job->title, 'end' => $end];
            });
            if (! $delivery) {
                return;
            }
            $transportStarted = true;
            Mail::to($delivery['email'])->send(new GrantReminderMail($delivery['company'], $delivery['job'], $delivery['end']));
            DB::table('grant_reminders')->where('id', $id)->update(['email_status' => 'sent', 'updated_at' => now()]);
        } catch (Throwable) {
            $code = $transportStarted ? 'delivery_uncertain' : 'pre_send_failed';
            Log::warning('grant_reminder', ['reminder_id' => $id, 'error_code' => $code]);
            try {
                DB::transaction(function () use ($id, $transportStarted, $code): void {
                    $row = DB::table('grant_reminders')->where('id', $id)->lockForUpdate()->first();
                    if (! $row) {
                        return;
                    }
                    if ($transportStarted) {
                        DB::table('grant_reminders')->where('id', $id)->update(['email_status' => 'uncertain', 'error_code' => $code, 'updated_at' => now()]);
                    } elseif ($row->email_status === 'pending') {
                        $attempt = $row->attempts + 1;
                        DB::table('grant_reminders')->where('id', $id)->update(['attempts' => $attempt, 'email_status' => $attempt >= 3 ? 'failed' : 'pending',
                            'next_attempt_at' => now()->addSeconds($attempt === 1 ? 60 : 300), 'error_code' => $code, 'updated_at' => now()]);
                    }
                });
            } catch (Throwable) { /* Durable sending marker still prevents transport replay. */
            }
        } finally {
            $lock->release();
        }
    }
}
