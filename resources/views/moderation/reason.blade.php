<label>{{ __('reports.reason') }}
    <select name="reason" required>
        <option value="">{{ __('reports.choose_reason') }}</option>
        @foreach ($reasons ?? \App\Services\ReportModeration::REASONS as $reason)
            <option value="{{ $reason }}">{{ __('reports.action_reasons.'.$reason) }}</option>
        @endforeach
    </select>
</label>
<p>{{ __('reports.reason_required') }}</p>
