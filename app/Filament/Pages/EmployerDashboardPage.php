<?php

namespace App\Filament\Pages;

use App\Services\EmployerDashboard;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\WithPagination;

class EmployerDashboardPage extends Page
{
    use WithPagination;

    protected static ?string $slug = 'tong-quan-tuyen-dung';

    protected static ?int $navigationSort = -2;

    protected string $view = 'filament.pages.employer-dashboard';

    public static function canAccess(): bool
    {
        return Gate::allows('viewEmployerDashboard');
    }

    public static function getNavigationLabel(): string
    {
        return __('employer-dashboard.title');
    }

    public function getTitle(): string
    {
        return __('employer-dashboard.title');
    }

    public function mount(): void
    {
        Gate::authorize('viewEmployerDashboard');
    }

    public function hydrate(): void
    {
        Gate::authorize('viewEmployerDashboard');
    }

    protected function getViewData(): array
    {
        $page = Validator::make(['page' => $this->getPage()], ['page' => ['required', 'integer', 'min:1', 'max:1000000']])->validate()['page'];

        return ['overview' => app(EmployerDashboard::class)->report(auth()->user(), (int) $page)];
    }
}
