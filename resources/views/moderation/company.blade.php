<x-public-layout :title="__('reports.moderation')" :noindex="true">
<section class="site-shell moderation-panel">
    <h1>{{ __('reports.moderation') }} — {{ $company->name }}</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
    <p>{{ __('reports.company_warning') }}</p>
    <form method="post" action="{{ route('moderation.companies.action', ['id' => $company->id, 'action' => $blocked ? 'unlock' : 'lock']) }}">
        @csrf @include('moderation.reason')
        @if ($blocked)<label>{{ __('reports.code') }} <input type="password" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>@endif
        <button class="button button-primary" type="submit">{{ __($blocked ? 'reports.unlock' : 'reports.lock') }}</button>
    </form>
    <h2>{{ __('reports.revoke_company') }}</h2><p>{{ __('reports.revocation_warning') }}</p>
    @if ($grants->isEmpty())<p>{{ __('reports.no_grants') }}</p>@else
        <table><thead><tr><th>{{ __('grants.code') }}</th><th>{{ __('ui.jobs.title') }}</th><th>{{ __('payments.starts_at') }}</th><th>{{ __('payments.ends_at') }}</th></tr></thead>
        <tbody>@foreach ($grants as $grant)<tr><td>#{{ $grant->id }}</td><td>#{{ $grant->job_id }}</td><td>{{ \App\Support\VietnamTime::format($grant->starts_at) }}</td><td>{{ \App\Support\VietnamTime::format($grant->ends_at) }}</td></tr>@endforeach</tbody></table>
        <form method="post" action="{{ route('moderation.companies.revoke', $company->id) }}">
            @csrf <input type="hidden" name="preview_signature" value="{{ $signature }}">
            @include('moderation.reason', ['reasons' => \App\Services\AccessGrantLifecycle::REASONS])
            <button class="button button-primary" type="submit">{{ __('reports.revoke_company') }}</button>
        </form>
    @endif
    @include('moderation.history')
    <a href="/app">{{ __('maintenance.open_app') }}</a>
</section>
</x-public-layout>
