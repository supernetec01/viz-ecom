<x-filament-panels::page>
    @vite('resources/css/statistics.css')
    <div class="admin-statistics">
        <form wire:submit="refreshStatistics" class="statistics-filters">
            <label>{{ __('statistics.from') }}<input type="month" wire:model="fromMonth" required></label>
            <label>{{ __('statistics.until') }}<input type="month" wire:model="untilMonth" required></label>
            <x-filament::button type="submit" wire:loading.attr="disabled">{{ __('statistics.apply') }}</x-filament::button>
            @error('from')<p role="alert">{{ $message }}</p>@enderror
            @error('until')<p role="alert">{{ $message }}</p>@enderror
        </form>
        <p role="status">{{ __('statistics.applied_range', ['from' => $appliedFrom, 'until' => $appliedUntil]) }}</p>
        <p>{{ __('statistics.timezone_help') }}</p>
        <div class="statistics-cards">
            @foreach (['opens', 'applications', 'revenue', 'gift', 'free_trial'] as $key)
                <x-filament::section>
                    <h2>{{ __('statistics.'.$key) }}</h2>
                    <strong class="statistics-number">{{ $key === 'revenue' ? \App\Support\Dong::format($statistics['total'][$key]) : number_format($statistics['total'][$key], 0, ',', '.') }}</strong>
                    @if (in_array($key, ['opens', 'applications', 'revenue'], true))<p>{{ __('statistics.'.$key.'_help') }}</p>@endif
                </x-filament::section>
            @endforeach
        </div>
        <x-filament::section :heading="__('statistics.monthly')">
            <div class="statistics-table-scroll"><table>
                <thead><tr>@foreach (['month', 'opens', 'applications', 'access_grant', 'job_boost', 'revenue', 'gift', 'free_trial'] as $key)<th>{{ __('statistics.'.$key) }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($statistics['months'] as $month => $row)<tr>
                    <th scope="row">{{ substr($month, 5, 2).'/'.substr($month, 0, 4) }}</th>
                    @foreach (['opens', 'applications', 'access_grant', 'job_boost', 'revenue', 'gift', 'free_trial'] as $key)<td>{{ in_array($key, ['access_grant', 'job_boost', 'revenue'], true) ? \App\Support\Dong::format($row[$key]) : number_format($row[$key], 0, ',', '.') }}</td>@endforeach
                </tr>@endforeach</tbody>
            </table></div>
        </x-filament::section>
        <div class="statistics-breakdowns">
            @foreach (['sources' => 'source_groups', 'statuses' => 'status_groups'] as $group => $labels)
                <x-filament::section :heading="__('statistics.'.$group)">
                    <table><thead><tr><th>{{ __('statistics.'.$group) }}</th><th>{{ __('statistics.count') }}</th></tr></thead>
                        <tbody>@foreach ($statistics[$group] as $key => $count)<tr><th scope="row">{{ __('statistics.'.$labels.'.'.$key) }}</th><td>{{ number_format($count, 0, ',', '.') }}</td></tr>@endforeach</tbody>
                    </table>
                    @if ($group === 'sources')<p>{{ __('statistics.source_help') }}</p>@endif
                </x-filament::section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
