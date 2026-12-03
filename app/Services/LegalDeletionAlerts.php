<?php

namespace App\Services;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class LegalDeletionAlerts
{
    public function send(string $kind, ?int $except = null): void
    {
        foreach (User::where('role', 'admin')->where('status', 'active')->when($except !== null, fn ($q) => $q->where('id', '<>', $except))->get(['id']) as $admin) {
            $notification = Notification::make()->warning()->title(__('legal.alert_'.$kind))->body(__('legal.alert_body'))
                ->actions([Action::make('review')->label(__('legal.title'))->url(url('/app/xoa-ho-so-phap-ly'))])->toDatabase();
            $notification->data['retention_group'] = 'maintenance_alert';
            $admin->notifyNow($notification);
        }
    }
}
