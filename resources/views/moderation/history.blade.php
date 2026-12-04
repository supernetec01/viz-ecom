<h2>{{ __('reports.history') }}</h2>
<table><thead><tr><th>{{ __('reports.moderation') }}</th><th>{{ __('reports.reason') }}</th><th>{{ __('reports.actor') }}</th><th>{{ __('reports.created_at') }}</th></tr></thead>
<tbody>@foreach ($history as $entry)<tr>
    <td>{{ __('reports.actions.'.$entry->action) }}</td><td>{{ __('reports.action_reasons.'.$entry->reason) }}</td>
    <td>#{{ $entry->actor_id }}</td><td>{{ \App\Support\VietnamTime::format($entry->created_at) }}</td>
</tr>@endforeach</tbody></table>
