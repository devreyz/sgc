<?php

namespace App\Services;

use App\Models\MemberCardSession;
use App\Models\User;
use Illuminate\Http\Request;

final class MemberCardIdentity
{
    public const COOKIE = 'sgc_member_access';

    public function resolve(Request $request): ?MemberCardSession
    {
        return $this->resolveToken($request->cookie(self::COOKIE));
    }

    public function notificationAccount(?MemberCardSession $session): ?User
    {
        $credential = $session?->credential;
        $user = $credential?->associate?->user;

        return $user?->status && $user->belongsToTenant($credential->tenant_id) ? $user : null;
    }

    public function resolveToken(mixed $token): ?MemberCardSession
    {
        if (! is_string($token) || ! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return null;
        }
        $session = MemberCardSession::query()->with(['credential.associate', 'credential.tenant'])
            ->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->where('expires_at', '>', now())->first();
        $credential = $session?->credential;
        if (! $credential || $credential->revoked_at || ! $credential->associate || ! $credential->tenant?->active
            || (int) $credential->associate->tenant_id !== (int) $credential->tenant_id) {
            return null;
        }

        return $session;
    }
}
