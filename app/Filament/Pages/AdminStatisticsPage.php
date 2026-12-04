<?php

namespace App\Filament\Pages;

use App\Services\AdminStatistics;
use App\Support\StatisticsMonths;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class AdminStatisticsPage extends Page
{
    protected static ?string $slug = 'thong-ke';

    protected string $view = 'filament.pages.admin-statistics';

    public mixed $fromMonth = null;

    public mixed $untilMonth = null;

    #[Locked]
    public string $appliedFrom = '';

    #[Locked]
    public string $appliedUntil = '';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAdminStatistics');
    }

    public static function getNavigationLabel(): string
    {
        return __('statistics.title');
    }

    public function getTitle(): string
    {
        return __('statistics.title');
    }

    public function mount(): void
    {
        Gate::authorize('viewAdminStatistics');
        $this->fromMonth = $this->untilMonth = CarbonImmutable::now('Asia/Ho_Chi_Minh')->format('Y-m');
        $this->appliedFrom = $this->appliedUntil = $this->fromMonth;
    }

    public function hydrate(): void
    {
        Gate::authorize('viewAdminStatistics');
    }

    #[Exposed]
    public function refreshStatistics(): void
    {
        Gate::authorize('viewAdminStatistics');
        $this->resetValidation();
        StatisticsMonths::range($this->fromMonth, $this->untilMonth);
        $this->appliedFrom = $this->fromMonth;
        $this->appliedUntil = $this->untilMonth;
    }

    protected function getViewData(): array
    {
        return ['statistics' => app(AdminStatistics::class)->report(auth()->user(), $this->appliedFrom, $this->appliedUntil)];
    }
}
