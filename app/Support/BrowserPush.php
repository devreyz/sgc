<?php

namespace App\Support;

final class BrowserPush
{
    public static function configured(): bool
    {
        return config('notifications.webpush_enabled')
            && filled(config('notifications.vapid.subject'))
            && filled(config('notifications.vapid.publicKey'))
            && filled(config('notifications.vapid.privateKey'));
    }

    public static function trustedEndpoint(string $endpoint): bool
    {
        $url = parse_url($endpoint);
        $host = strtolower($url['host'] ?? '');

        return ($url['scheme'] ?? '') === 'https' && ! isset($url['user']) && ! isset($url['pass'])
            && (! isset($url['port']) || $url['port'] === 443)
            && (in_array($host, ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'], true)
                || str_ends_with($host, '.push.apple.com') || str_ends_with($host, '.notify.windows.com'));
    }
}
