<?php

use App\Enums\JobStatus;
use App\Enums\Role;
use App\Filament\Resources\JobResource\Pages\CreateJob;
use App\Filament\Resources\JobResource\Pages\EditJob;
use App\Models\Job;
use App\Models\User;
use App\Services\ManageJobs;
use App\Services\SubmitApplication;
use App\Support\JobData;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

require_once __DIR__.'/../Support/CvFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Cache::flush();
    Http::preventStrayRequests();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
    Storage::fake('candidate-files');
});

it('denies changing the CV requirement through management to an employer unassigned staff or locked admin', function (string $role) {
    $job = managedJob(jobManager());
    $actor = match ($role) {
        'employer' => User::factory()->create(),
        'staff' => jobManager(),
        'locked_admin' => User::factory()->create(['role' => Role::Admin, 'status' => 'locked']),
    };
    $input = array_replace(array_intersect_key($job->getAttributes(), JobData::rules()), ['cv_required' => true]);
    try {
        app(ManageJobs::class)->update($actor, $job, $input);
        test()->fail('An unauthorized actor must receive 403');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(403);
    }
    expect($job->fresh()->cv_required)->toBeFalse();
})->with(['employer', 'staff', 'locked_admin']);

it('returns 403 for an employer trying to create a job with a CV requirement', function () {
    $this->actingAs(User::factory()->create())->get('/app/tin-tuyen-dung/create')->assertForbidden();
});

function requiredCvForm($test, Job $job, array $overrides = []): array
{
    $response = $test->get(route('jobs.show', ['slug' => $job->slug, 'id' => $job->id]))->assertOk();
    preg_match('/name="submission_token" value="([a-f0-9]+)"/', $response->getContent(), $match);
    $test->withCookie(config('session.cookie'), session()->getId());

    return array_replace(['full_name' => 'Ứng viên mẫu', 'phone' => '0912345678', 'consent' => '1',
        'submission_token' => $match[1] ?? '', 'cf-turnstile-response' => bin2hex(random_bytes(16))], $overrides);
}

it('rejects a missing CV before captcha and storage even when the client forges the flag or supplies a portfolio', function (string $attempt) {
    $job = managedJob(jobManager());
    $job->update(['cv_required' => true]);
    publishManagedJob($job);
    $extra = match ($attempt) {
        'missing' => [], 'forged_flag' => ['cv_required' => false],
        'portfolio_link' => ['portfolio_url' => 'https://example.org/work'],
        'portfolio_file' => ['portfolio_file' => docxUpload()],
    };
    $this->post(route('applications.store', ['id' => $job->id]), requiredCvForm($this, $job, $extra))
        ->assertSessionHasErrors('cv');
    Http::assertNothingSent();
    expect(DB::table('applications')->count())->toBe(0)->and(DB::table('files')->count())->toBe(0);
    expect(Storage::disk('candidate-files')->allFiles())->toBe([]);
})->with(['missing', 'forged_flag', 'portfolio_link', 'portfolio_file']);

it('rechecks the current locked job CV requirement after captcha before storing anything', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $data = requiredCvForm($this, $job);
    Http::fake(function () use ($job) {
        // Simulate an administrative change after the controller read but before the service lock.
        DB::table('jobs')->where('id', $job->id)->update(['cv_required' => true]);

        return Http::response(['success' => true]);
    });
    $this->post(route('applications.store', ['id' => $job->id]), $data)->assertSessionHasErrors('cv');
    expect(DB::table('applications')->count())->toBe(0)->and(DB::table('files')->count())->toBe(0);
    expect(Storage::disk('candidate-files')->allFiles())->toBe([]);
});

it('enforces CV presence on direct service calls without trusting request data', function () {
    $job = managedJob(jobManager());
    $job->update(['cv_required' => true]);
    publishManagedJob($job);
    expect(fn () => app(SubmitApplication::class)->submit($job->id, ['phone' => '0912345678', 'cv_required' => false], null, null))
        ->toThrow(ValidationException::class);
    expect(DB::table('applications')->count())->toBe(0)->and(DB::table('files')->count())->toBe(0);
});

it('keeps a CV optional by default and accepts submission without it', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    expect($job->fresh()->cv_required)->toBeFalse();
    $this->post(route('applications.store', ['id' => $job->id]), requiredCvForm($this, $job, ['cv_required' => true]))->assertSessionHasNoErrors();
    expect(DB::table('applications')->sole()->cv_file_id)->toBeNull();
});

it('accepts a checked DOCX when the job requires a CV and queues it as usual', function () {
    $job = managedJob(jobManager());
    $job->update(['cv_required' => true]);
    publishManagedJob($job);
    $this->post(route('applications.store', ['id' => $job->id]), requiredCvForm($this, $job, ['cv' => docxUpload()]))
        ->assertRedirect(route('applications.thanks'))->assertSessionHasNoErrors();
    $application = DB::table('applications')->sole();
    $file = DB::table('files')->where('id', $application->cv_file_id)->sole();
    expect($file->scan_status)->toBe('pending');
    Storage::disk('candidate-files')->assertExists($file->path);
});

it('does not accept an invalid CV just because a file was attached', function () {
    $job = managedJob(jobManager());
    $job->update(['cv_required' => true]);
    publishManagedJob($job);
    $upload = UploadedFile::fake()->createWithContent('cv.docx', 'Not a Word document');
    $this->post(route('applications.store', ['id' => $job->id]), requiredCvForm($this, $job, ['cv' => $upload]))
        ->assertSessionHasErrors('cv');
    expect(DB::table('applications')->count())->toBe(0)->and(DB::table('files')->count())->toBe(0);
    expect(Storage::disk('candidate-files')->allFiles())->toBe([]);
});

it('migrates existing jobs to optional CV without changing applications already submitted', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->post(route('applications.store', ['id' => $job->id]), requiredCvForm($this, $job))->assertSessionHasNoErrors();
    $application = DB::table('applications')->sole();
    $migration = require database_path('migrations/2026_12_04_000030_add_cv_required_to_jobs.php');
    $migration->down();
    expect(Schema::hasColumn('jobs', 'cv_required'))->toBeFalse();
    $migration->up();
    expect(DB::table('jobs')->where('id', $job->id)->value('cv_required'))->toBeFalse();
    expect(DB::table('applications')->sole())->toEqual($application);
});

it('renders the server requirement in the CV label and HTML required attribute', function (bool $required) {
    $job = managedJob(jobManager());
    $job->update(['cv_required' => $required]);
    publishManagedJob($job);
    $response = $this->get(route('jobs.show', ['slug' => $job->slug, 'id' => $job->id]))->assertOk();
    preg_match('/<input[^>]*id="application-cv"[^>]*>/', $response->getContent(), $match);
    expect((bool) preg_match('/\srequired(?:\s|=|>)/', $match[0]))->toBe($required);
    $response->assertSee($required ? __('applications.cv_required') : __('applications.optional'));
})->with([true, false]);

it('lets the existing admin and assigned staff set the flag in Filament draft create and edit', function (Role $role) {
    $actor = jobManager($role);
    $source = managedJob($actor);
    $this->actingAs($actor);
    $data = array_replace(array_intersect_key($source->getAttributes(), JobData::rules()), ['title' => 'Tin bắt buộc CV', 'cv_required' => true]);
    Livewire::test(CreateJob::class)->fillForm($data)->call('create')->assertHasNoFormErrors();
    $job = Job::where('title', 'Tin bắt buộc CV')->sole();
    expect($job->cv_required)->toBeTrue()->and($job->status)->toBe(JobStatus::Draft);
    Livewire::test(EditJob::class, ['record' => $job->id])->fillForm(['cv_required' => false])->call('save')->assertHasNoFormErrors();
    expect($job->fresh()->cv_required)->toBeFalse();
})->with([Role::Admin, Role::Staff]);

it('does not let non draft jobs change the CV requirement at the model boundary', function (JobStatus $status) {
    $job = managedJob(jobManager());
    if ($status === JobStatus::Pending) {
        $job->update(['description' => 'Liên hệ Zalo', 'expires_at' => now()->addDays(7)]);
        $job->transitionTo($status);
    } else {
        publishManagedJob($job);
        if ($status !== JobStatus::Published) {
            $job->transitionTo($status);
        }
    }
    expect(fn () => $job->update(['cv_required' => true]))->toThrow(ValidationException::class);
    expect($job->fresh()->cv_required)->toBeFalse();
})->with([JobStatus::Pending, JobStatus::Published, JobStatus::Paused, JobStatus::Expired, JobStatus::Closed]);

it('copies the CV requirement to a duplicated draft without copying applications', function () {
    $actor = jobManager();
    $job = managedJob($actor);
    $job->update(['cv_required' => true]);
    publishManagedJob($job);
    $copy = app(ManageJobs::class)->duplicate($actor, $job);
    expect($copy->cv_required)->toBeTrue()->and($copy->status)->toBe(JobStatus::Draft)->and($copy->published_at)->toBeNull();
    expect(DB::table('applications')->count())->toBe(0);
});

it('rejects malformed CV requirement values instead of coercing them into true', function (mixed $value) {
    $job = managedJob(jobManager());
    expect(fn () => $job->update(['cv_required' => $value]))->toThrow(ValidationException::class);
    expect($job->fresh()->cv_required)->toBeFalse();
})->with(['not-a-boolean', null, 2, ['true']]);
