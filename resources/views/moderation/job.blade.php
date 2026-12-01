<x-public-layout :title="__('reports.moderation')" :noindex="true">
<section class="site-shell moderation-panel">
    <h1>{{ __('reports.moderation') }} — {{ $job->title }}</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
    <form method="post" action="{{ route('moderation.jobs.action', ['id' => $job->id, 'action' => $removed ? 'restore' : 'remove']) }}">
        @csrf @include('moderation.reason')
        <button class="button button-primary" type="submit">{{ __($removed ? 'reports.restore' : 'reports.remove') }}</button>
    </form>
    <p><a href="{{ route('moderation.companies.show', $job->company_id) }}">{{ __('reports.moderation') }} — {{ __('ui.jobs.company') }}</a></p>
    @foreach ($reports as $report)
        <form method="post" action="{{ route('moderation.reports.dismiss', $report->id) }}">
            @csrf <h2>#{{ $report->id }} — {{ __('reports.reasons.'.$report->reason) }}</h2>
            @include('moderation.reason')
            <button class="button button-primary" type="submit">{{ __('reports.dismiss') }}</button>
        </form>
    @endforeach
    @include('moderation.history')
    <a href="/app/bao-cao-tin">{{ __('reports.queue') }}</a>
</section>
</x-public-layout>
