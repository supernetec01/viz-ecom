<?php

namespace App\Jobs;

use App\Services\DeliverGrantReminder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SendGrantReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public int $reminderId)
    {
        $this->onConnection('database')->onQueue('application-mail');
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(DeliverGrantReminder $sender): void
    {
        $sender->send($this->reminderId);
        $receipt = DB::table('grant_reminders')->where('id', $this->reminderId)->first(['email_status', 'next_attempt_at']);
        if ($receipt?->email_status === 'pending' && $receipt->next_attempt_at) {
            $this->release(max(1, CarbonImmutable::parse($receipt->next_attempt_at)->timestamp - now()->timestamp));
        }
    }
}
