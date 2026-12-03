<?php

use App\Http\Controllers\AccessGrantLifecycleController;
use App\Http\Controllers\AccessOrderController;
use App\Http\Controllers\ApplicationDetailController;
use App\Http\Controllers\ApplicationSubmissionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BoostOrderController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\JobReportController;
use App\Http\Controllers\LegalDeletionController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\PaymentConfirmationController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\PrivateFileViewerController;
use App\Http\Controllers\PublicCompanyController;
use App\Http\Controllers\PublicJobController;
use App\Http\Controllers\PublicJobDetailController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\ZaloJobCopyController;
use App\Http\Middleware\CaptureApplicationSource;
use App\Support\PublicSeo;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.home')->middleware(CaptureApplicationSource::class)->name('home');
Route::get('/bao-cao-tin/{id}', [JobReportController::class, 'show'])->where('id', '[1-9][0-9]*')->name('reports.create');
Route::post('/bao-cao-tin/{id}', [JobReportController::class, 'store'])->where('id', '[1-9][0-9]*')->name('reports.store');
Route::view('/bao-cao-da-nhan', 'public.report-thanks')->name('reports.thanks');
Route::middleware('auth')->group(function () {
    Route::get('/app/xoa-ho-so-phap-ly', [LegalDeletionController::class, 'index'])->name('legal-deletions.index');
    Route::post('/app/xoa-ho-so-phap-ly/{id}', [LegalDeletionController::class, 'submit'])->where('id', '[0-7][0-9A-HJKMNP-TV-Z]{25}')->name('legal-deletions.submit');
    Route::post('/app/xoa-ho-so-phap-ly/{id}/thu-lai', [LegalDeletionController::class, 'retry'])->where('id', '[0-7][0-9A-HJKMNP-TV-Z]{25}')->name('legal-deletions.retry');
    Route::get('/app/tin-tuyen-dung/{id}/noi-dung-zalo', ZaloJobCopyController::class)->name('jobs.zalo-copy');
    Route::get('/app/kiem-duyet-tin/{id}', [ModerationController::class, 'job'])->name('moderation.jobs.show');
    Route::post('/app/kiem-duyet-tin/{id}/{action}', [ModerationController::class, 'jobAction'])->where('action', 'remove|restore')->name('moderation.jobs.action');
    Route::post('/app/bao-cao-tin/{id}/bo-qua', [ModerationController::class, 'dismiss'])->name('moderation.reports.dismiss');
    Route::get('/app/kiem-duyet-cong-ty/{id}', [ModerationController::class, 'company'])->name('moderation.companies.show');
    Route::post('/app/kiem-duyet-cong-ty/{id}/thu-hoi', [ModerationController::class, 'revoke'])->name('moderation.companies.revoke');
    Route::post('/app/kiem-duyet-cong-ty/{id}/{action}', [ModerationController::class, 'companyAction'])->where('action', 'lock|unlock')->name('moderation.companies.action');
});
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('/sitemaps/pages.xml', [SitemapController::class, 'pages'])->name('sitemap.pages');
Route::get('/sitemaps/{type}/{page}.xml', [SitemapController::class, 'entries'])->where('type', 'jobs|companies')->where('page', '[1-9][0-9]*')->name('sitemap.entries');
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /app\nDisallow: /noi-bo/\nDisallow: /khu-vuc/\nSitemap: ".PublicSeo::url('sitemap.index')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']));
Route::get('/viec-lam', PublicJobController::class)->middleware(CaptureApplicationSource::class)->name('jobs.index');
Route::get('/cong-ty/{id}', PublicCompanyController::class)->middleware(CaptureApplicationSource::class)->where('id', '[1-9][0-9]*')->name('companies.show');
Route::get('/viec-lam/{slug}-{id}', PublicJobDetailController::class)->middleware(CaptureApplicationSource::class)->where('slug', '[a-z0-9-]+')->where('id', '[1-9][0-9]*')->name('jobs.show');
Route::post('/ung-tuyen/{id}', ApplicationSubmissionController::class)->middleware('throttle:applications')->where('id', '[1-9][0-9]*')->name('applications.store');
Route::view('/cam-on-ung-tuyen', 'public.application-thanks')->name('applications.thanks');
Route::get('/app/day-tin/{id}', [BoostOrderController::class, 'showJob'])->middleware('auth')->name('boost-orders.request');
Route::post('/app/day-tin/{id}', [BoostOrderController::class, 'store'])->middleware('auth')->name('boost-orders.store');
Route::get('/app/don-day-tin/{id}', [BoostOrderController::class, 'showOrder'])->middleware('auth')->name('boost-orders.show');
Route::post('/app/don-day-tin/{id}/xac-nhan', [BoostOrderController::class, 'confirm'])->middleware('auth')->name('boost-orders.confirm');
Route::get('/app/quyen-xem-ho-so/{id}', [AccessGrantLifecycleController::class, 'show'])->middleware('auth')->name('grants.show');
Route::post('/app/quyen-xem-ho-so/{id}/thu-hoi', [AccessGrantLifecycleController::class, 'revoke'])->middleware('auth')->name('grants.revoke');
Route::post('/app/quyen-xem-ho-so/{id}/gia-han', [AccessGrantLifecycleController::class, 'renew'])->middleware('auth')->name('grants.renew');
Route::get('/app/ho-so/{id}', [ApplicationDetailController::class, 'show'])->middleware('auth')->name('applications.detail');
Route::post('/app/mo-ho-so/{job}', [AccessOrderController::class, 'store'])->middleware('auth')->where('job', '[1-9][0-9]*')->name('access-orders.store');
Route::get('/app/don-mo-ho-so/{id}', [AccessOrderController::class, 'show'])->middleware('auth')->where('id', '[1-9][0-9]*')->name('access-orders.show');
Route::get('/app/xac-nhan-thanh-toan/{id}', [PaymentConfirmationController::class, 'show'])->middleware('auth')->name('payments.show');
Route::post('/app/xac-nhan-thanh-toan/{id}', [PaymentConfirmationController::class, 'store'])->middleware('auth')->name('payments.store');
Route::post('/app/ho-so/{id}', [ApplicationDetailController::class, 'update'])->middleware('auth')->name('applications.detail.update');
Route::get('/app/ho-so/{id}/tep/{file}/{mode}', PrivateFileController::class)
    ->middleware(['csp.private-file', 'auth', 'signed'])->name('applications.file');
Route::get('/app/ho-so/{id}/xem/{file}', [PrivateFileViewerController::class, 'show'])->middleware('auth')->name('applications.file.viewer');
Route::get('/app/ho-so/{id}/tai/{file}', [PrivateFileViewerController::class, 'download'])->middleware('auth')->name('applications.file.download');
Route::view('/chinh-sach-du-lieu', 'public.data-policy')->name('data-policy');

foreach (['admin', 'staff', 'employer'] as $role) {
    Route::view('/khu-vuc/'.$role, 'areas.index', ['role' => $role])
        ->middleware(['auth', 'role:'.$role])->name('areas.'.$role);
}

Route::get('/noi-bo/cong-ty/{company}', [CompanyController::class, 'show'])
    ->middleware(['auth', 'role:admin,staff,employer']);

Route::get('/bao-mat', [AuthController::class, 'security'])
    ->middleware(['auth', 'password.confirm'])->name('security');
