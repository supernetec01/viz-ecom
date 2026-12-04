<x-filament-panels::page>
    @vite('resources/css/employer-dashboard.css')
    <meta name="robots" content="noindex, nofollow">
    <div class="employer-overview">
        <div class="employer-overview-heading"><p>{{ __('employer-dashboard.intro') }}</p><x-filament::button wire:click="$refresh">{{ __('employer-dashboard.refresh') }}</x-filament::button></div>
        <div class="employer-overview-cards">
            <x-filament::section><p>{{ __('employer-dashboard.jobs') }}</p><strong>{{ number_format($overview['jobs'], 0, ',', '.') }}</strong></x-filament::section>
            <x-filament::section><p>{{ __('employer-dashboard.new') }}</p><strong>{{ number_format($overview['new_applications'], 0, ',', '.') }}</strong></x-filament::section>
        </div>
        <p class="employer-overview-help">{{ __('employer-dashboard.new_help') }}</p>
        <x-filament::section>
            @if ($overview['jobs'] === 0)<p>{{ __('employer-dashboard.empty') }}</p>@else
                <div class="employer-overview-scroll"><table>
                    <thead><tr>@foreach (['job', 'status', 'new', 'access', 'actions'] as $column)<th scope="col">{{ __('employer-dashboard.'.$column) }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($overview['rows'] as $row)
                        <tr wire:key="employer-job-{{ $row['id'] }}">
                            <td><b>{{ $row['title'] }}</b><small>{{ $row['company'] }}</small></td>
                            <td>{{ __('ui.jobs.states.'.$row['status']) }}</td><td>{{ $row['new_applications'] }}</td>
                            <td><b>{{ __('employer-dashboard.'.$row['access']['state']) }}</b>
                                @if ($row['access']['state'] === 'active')<small>{{ __('employer-dashboard.days', ['days' => $row['access']['days']]) }}</small>@endif
                                @if ($row['access']['state'] === 'scheduled')<small>{{ __('employer-dashboard.starts', ['time' => \App\Support\VietnamTime::format($row['access']['starts_at'])]) }}</small>@endif
                                @if ($row['access']['ends_at'])<small>{{ __('employer-dashboard.ends', ['time' => \App\Support\VietnamTime::format($row['access']['ends_at'])]) }}</small>@endif
                            </td>
                            <td><div class="employer-overview-actions">
                                <a href="{{ \App\Filament\Resources\ApplicationResource::getUrl('index', ['filters' => ['job_id' => ['value' => $row['id']]]]) }}">{{ __('employer-dashboard.applications') }}</a>
                                @if ($row['pending_order_id'])<a href="{{ route('access-orders.show', $row['pending_order_id']) }}">{{ __('employer-dashboard.pending') }}</a>
                                @elseif ($row['access']['state'] === 'locked')<form method="post" action="{{ route('access-orders.store', $row['id']) }}">@csrf<x-filament::button type="submit" size="sm">{{ __('employer-dashboard.request') }}</x-filament::button></form>@endif
                            </div></td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
                <nav class="employer-overview-pagination" aria-label="{{ __('employer-dashboard.title') }}">
                    <x-filament::button wire:click="previousPage" :disabled="$overview['page'] <= 1" color="gray">{{ __('employer-dashboard.previous') }}</x-filament::button>
                    <span>{{ __('employer-dashboard.page', ['page' => $overview['page'], 'last' => $overview['last_page']]) }}</span>
                    <x-filament::button wire:click="nextPage" :disabled="$overview['page'] >= $overview['last_page']" color="gray">{{ __('employer-dashboard.next') }}</x-filament::button>
                </nav>
            @endif
        </x-filament::section>
        <p class="employer-overview-help">{{ __('employer-dashboard.timing_help') }} {{ __('employer-dashboard.refresh_help') }}</p>
    </div>
</x-filament-panels::page>
