<?php

use App\Enums\Role;
use App\Filament\Resources\JobReportResource;
use App\Models\Application;
use App\Models\Job;
use App\Services\RecordAudit;
use App\Services\ReviewJob;
use App\Services\SubmitJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/ApplicationPolicyFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.debug' => false]);
});

it('denies every moderation endpoint to staff and employers before reading target records', function (Role $role) {
    $this->actingAs(jobManager($role));
    foreach (['/app/kiem-duyet-tin/999999', '/app/kiem-duyet-cong-ty/999999', '/app/bao-cao-tin'] as $url) {
        $this->get($url)->assertForbidden();
    }
    foreach (['/app/kiem-duyet-tin/999999/remove', '/app/kiem-duyet-tin/999999/restore', '/app/bao-cao-tin/999999/bo-qua',
        '/app/kiem-duyet-cong-ty/999999/lock', '/app/kiem-duyet-cong-ty/999999/unlock', '/app/kiem-duyet-cong-ty/999999/thu-hoi'] as $url) {
        $this->postJson($url, [])->assertForbidden();
    }
})->with([Role::Staff, Role::Employer]);

it('removes a job without changing paid rights and blocks every public entry point and private read', function () {
    $f = applicationAccessFixture();
    $grant = applicationAccessGrant($f);
    $this->actingAs($f['admin'])->postJson('/app/kiem-duyet-tin/'.$f['job']->id.'/remove', ['reason' => 'fraud'])->assertOk();
    $url = route('jobs.show', ['slug' => $f['job']->slug, 'id' => $f['job']->id]);
    $this->get($url)->assertNotFound()->assertDontSee($f['job']->title);
    $this->get('/viec-lam')->assertDontSee('data-job-id="'.$f['job']->id.'"', false);
    $this->get('/sitemaps/jobs/1.xml')->assertDontSee($url);
    expect($f['job']->fresh()->canReceiveApplications())->toBeFalse();
    $this->post('/ung-tuyen/'.$f['job']->id, [])->assertNotFound();
    expect(Gate::forUser($f['employer'])->allows('viewDetails', [Application::class, $f['applicationId']]))->toBeFalse();
    expect($grant->fresh()->status)->toBe('active')->and($grant->order->fresh()->status)->toBe('paid');
    expect(DB::table('audit_logs')->where('action', 'job.removed')->count())->toBe(1);
});

it('restores only to draft and forces T12 and T13 before publication while paid application access resumes', function () {
    $f = applicationAccessFixture();
    applicationAccessGrant($f);
    $base = '/app/kiem-duyet-tin/'.$f['job']->id;
    $this->actingAs($f['admin'])->postJson($base.'/remove', ['reason' => 'fraud'])->assertOk();
    $this->postJson($base.'/restore', [])->assertUnprocessable();
    $this->postJson($base.'/restore', ['reason' => 'corrected'])->assertOk();
    expect($f['job']->fresh()->status->value)->toBe('draft');
    expect(Gate::forUser($f['employer'])->allows('viewDetails', [Application::class, $f['applicationId']]))->toBeTrue();
    $job = app(SubmitJob::class)->submit($f['admin'], $f['job']->fresh(), ['expires_at' => now()->addDays(3)]);
    expect($job->status->value)->toBe('pending')->and($job->content_scanned_at)->not->toBeNull();
    app(ReviewJob::class)->approve($f['admin'], $job, ['expires_at' => now()->addDays(3)]);
    expect($job->fresh()->status->value)->toBe('published');
    expect(DB::table('job_moderations')->where('job_id', $job->id)->pluck('action')->all())->toBe(['removed', 'restored']);
    expect(DB::table('audit_logs')->where('action', 'job.restored')->count())->toBe(1);
});

it('rolls back job removal and history when audit fails', function () {
    $f = applicationAccessFixture();
    $this->mock(RecordAudit::class)->shouldReceive('moderation')->andThrow(new RuntimeException('PRIVATE_ERROR'));
    $this->actingAs($f['admin'])->postJson('/app/kiem-duyet-tin/'.$f['job']->id.'/remove', ['reason' => 'fraud'])->assertStatus(503)->assertDontSee('PRIVATE_ERROR');
    expect(Job::publiclyVisible()->whereKey($f['job']->id)->exists())->toBeTrue();
    expect(DB::table('job_moderations')->count())->toBe(0);
});

it('prioritizes frequently reported jobs without hiding them and audits a dismissal', function () {
    $actor = jobManager(Role::Admin);
    $first = publishManagedJob(managedJob($actor));
    $urgent = publishManagedJob(managedJob($actor));
    foreach ([$first, $urgent, $urgent, $urgent] as $job) {
        DB::table('reports')->insert(['job_id' => $job->id, 'reason' => 'other', 'created_at' => now()]);
    }
    $this->actingAs($actor);
    $query = JobReportResource::getEloquentQuery();
    expect($query->first()->job_id)->toBe($urgent->id);
    $this->get('/app/bao-cao-tin')->assertOk()->assertSee('Báo cáo tin');
    $reportId = DB::table('reports')->where('job_id', $urgent->id)->value('id');
    $this->postJson('/app/bao-cao-tin/'.$reportId.'/bo-qua', ['reason' => 'unsubstantiated'])->assertOk();
    expect(DB::table('reports')->where('id', $reportId)->value('status'))->toBe('dismissed');
    expect(DB::table('audit_logs')->where('action', 'job_report.dismissed')->count())->toBe(1);
    expect(Job::publiclyVisible()->whereKey($urgent->id)->exists())->toBeTrue();
    $this->get('/app/kiem-duyet-tin/'.$urgent->id)->assertOk()->assertSee('Kiểm duyệt');
});

it('rechecks moderation on existing signed file URLs and restores access only while the original grant remains valid', function () {
    Storage::fake('candidate-files');
    $f = applicationAccessFixture();
    applicationAccessGrant($f);
    $bytes = file_get_contents(__DIR__.'/../Fixtures/pdf/generated/clean.pdf');
    $path = 'cv/'.$f['job']->company_id.'/'.$f['job']->id.'/'.$f['applicationId'].'/'.Str::uuid().'.pdf';
    Storage::disk('candidate-files')->put($path, $bytes);
    DB::table('files')->where('id', $f['fileId'])->update(['path' => $path, 'preview_path' => $path, 'sha256' => hash('sha256', $bytes), 'scanned_sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)]);
    $urls = [];
    foreach (['download', 'inline'] as $mode) {
        $urls[] = URL::temporarySignedRoute('applications.file', now()->addMinutes(5),
            ['id' => $f['applicationId'], 'file' => $f['fileId'], 'mode' => $mode, 'actor' => $f['employer']->id]);
    }
    $this->actingAs($f['employer']);
    foreach ($urls as $url) {
        expect($this->get($url)->assertOk()->streamedContent())->toBe($bytes);
    }
    $base = '/app/kiem-duyet-tin/'.$f['job']->id;
    $this->actingAs($f['admin'])->postJson($base.'/remove', ['reason' => 'fraud'])->assertOk();
    $this->actingAs($f['employer']);
    foreach ($urls as $url) {
        $this->get($url)->assertForbidden()->assertDontSee('%PDF');
    }
    $this->actingAs($f['admin'])->postJson($base.'/restore', ['reason' => 'corrected'])->assertOk();
    $this->actingAs($f['employer']);
    foreach ($urls as $url) {
        expect($this->get($url)->assertOk()->streamedContent())->toBe($bytes);
    }
});
