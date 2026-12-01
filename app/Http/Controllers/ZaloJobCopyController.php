<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Support\ApplicationSource;
use App\Support\JobPresentation;
use App\Support\PublicSeo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ZaloJobCopyController extends Controller
{
    public function __invoke(Request $request, string $id)
    {
        abort_unless(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 403);
        $job = Job::visibleTo($request->user())->whereKey($id)->first();
        abort_unless($job !== null, 403);
        Gate::authorize('share', $job);
        $rawSource = $request->query('nguon', 'zalo');
        $source = ApplicationSource::normalize($rawSource);
        // Never flash or reflect a forged source into the page/session.
        abort_unless($source !== null, 422, __('zalo.invalid_source'));
        $job->load('company', 'location');
        $url = PublicSeo::url('jobs.show', ['slug' => $job->slug, 'id' => $job->id, 'nguon' => $source]);
        $line = fn (string $value): string => trim(preg_replace('/[\p{C}\p{Z}]+/u', ' ', $value) ?? '');
        $content = implode("\n", [
            __('zalo.position').': '.$line($job->title),
            __('ui.jobs.company').': '.$line($job->company->name),
            __('zalo.salary').': '.JobPresentation::salary($job),
            __('ui.jobs.workplace').': '.$line($job->workplaceAddress() ?? $job->location->name.' — '.__('public.address_incomplete')),
            __('zalo.apply').': '.$url,
        ]);

        return view('jobs.zalo-copy', compact('job', 'source', 'content'));
    }
}
