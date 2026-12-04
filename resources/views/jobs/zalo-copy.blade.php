<x-public-layout :title="__('zalo.title')" :noindex="true">
    <section class="site-shell moderation-panel zalo-copy-panel">
        <h1>{{ __('zalo.title') }}</h1>
        <p>{{ __('zalo.help') }}</p>
        @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
        <form method="get" action="{{ route('jobs.zalo-copy', $job->id) }}">
            <label for="zalo-source">{{ __('zalo.source') }}</label>
            <input id="zalo-source" name="nguon" value="{{ $source }}" required maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9_-]{0,63}" aria-describedby="zalo-source-help">
            <p id="zalo-source-help">{{ __('zalo.source_help') }}</p>
            <button type="submit" class="button button-outline">{{ __('zalo.refresh') }}</button>
        </form>
        <section data-copy-text>
            <label for="zalo-content">{{ __('zalo.content') }}</label>
            <textarea id="zalo-content" rows="10" readonly data-copy-value>{{ $content }}</textarea>
            <button type="button" class="button button-primary" data-copy-text-button hidden>{{ __('zalo.title') }}</button>
            <p data-copy-status role="status" aria-live="polite" data-success="{{ __('zalo.copied') }}" data-failure="{{ __('zalo.failed') }}">{{ __('zalo.manual') }}</p>
        </section>
        <a href="{{ \App\Filament\Resources\JobResource::getUrl('view', ['record' => $job->id]) }}">{{ __('zalo.back') }}</a>
    </section>
    @vite('resources/js/app.js')
</x-public-layout>
