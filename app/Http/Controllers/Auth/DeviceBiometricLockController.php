<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\DeviceBiometricKey;
use App\Services\DeviceBiometricLockService;
use App\Services\IdentityConfirmation;
use App\Services\SecurityAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class DeviceBiometricLockController extends Controller
{
    public const MAX_ACTIVE_KEYS_PER_USER = 10;

    public const CHALLENGE_TTL_SECONDS = 120;

    private const SESSION_KEY = 'sgc.identity.device_lock';

    public function register(
        Request $request,
        DeviceBiometricLockService $service,
        SecurityAuditService $audit,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user?->status, 403);

        if (! IdentityConfirmation::current($request) && ! $user->recentlyAuthenticated()) {
            return response()->json([
                'message' => 'Confirme sua identidade antes de ativar o desbloqueio deste aparelho.',
            ], 423)->header('Cache-Control', 'no-store, private');
        }

        $validated = $request->validate([
            'key_id' => ['required', 'string', 'regex:/\A[a-f0-9]{16,64}\z/'],
            'public_key_spki' => ['required', 'string', 'max:512'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $pem = $service->normalizeSpkiToPem($validated['public_key_spki']);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        $keyId = $validated['key_id'];
        $deviceName = isset($validated['device_name']) ? trim($validated['device_name']) : null;
        if ($deviceName === '') {
            $deviceName = null;
        }

        $existing = DeviceBiometricKey::query()->where('key_id', $keyId)->first();
        if ($existing && (int) $existing->user_id !== (int) $user->id) {
            return response()->json([
                'message' => 'Esta chave já está vinculada a outra conta.',
            ], 403)->header('Cache-Control', 'no-store, private');
        }

        if ($existing && trim($existing->public_key_pem) !== trim($pem)) {
            return response()->json([
                'message' => 'A chave pública não corresponde ao identificador do aparelho.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        $created = false;
        $key = DB::transaction(function () use ($user, $keyId, $pem, $deviceName, $existing, &$created): DeviceBiometricKey {
            if ($existing) {
                $existing->forceFill([
                    'device_name' => $deviceName ?? $existing->device_name,
                    'revoked_at' => null,
                ])->save();

                return $existing;
            }

            $created = true;
            $model = DeviceBiometricKey::query()->create([
                'user_id' => $user->id,
                'key_id' => $keyId,
                'public_key_pem' => $pem,
                'device_name' => $deviceName,
                'platform' => 'android',
            ]);

            $activeIds = DeviceBiometricKey::query()
                ->active()
                ->where('user_id', $user->id)
                ->orderByDesc('last_used_at')
                ->orderByDesc('id')
                ->pluck('id');

            if ($activeIds->count() > self::MAX_ACTIVE_KEYS_PER_USER) {
                DeviceBiometricKey::query()
                    ->whereIn('id', $activeIds->slice(self::MAX_ACTIVE_KEYS_PER_USER)->values())
                    ->update(['revoked_at' => now()]);
            }

            return $model;
        });

        $audit->record('device_lock_registered', 'success', [
            'actor_user_id' => $user->id,
            'target_user_id' => $user->id,
            'context' => ['device_key_id' => $key->id, 'platform' => 'android'],
        ], $request);

        return response()->json([
            'enrolled' => true,
            'key_id' => $key->key_id,
        ], $created ? 201 : 200)->header('Cache-Control', 'no-store, private');
    }

    public function challenge(Request $request, DeviceBiometricLockService $service): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->status, 403);

        $validated = $request->validate([
            'key_id' => ['required', 'string', 'regex:/\A[a-f0-9]{16,64}\z/'],
        ]);

        $key = DeviceBiometricKey::query()
            ->active()
            ->where('user_id', $user->id)
            ->where('key_id', $validated['key_id'])
            ->first();

        if (! $key) {
            return response()->json([
                'code' => 'DEVICE_LOCK_NOT_ENROLLED',
                'message' => 'Desbloqueio rápido não está ativo neste aparelho.',
            ], 404)->header('Cache-Control', 'no-store, private');
        }

        $challenge = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->id,
            'key_id' => $key->key_id,
            'challenge' => $challenge,
            'expires_at' => now()->addSeconds(self::CHALLENGE_TTL_SECONDS)->timestamp,
        ]);

        return response()->json([
            'key_id' => $key->key_id,
            'challenge' => $challenge,
            'payload' => $service->buildPayload((int) $user->id, $key->key_id, $challenge),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function verify(
        Request $request,
        DeviceBiometricLockService $service,
        SecurityAuditService $audit,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user?->status, 403);

        $validated = $request->validate([
            'key_id' => ['required', 'string', 'regex:/\A[a-f0-9]{16,64}\z/'],
            'signature' => ['required', 'string', 'max:512'],
        ]);

        $ceremony = $request->session()->pull(self::SESSION_KEY);
        $keyId = $validated['key_id'];
        $challenge = is_array($ceremony) ? (string) ($ceremony['challenge'] ?? '') : '';

        $validCeremony = is_array($ceremony)
            && (int) ($ceremony['user_id'] ?? 0) === (int) $user->id
            && hash_equals((string) ($ceremony['key_id'] ?? ''), $keyId)
            && (int) ($ceremony['expires_at'] ?? 0) >= now()->timestamp
            && $challenge !== '';

        $key = $validCeremony
            ? DeviceBiometricKey::query()->active()->where('user_id', $user->id)->where('key_id', $keyId)->first()
            : null;

        $verified = $key !== null && $service->verifySignature(
            $key,
            $service->buildPayload((int) $user->id, $key->key_id, $challenge),
            $validated['signature'],
        );

        if (! $verified) {
            $audit->record('device_lock_failed', 'denied', [
                'actor_user_id' => $user->id,
                'target_user_id' => $user->id,
                'context' => ['stage' => 'verify'],
            ], $request);

            return response()->json([
                'message' => 'Não foi possível confirmar sua identidade com a biometria deste aparelho.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        $key->forceFill(['last_used_at' => now()])->saveQuietly();
        $user->forceFill(['last_authenticated_at' => now()])->saveQuietly();
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        IdentityConfirmation::confirm($request, $user);

        $audit->record('security_reauthenticated', 'success', [
            'actor_user_id' => $user->id,
            'target_user_id' => $user->id,
            'context' => ['method' => 'device_lock', 'device_key_id' => $key->id],
        ], $request);

        return response()->json([
            'message' => 'Identidade confirmada.',
            'csrf_token' => $request->session()->token(),
            'redirect' => IdentityConfirmation::destination($request),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function destroy(
        Request $request,
        DeviceBiometricKey $deviceBiometricKey,
        SecurityAuditService $audit,
    ): JsonResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user && (int) $deviceBiometricKey->user_id === (int) $user->id, 403);

        $deviceBiometricKey->forceFill(['revoked_at' => now()])->save();
        $audit->record('device_lock_revoked', 'success', [
            'actor_user_id' => $user->id,
            'target_user_id' => $user->id,
            'context' => ['device_key_id' => $deviceBiometricKey->id],
        ], $request);

        if ($request->expectsJson()) {
            return response()->json(['revoked' => true])->header('Cache-Control', 'no-store, private');
        }

        return redirect()->route('security.index')
            ->with('status', 'Desbloqueio rápido removido deste aparelho.');
    }
}
