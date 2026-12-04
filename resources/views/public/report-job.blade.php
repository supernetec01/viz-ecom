<x-public-layout :title="__('reports.title')" :noindex="true">
    <section class="site-shell moderation-panel">
        <h1>{{ __('reports.title') }}</h1>
        <p>{{ __('reports.help') }}</p>
        <form method="post" action="{{ route('reports.store', $jobId) }}">
            @csrf
            @if ($errors->any())<p role="alert">{{ __('reports.invalid') }}</p>@endif
            <label for="report-reason">{{ __('reports.reason') }}</label>
            <select id="report-reason" name="reason" required>
                <option value="">{{ __('reports.choose_reason') }}</option>
                @foreach (\App\Services\SubmitJobReport::REASONS as $reason)
                    <option value="{{ $reason }}">{{ __('reports.reasons.'.$reason) }}</option>
                @endforeach
            </select>
            @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
            <div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-action="report_job" data-language="vi"></div>
            <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <button class="button button-primary" type="submit">{{ __('reports.send') }}</button>
        </form>
        <a href="{{ route('jobs.index') }}">{{ __('public.back_to_jobs') }}</a>
    </section>
</x-public-layout>
