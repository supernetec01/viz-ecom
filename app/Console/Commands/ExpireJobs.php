<?php

namespace App\Console\Commands;

use App\Services\ExpireJobs as ExpireJobsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExpireJobs extends Command
{
    protected $signature = 'jobs:expire';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('maintenance.expire_jobs_description'));
    }

    public function handle(ExpireJobsService $expiry): int
    {
        try {
            $count = $expiry->run();
        } catch (Throwable) {
            Log::warning('maintenance_jobs_expiry_failed', ['error_code' => 'database_failed']);
            $this->error(__('maintenance.expire_jobs_failed'));

            return self::FAILURE;
        }
        Log::info('maintenance_jobs_expired', ['count' => $count]);
        $this->info(__('maintenance.jobs_expired', ['count' => $count]));

        return self::SUCCESS;
    }
}
