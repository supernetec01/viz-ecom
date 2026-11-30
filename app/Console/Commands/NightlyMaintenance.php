<?php

namespace App\Console\Commands;

use App\Services\NightlyMaintenance as Runner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class NightlyMaintenance extends Command
{
    protected $signature = 'maintenance:run {--force} {--limit=50} {--max-seconds=60}';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('maintenance.nightly_description'));
    }

    public function handle(Runner $runner): int
    {
        $lock = Cache::lock('nightly-maintenance', 7200);
        if (! $lock->get()) {
            $this->warn(__('maintenance.already_running'));

            return self::FAILURE;
        }
        try {
            $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
            $seconds = filter_var($this->option('max-seconds'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]);
            if ($limit === false || $seconds === false) {
                $this->error(__('maintenance.invalid_limits'));

                return self::FAILURE;
            }
            $results = $runner->run((bool) $this->option('force'), $limit, $seconds);
            $this->line(json_encode($results, JSON_THROW_ON_ERROR));

            return collect($results)->contains(fn ($row) => $row['status'] !== 'ok') ? self::FAILURE : self::SUCCESS;
        } catch (Throwable) {
            $this->error(__('maintenance.run_failed'));

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
