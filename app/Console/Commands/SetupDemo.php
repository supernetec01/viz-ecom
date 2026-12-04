<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

class SetupDemo extends Command
{
    protected $signature = 'demo:setup';

    protected $description = 'Initialize only the isolated local Docker demo database';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing') || config('demo.enabled') !== true
            || ! in_array(config('database.connections.pgsql.database'), ['viz_ecom_demo', 'viz_ecom_test'], true)
            || ! is_string(config('seeding.sample_password')) || strlen(config('seeding.sample_password')) < 12) {
            $this->error('Demo setup requires a dedicated demo/test database, an explicit local demo flag and a password of at least 12 characters.');

            return self::FAILURE;
        }
        if ($this->call('migrate', ['--force' => true]) !== 0) {
            return self::FAILURE;
        }
        if ($this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]) !== 0) {
            return self::FAILURE;
        }
        $this->info('Local demo initialized. Existing accounts and data were preserved.');

        return self::SUCCESS;
    }
}
