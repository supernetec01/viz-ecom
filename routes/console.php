<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('maintenance:run --force')->dailyAt('02:00')->timezone('Asia/Ho_Chi_Minh')->withoutOverlapping(120)->onOneServer();
Schedule::command('reports:purge --identifiers --force')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('legal-deletions:recover --force')->everyMinute()->withoutOverlapping(5)->onOneServer();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
