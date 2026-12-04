<?php

namespace App\Services;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class MaintenanceAlerts
{
    public function retention(): void
    {
        foreach (User::query()->where('role', 'admin')->where('status', 'active')->get(['id']) as $admin) {
            $message = Notification::make()->warning()->title(__('maintenance.retention_attention'))
                ->body(__('maintenance.retention_attention_body'))
                ->actions([Action::make('review')->label(__('maintenance.review'))->url(url('/app/xoa-ho-so-can-xu-ly'))])->toDatabase();
            $message->data['retention_group'] = 'maintenance_alert';
            $admin->notifyNow($message);
        }
    }
}
