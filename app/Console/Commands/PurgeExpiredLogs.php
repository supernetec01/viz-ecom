<?php

namespace App\Console\Commands;

use App\Services\PurgeExpiredLogs as Purger;
use Illuminate\Console\Command;
use Throwable;

class PurgeExpiredLogs extends Command
{
    protected $signature = 'logs:purge-expired {--force} {--limit=50}';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('maintenance.logs_description'));
    }

    public function handle(Purger $purger): int
    {
        try {
            $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
            if ($limit === false) {
                $this->error(__('maintenance.invalid_limits'));

                return self::FAILURE;
            }
            $this->line(json_encode($purger->run((bool) $this->option('force'), $limit), JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error(__('maintenance.run_failed'));

            return self::FAILURE;
        }
    }
}
