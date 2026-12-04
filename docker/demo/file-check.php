<?php

use App\Exceptions\FileProcessingFailed;
use App\Exceptions\PdfInspectionFailed;
use App\Models\CandidateFile;
use App\Models\Job;
use App\Services\CandidateFileLease;
use App\Services\DocumentSandbox;
use App\Services\EnqueueCandidateFile;
use App\Services\InspectCv;
use App\Services\InspectPdf;
use App\Services\RetentionFiles;
use App\Services\StoreCandidateFile;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local') || config('demo.enabled') !== true || config('database.connections.pgsql.database') !== 'viz_ecom_demo' || $argc !== 3) {
    exit(2);
}
$preview = null;
$status = 0;
$report = [];
try {
    $stage = 'original_pdf';
    $pdf = $argv[1];
    $docx = $argv[2];
    $result = app(InspectPdf::class)->inspect($pdf);
    $stage = 'original_scan';
    app(DocumentSandbox::class)->scan($pdf);
    $stage = 'docx_conversion';
    app(InspectCv::class)->inspect(new UploadedFile($docx, 'demo.docx', test: true));
    $converted = app(DocumentSandbox::class)->convert($docx);
    $preview = tempnam(sys_get_temp_dir(), 'viz-demo-preview-');
    if ($preview === false || file_put_contents($preview, $converted) !== strlen($converted)) {
        throw new RuntimeException('Preview storage unavailable.');
    }
    $stage = 'preview_pdf';
    app(InspectPdf::class)->inspect($preview);
    $stage = 'preview_scan';
    app(DocumentSandbox::class)->scan($preview);
    $stage = 'worker_queue';
    $job = Job::where('title', 'Vị trí Demo Sáng tạo nội dung')->firstOrFail();
    $storage = app(StoreCandidateFile::class);
    $stored = $storage->storeCv(new UploadedFile($pdf, 'demo.pdf', test: true), $job, (string) Str::ulid());
    $path = $stored->path();
    $metadata = $stored->metadata();
    $fileId = DB::transaction(function () use ($metadata): int {
        $id = DB::table('files')->insertGetId($metadata + ['created_at' => now(), 'updated_at' => now()]);
        app(EnqueueCandidateFile::class)->enqueue($id);

        return $id;
    });
    unset($stored);
    $deadline = microtime(true) + 60;
    do {
        $state = CandidateFile::findOrFail($fileId);
        if ($state->scan_status === 'clean' && $state->preview_status === 'ready') {
            break;
        }
        usleep(200000);
    } while (microtime(true) < $deadline);
    if ($state->scan_status !== 'clean' || $state->preview_status !== 'ready') {
        throw new FileProcessingFailed('queue_probe_failed');
    }
    $lease = CandidateFileLease::acquire('candidate:'.$path);
    if ($lease === null) {
        throw new FileProcessingFailed('queue_probe_locked');
    }
    try {
        app(RetentionFiles::class)->delete($path);
        DB::table('files')->where('id', $fileId)->delete();
    } finally {
        $lease->release();
    }
    $report = ['pdf_sandbox' => 'passed', 'virus_scanning' => 'passed', 'docx_preview' => 'passed', 'candidate_queue_worker' => 'passed',
        'pdf_elapsed_ms' => round($result['elapsed_ms']), 'pdf_peak_memory_bytes' => $result['peak_memory_bytes']];
} catch (Throwable $error) {
    $reason = $error instanceof FileProcessingFailed || $error instanceof PdfInspectionFailed ? $error->reason : 'internal';
    fwrite(STDERR, 'File sandbox check failed closed: '.$stage.'/'.$reason."\n");
    $status = 1;
} finally {
    if (is_string($preview) && is_file($preview)) {
        if (! unlink($preview)) {
            $status = 1;
        }
    }
}
if ($status === 0) {
    echo json_encode($report);
}
exit($status);
