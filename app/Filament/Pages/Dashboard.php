<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\Gate;

class Dashboard extends BaseDashboard
{
    public function mount(): void
    {
        if (Gate::allows('viewEmployerDashboard')) {
            $this->redirect(EmployerDashboardPage::getUrl());
        }
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ! Gate::allows('viewEmployerDashboard');
    }
}
