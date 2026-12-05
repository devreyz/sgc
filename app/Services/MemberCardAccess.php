<?php

namespace App\Services;

use App\Models\Associate;
use App\Models\MemberCardCredential;
use App\Models\MemberCardSession;
use App\Support\CampoDot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class MemberCardAccess
{
    public function issue(Associate $associate, int $actor): array
    {
        return DB::transaction(function () use ($associate, $actor) {
            Associate::withoutGlobalScope('tenant')->whereKey($associate->id)->where('tenant_id', $associate->tenant_id)->lockForUpdate()->firstOrFail();
            $previous = MemberCardCredential::where('associate_id', $associate->id)->where('tenant_id', $associate->tenant_id)->whereNull('revoked_at')->get();
            foreach ($previous as $credential) {
                $this->revoke($credential);
            }
            $associate->forceFill(['validation_token' => bin2hex(random_bytes(32))])->save();
            $identifier = bin2hex(random_bytes(32));
            $code = CampoDot::generate();
            $credential = MemberCardCredential::create([
                'tenant_id' => $associate->tenant_id, 'associate_id' => $associate->id,
                'identifier' => $identifier, 'code_hash' => CampoDot::hash($identifier, $code), 'issued_by' => $actor,
            ]);
            app(SecurityAuditService::class)->record('member_card.issued', 'success', [
                'tenant_id' => $associate->tenant_id, 'associate_id' => $associate->id, 'actor_user_id' => $actor,
            ]);

            return [$credential, $code];
        });
    }

    public function revoke(MemberCardCredential $credential): void
    {
        DB::transaction(function () use ($credential) {
            $locked = MemberCardCredential::whereKey($credential->id)->lockForUpdate()->firstOrFail();
            $locked->update(['revoked_at' => now()]);
            $locked->sessions()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            app(SecurityAuditService::class)->record('member_card.revoked', 'success', [
                'tenant_id' => $locked->tenant_id, 'associate_id' => $locked->associate_id,
            ]);
        });
    }

    public function authenticate(Request $request, string $identifier, string $code, ?string $urlHash = null): ?string
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $identifier) || strlen($code) > 8) {
            return null;
        }
        $ip = app(SecurityAuditService::class)->hashIp($request->ip());
        $origin = hash('sha256', $identifier.'|'.$ip);
        foreach (['member-ip:'.$ip, 'member-origin:'.$origin] as $key) {
            if (RateLimiter::tooManyAttempts($key, 5)) {
                return null;
            }
            RateLimiter::hit($key, 900);
        }

        return DB::transaction(function () use ($request, $identifier, $code, $urlHash, $ip) {
            $credential = MemberCardCredential::where('identifier', $identifier)->lockForUpdate()->first();
            $valid = false;
            if ($credential && ! $credential->revoked_at && ! $credential->blocked_until?->isFuture()
                && $credential->tenant?->active && $credential->associate
                && (int) $credential->associate->tenant_id === (int) $credential->tenant_id) {
                $optical = CampoDot::isOpticalHash($credential->code_hash);
                $validUrl = (! $optical && config('campodot.legacy_login', false)) || ($optical && $urlHash !== null && preg_match('/\A[a-f0-9]{64}\z/', $urlHash) && hash_equals(CampoDot::urlHash($identifier), $urlHash));
                $valid = $validUrl && CampoDot::verify($identifier, $code, $credential->code_hash);
            }
            if (! $valid) {
                if ($credential && ! $credential->revoked_at && ! $credential->blocked_until?->isFuture()) {
                    $failures = $credential->failures + 1;
                    $credential->update(['failures' => $failures,
                        'blocked_until' => $failures >= 5 ? now()->addMinutes(min(1440, 15 * (2 ** min(6, intdiv($failures - 5, 5))))) : null]);
                }
                app(SecurityAuditService::class)->record('member_card.login', 'failure', [
                    'tenant_id' => $credential?->tenant_id, 'associate_id' => $credential?->associate_id,
                ], $request);

                return null;
            }
            $credential->update(['failures' => 0, 'blocked_until' => null]);
            $token = bin2hex(random_bytes(32));
            MemberCardSession::create(['member_card_credential_id' => $credential->id,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(8), 'ip_hash' => $ip]);
            app(SecurityAuditService::class)->record('member_card.login', 'success', [
                'tenant_id' => $credential->tenant_id, 'associate_id' => $credential->associate_id,
            ], $request);

            return $token;
        });
    }
}
