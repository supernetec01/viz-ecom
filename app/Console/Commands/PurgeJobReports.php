<?php

namespace App\Console\Commands;

use App\Services\PurgeJobReports as Purger;
use Illuminate\Console\Command;
use Throwable;

class PurgeJobReports extends Command
{
    protected $signature = 'reports:purge {--force} {--identifiers} {--limit=50}';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('reports.purge_description'));
    }

    public function handle(Purger $purger): int
    {
        try {
            $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
            if ($limit === false) {
                return self::FAILURE;
            }
            $force = (bool) $this->option('force');
            $result = $this->option('identifiers') ? ['dry_run' => ! $force, 'expired_identifiers' => $purger->identifiers($force)] : $purger->run($force, $limit);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error(__('reports.purge_failed'));

            return self::FAILURE;
        }
    }
}
