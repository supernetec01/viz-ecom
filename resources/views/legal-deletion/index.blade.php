<x-public-layout :title="__('legal.title')" :noindex="true">
<section class="site-shell moderation-panel">
    <h1>{{ __('legal.title') }}</h1><p>{{ __('legal.intro') }}</p>
    <form method="get" action="{{ route('legal-deletions.index') }}">
        <label for="legal-ulid">{{ __('legal.ulid') }}</label><input id="legal-ulid" name="ulid" value="{{ $id }}" maxlength="26" required pattern="[0-7][0-9A-HJKMNP-TV-Z]{25}">
        <button class="button button-outline" type="submit">{{ __('legal.search') }}</button>
    </form>
    @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
    @if (! $enabled)<p role="alert">{{ __('legal.production_disabled') }}</p>@endif
    @if ($id)
        <h2>{{ __('legal.states.'.$status['state']) }}</h2>
        @if ($preview)
            <dl><dt>{{ __('ui.jobs.title') }}</dt><dd>{{ $preview->job_title }}</dd><dt>{{ __('ui.jobs.company') }}</dt><dd>{{ $preview->company_name }}</dd><dt>{{ __('applications.summary_submitted') }}</dt><dd>{{ \App\Support\VietnamTime::format($preview->submitted_at) }}</dd></dl>
        @elseif ($status['state'] === 'none')<p>{{ __('legal.not_found') }}</p>@endif
        @if ($preview && in_array($status['state'], ['none', 'failed'], true))
            <p>{{ __('legal.warning') }}</p>
            <form method="post" action="{{ route($status['state'] === 'failed' ? 'legal-deletions.retry' : 'legal-deletions.submit', $id) }}">
                @csrf
                <label for="legal-basis">{{ __('legal.basis') }}</label><select id="legal-basis" name="basis" required><option value="">—</option>@foreach (__('legal.bases') as $value => $label)<option value="{{ $value }}" @selected($status['active']?->basis === $value)>{{ $label }}</option>@endforeach</select>
                <label for="legal-ticket">{{ __('legal.ticket') }}</label><input id="legal-ticket" name="external_ticket" required maxlength="48" value="{{ $status['active']?->external_ticket }}" aria-describedby="legal-ticket-help"><p id="legal-ticket-help">{{ __('legal.ticket_help') }}</p>
                <label><input type="checkbox" name="identity_confirmed" value="1" required> {{ __('legal.identity') }}</label>
                <label for="legal-confirm">{{ __('legal.confirm_ulid') }}</label><input id="legal-confirm" name="confirm_ulid" required maxlength="26" autocomplete="off">
                <label for="legal-code">{{ __('legal.code') }}</label><input id="legal-code" name="code" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                <button class="button button-primary" type="submit" @disabled(! $enabled)>{{ __($status['state'] === 'failed' ? 'legal.retry' : 'legal.submit') }}</button>
            </form>
        @endif
    @endif
    <p>{{ __('legal.backup') }}</p><a href="/app">{{ __('maintenance.open_app') }}</a>
</section>
</x-public-layout>
