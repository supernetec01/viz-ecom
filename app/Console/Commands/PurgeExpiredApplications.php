<?php

namespace App\Console\Commands;

use App\Services\PurgeExpiredApplications as Purger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class PurgeExpiredApplications extends Command
{
    protected $signature = 'applications:purge-expired {--force} {--limit=50} {--max-seconds=60}';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('maintenance.purge_description'));
    }

    public function handle(Purger $purger): int
    {
        try {
            $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
            $seconds = filter_var($this->option('max-seconds'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]);
            if ($limit === false || $seconds === false) {
                $this->error(__('maintenance.invalid_limits'));

                return self::FAILURE;
            }
            $report = $purger->run((bool) $this->option('force'), $limit, $seconds);
            $this->line(json_encode($report, JSON_THROW_ON_ERROR));
            Log::info('application_retention_run', array_diff_key($report, ['ids' => true]));

            return $report['failed'] === 0 && $report['manual_review'] === 0 ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error(__('maintenance.retention_failed'));
            Log::warning('application_retention_run', ['error_code' => 'run_failed']);

            return self::FAILURE;
        }
    }
}
