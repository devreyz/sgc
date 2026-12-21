<?php

namespace App\Services;

use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Http\Request;

final class IdentityConfirmation
{
    public static function isAdministrator(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'super_admin']) || TenantUser::query()
            ->where('user_id', $user->id)->where('status', true)
            ->where(fn ($query) => $query->where('is_admin', true)->orWhereJsonContains('roles', 'admin'))
            ->whereHas('tenant', fn ($query) => $query->where('active', true))->exists();
    }

    public static function confirm(Request $request, User $user): void
    {
        $request->session()->put('identity.confirmation', [
            'user' => $user->id, 'at' => now()->timestamp, 'activity' => now()->timestamp,
        ]);
    }

    public static function fresh(Request $request, int $seconds): bool
    {
        $confirmation = $request->session()->get('identity.confirmation', []);

        return ($confirmation['user'] ?? null) === $request->user()?->id
            && (int) ($confirmation['at'] ?? 0) >= now()->timestamp - $seconds;
    }

    public static function current(Request $request): bool
    {
        $confirmation = $request->session()->get('identity.confirmation', []);

        return ($confirmation['user'] ?? null) === $request->user()?->id
            && (int) ($confirmation['at'] ?? 0) > 0;
    }

    public static function destination(Request $request): string
    {
        $path = $request->session()->pull('identity.return');

        return is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//')
            && ! str_contains($path, '\\') ? $path : route('home');
    }
}
