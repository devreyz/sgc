<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Models\TenantUser;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrowserPush;
use App\Support\NotificationEventCatalog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class SendWebPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(
        public readonly int $userId,
        public readonly int $tenantId,
        public readonly string $notificationId,
        public readonly array $payload,
    ) {
        $this->onQueue('notifications');
    }

    public function handle(): void
    {
        if (! BrowserPush::configured()) {
            return;
        }

        if (! Schema::hasColumn('push_subscriptions', 'session_hash')) {
            return;
        }

        $user = User::query()->whereKey($this->userId)->where('status', true)->first();
        if (! $user
            || ! TenantUser::query()->forTenant($this->tenantId)->active()->where('user_id', $this->userId)->exists()) {
            return;
        }

        $tenantSlug = Tenant::query()->whereKey($this->tenantId)->where('active', true)->value('slug');
        $record = $user->notifications()
            ->where('data->tenant_id', $this->tenantId)->find($this->notificationId);
        if (! $tenantSlug || ! $record || ! (NotificationEventCatalog::get((string) ($record->data['event_key'] ?? ''))['pushAllowed'] ?? false)) {
            return;
        }

        $webPush = new WebPush(['VAPID' => config('notifications.vapid')], timeout: 7, clientOptions: ['allow_redirects' => false]);
        $priority = $record->data['priority'] ?? 'normal';
        $body = json_encode([
            'title' => config('brand.name'),
            'body' => 'Você tem uma nova notificação.',
            'tag' => 'sgc-'.$this->notificationId,
            'url' => route('notifications.open', ['tenant' => $tenantSlug, 'notification' => $this->notificationId], false),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        PushSubscription::query()
            ->active()
            ->where('user_id', $this->userId)
            ->whereNotNull('session_hash')
            ->eachById(function (PushSubscription $stored) use ($webPush, $body, $priority) {
                if (! BrowserPush::trustedEndpoint($stored->endpoint)) {
                    $stored->update(['revoked_at' => now()]);

                    return;
                }
                try {
                    $subscription = Subscription::create([
                        'endpoint' => $stored->endpoint,
                        'publicKey' => $stored->public_key,
                        'authToken' => $stored->auth_token,
                        'contentEncoding' => $stored->content_encoding,
                    ]);

                    $report = $webPush->sendOneNotification($subscription, $body, [
                        'TTL' => $priority === 'critical' ? 86400 : 14400,
                        'urgency' => in_array($priority, ['high', 'critical'], true) ? 'high' : 'normal',
                    ]);

                    if ($report->isSuccess()) {
                        $stored->forceFill(['failure_count' => 0, 'last_used_at' => now(), 'last_failure_at' => null])->save();

                        return;
                    }

                    $failures = $stored->failure_count + 1;
                    $stored->forceFill([
                        'failure_count' => $failures,
                        'last_failure_at' => now(),
                        'revoked_at' => $report->isSubscriptionExpired() || $failures >= config('notifications.subscription_failures_before_revoke', 3) ? now() : null,
                    ])->save();
                } catch (\Throwable $exception) {
                    $failures = $stored->failure_count + 1;
                    $stored->forceFill([
                        'failure_count' => $failures,
                        'last_failure_at' => now(),
                        'revoked_at' => $failures >= config('notifications.subscription_failures_before_revoke', 3) ? now() : null,
                    ])->save();
                    Log::warning('Falha ao enviar Web Push.', [
                        'subscription_id' => $stored->id,
                        'notification_id' => $this->notificationId,
                        'exception_class' => $exception::class,
                    ]);
                }
            });
    }
}
