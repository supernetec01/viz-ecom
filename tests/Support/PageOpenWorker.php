<?php

use App\Http\Middleware\CountJobPageOpen;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'viz_ecom_test') {
    exit(2);
}
try {
    CarbonImmutable::setTestNow(getenv('STATISTICS_TEST_NOW'));
    DB::select("SELECT set_config('application_name', ?, false)", [$argv[2]]);
    $request = Request::create('/count/'.$argv[1], 'GET');
    $request->setUserResolver(fn () => null);
    $route = (new Route(['GET'], '/count/{id}', fn () => null))->name('jobs.show')->bind($request);
    $request->setRouteResolver(fn () => $route);
    for ($i = 0; $i < 20; $i++) {
        app(CountJobPageOpen::class)->handle($request, fn () => response('ok', 200));
    }
    echo 'done';
} catch (Throwable) {
    echo 'worker_failed';
    exit(1);
}
