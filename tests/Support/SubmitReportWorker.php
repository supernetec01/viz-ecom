<?php

use App\Services\SubmitJobReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$application = require __DIR__.'/../../bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();
if (! $application->environment('testing') || DB::connection()->getDatabaseName() !== 'viz_ecom_test') {
    exit(2);
}
[, $jobId, $tag] = $argv;
DB::select("SELECT set_config('application_name', ?, false)", [$tag]);
CarbonImmutable::setTestNow(CarbonImmutable::parse(getenv('REPORT_TEST_NOW')));
config(['job-reports.hmac_key' => str_repeat('test-only-report-key-', 3)]);
Http::fake(fn () => Http::response(['success' => true]));
try {
    app(SubmitJobReport::class)->submit($jobId, '203.0.113.99', ['reason' => 'scam', 'cf-turnstile-response' => bin2hex(random_bytes(16))]);
    echo json_encode(['status' => 200]);
} catch (HttpExceptionInterface $exception) {
    echo json_encode(['status' => $exception->getStatusCode()]);
} catch (Throwable) {
    echo json_encode(['status' => 500]);
}
