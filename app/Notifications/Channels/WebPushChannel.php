<?php

namespace App\Notifications\Channels;

use App\Jobs\SendWebPushNotification;
use App\Models\User;
use App\Notifications\TenantEventNotification;

final class WebPushChannel
{
    public function send(object $notifiable, TenantEventNotification $notification): void
    {
        if ($notifiable instanceof User) {
            SendWebPushNotification::dispatch($notifiable->id, $notification->tenantId(),
                (string) $notification->id, $notification->payload())->afterCommit();
        }
    }
}
