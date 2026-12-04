<?php

use App\Enums\JobStatus;
use App\Enums\Role;
use App\Filament\Resources\JobResource\Pages\ListJobs;
use App\Filament\Resources\JobResource\Pages\ViewJob;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    config(['app.url' => 'https://vieclam.example']);
});

it('denies employers and unassigned staff Zalo copy with 403 before returning job data', function (Role $role) {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->actingAs(jobManager($role))->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo')
        ->assertForbidden()->assertDontSee($job->title);
})->with([Role::Employer, Role::Staff]);

it('denies unknown jobs with the same 403 as an inaccessible job', function () {
    $this->actingAs(jobManager())->get('/app/tin-tuyen-dung/999999999/noi-dung-zalo')->assertForbidden();
});

it('requires authentication for Zalo copy', function () {
    $job = publishManagedJob(managedJob(jobManager()));
    $this->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo')->assertRedirect('/app/login');
});

it('rechecks staff assignment and role on each copy request', function () {
    $staff = jobManager();
    $job = publishManagedJob(managedJob($staff));
    $this->actingAs($staff)->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo')->assertOk();
    $job->company->staff()->detach($staff);
    $this->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo')->assertForbidden();
    $staff->forceFill(['role' => Role::Employer])->save();
    expect(Gate::forUser($staff)->inspect('share', $job)->status())->toBe(403);
    $this->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo')->assertRedirect('/app/login');
});

it('does not generate Zalo content for nonreceiving or restricted jobs', function (string $condition) {
    $actor = jobManager(Role::Admin);
    $job = publishManagedJob(managedJob($actor));
    match ($condition) {
        'removed' => DB::table('jobs')->where('id', $job->id)->update(['moderation_removed_at' => now()]),
        'company_locked' => DB::table('companies')->where('id', $job->company_id)->update(['violation_locked_at' => now()]),
        'unverified' => DB::table('companies')->where('id', $job->company_id)->update(['verified_at' => null, 'verified_by' => null]),
        'deleted' => $job->delete(),
        'past_due' => DB::table('jobs')->where('id', $job->id)->update(['published_at' => now()->subDay(), 'expires_at' => now()]),
        'future' => DB::table('jobs')->where('id', $job->id)->update(['published_at' => now()->addDay(), 'expires_at' => now()->addDays(2)]),
        default => DB::table('jobs')->where('id', $job->id)->update(['status' => $condition]),
    };
    $this->actingAs($actor)->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo')->assertForbidden();
})->with(['draft', 'pending', 'paused', 'expired', 'closed', 'past_due', 'future', 'removed', 'company_locked', 'unverified', 'deleted']);

it('renders plain copyable position salary full address and a canonical tracked link for assigned staff and admin', function (Role $role) {
    $staff = jobManager();
    $job = managedJob($staff);
    $job->update(['salary_min' => 12000000, 'salary_max' => 18000000]);
    publishManagedJob($job);
    $actor = $role === Role::Staff ? $staff : jobManager(Role::Admin);
    $response = $this->actingAs($actor)->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo?nguon=Nhom_Zalo-01&token=ignore');
    $response->assertOk()->assertSee('Sao chép nội dung đăng Zalo')->assertSee('data-copy-text', false)
        ->assertSee('12.000.000 – 18.000.000 ₫')->assertSee($job->workplaceAddress())
        ->assertSee('https://vieclam.example/viec-lam/'.$job->slug.'-'.$job->id.'?nguon=nhom_zalo-01')
        ->assertDontSee('token=ignore')->assertDontSee('<p>Mô tả</p>', false);
    $response->assertHeader('Cache-Control', 'no-store, private');
    $response->assertSee('name="robots" content="noindex, follow"', false);
    $text = $response->viewData('content');
    expect($text)->toContain($job->title, $job->company->name, $job->workplaceAddress(), "\n")
        ->not->toContain('<', '>', 'Mô tả', 'token=ignore');
})->with([Role::Staff, Role::Admin]);

it('defaults to zalo source and reuses negotiable salary presentation', function () {
    $staff = jobManager();
    $job = managedJob($staff);
    $job->update(['negotiable' => true]);
    publishManagedJob($job);
    $this->actingAs($staff)->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo')
        ->assertOk()->assertSee('?nguon=zalo')->assertSee(__('public.salary_negotiable'));
});

it('rejects invalid source codes rather than copying injected text or parameters', function (mixed $source) {
    $staff = jobManager();
    $job = publishManagedJob(managedJob($staff));
    $this->actingAs($staff)->getJson('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo?'.http_build_query(['nguon' => $source]))
        ->assertUnprocessable();
})->with(['bad space', 'zalo&admin=1', "bad\nsource", str_repeat('a', 65), [['array']]]);

it('escapes job text in the readonly copy area without adding executable HTML', function () {
    $staff = jobManager();
    $job = publishManagedJob(managedJob($staff));
    DB::table('jobs')->where('id', $job->id)->update(['title' => 'Vị trí </textarea><script>bad()</script>']);
    $this->actingAs($staff)->get('/app/tin-tuyen-dung/'.$job->id.'/noi-dung-zalo')
        ->assertOk()->assertDontSee('</textarea><script>bad()</script>', false);
});

it('shows Zalo content actions on the management list and preview only while shareable', function () {
    $staff = jobManager();
    $job = publishManagedJob(managedJob($staff));
    $draft = managedJob($staff);
    $this->actingAs($staff);
    Livewire::test(ListJobs::class)->assertActionVisible(TestAction::make('zalo')->table($job))
        ->assertActionHidden(TestAction::make('zalo')->table($draft));
    Livewire::test(ViewJob::class, ['record' => $job->id])->assertActionVisible('zalo');
    $job->transitionTo(JobStatus::Paused);
    Livewire::test(ViewJob::class, ['record' => $job->id])->assertActionHidden('zalo');
});
