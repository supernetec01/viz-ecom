<x-public-layout :title="__('reports.thanks')" :noindex="true">
    <section class="site-shell moderation-panel"><h1>{{ __('reports.thanks') }}</h1><p>{{ __('reports.received') }}</p>
    <a href="{{ route('jobs.index') }}">{{ __('public.back_to_jobs') }}</a></section>
</x-public-layout>
