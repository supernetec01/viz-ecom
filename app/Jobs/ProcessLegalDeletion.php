<?php

namespace App\Jobs;

use App\Services\LegalDeletionWorker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessLegalDeletion implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public bool $failOnTimeout = true;

    public function __construct(public readonly string $requestId)
    {
        $this->onConnection('database')->onQueue('legal-deletions')->beforeCommit();
    }

    public function handle(LegalDeletionWorker $worker): void
    {
        $worker->process($this->requestId);
    }

    public function failed(?Throwable $exception): void
    {
        app(LegalDeletionWorker::class)->interrupted($this->requestId);
    }
}
