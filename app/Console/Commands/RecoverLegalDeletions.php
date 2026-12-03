<?php

namespace App\Console\Commands;

use App\Services\LegalDeletionWorker;
use Illuminate\Console\Command;

class RecoverLegalDeletions extends Command
{
    protected $signature = 'legal-deletions:recover {--force}';

    public function handle(LegalDeletionWorker $worker): int
    {
        $this->line(json_encode($worker->recover((bool) $this->option('force')), JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
