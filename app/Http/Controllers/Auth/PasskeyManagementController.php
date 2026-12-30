<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Passkeys\GenerateSecureRegistrationOptions;
use App\Actions\Passkeys\StoreSecurePasskey;
use App\Actions\Passkeys\VerifySecurePasskey;
use App\Http\Controllers\Controller;
use App\Http\Requests\SecurePasskeyRegistrationRequest;
use App\Http\Requests\SecurePasskeyVerificationRequest;
use App\Models\Passkey;
use App\Services\IdentityConfirmation;
use App\Services\SecurityAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;

class PasskeyManagementController extends Controller
{
    public function reauthenticationOptions(
        Request $request,
        GenerateVerificationOptions $generate,
    ): JsonResponse {
        $options = $generate($request->user());
        $request->session()->put('sgc.passkeys.authentication', [
            'purpose' => 'reauthentication',
            'user_id' => $request->user()->id,
            'options' => WebAuthn::toJson($options),
            'expires_at' => now()->addSeconds((int) config('passkeys.challenge_ttl', 300))->timestamp,
        ]);

        return response()->json(['options' => WebAuthn::toBrowserArray($options)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function reauthenticate(
        SecurePasskeyVerificationRequest $request,
        VerifySecurePasskey $verify,
        SecurityAuditService $audit,
    ): JsonResponse {
        try {
            $passkey = $verify(
                $request->credential(),
                $request->verificationOptions('reauthentication'),
                $request->user(),
            );

            $request->user()->forceFill(['last_authenticated_at' => now()])->saveQuietly();
            $request->session()->regenerate();
            $request->session()->regenerateToken();
            IdentityConfirmation::confirm($request, $request->user());
            $audit->record('security_reauthenticated', 'success', [
                'actor_user_id' => $request->user()->id,
                'target_user_id' => $request->user()->id,
                'context' => ['method' => 'passkey', 'passkey_id' => $passkey->id],
            ], $request);

            return response()->json([
                'message' => 'Identidade confirmada.',
                'csrf_token' => $request->session()->token(),
                'redirect' => IdentityConfirmation::destination($request),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $audit->record('webauthn_failed', 'denied', [
                'actor_user_id' => $request->user()->id,
                'context' => ['stage' => 'reauthentication'],
            ], $request);

            return response()->json(['message' => 'Nao foi possivel confirmar sua identidade.'], 422);
        }
    }

    public function options(Request $request, GenerateSecureRegistrationOptions $generate): JsonResponse
    {
        $this->authorize('manageOwn', Passkey::class);
        $options = $generate($request->user());
        $request->session()->put('sgc.passkeys.registration', [
            'purpose' => 'management',
            'user_id' => $request->user()->id,
            'options' => WebAuthn::toJson($options),
            'expires_at' => now()->addSeconds((int) config('passkeys.challenge_ttl', 300))->timestamp,
        ]);

        return response()->json(['options' => WebAuthn::toBrowserArray($options)]);
    }

    public function store(
        SecurePasskeyRegistrationRequest $request,
        StoreSecurePasskey $store,
        SecurityAuditService $audit,
    ): JsonResponse {
        $this->authorize('manageOwn', Passkey::class);
        try {
            $options = $request->registrationOptions('management');
            $context = $request->ceremonyContext();

            if ((int) ($context['user_id'] ?? 0) !== (int) $request->user()->id) {
                throw new \RuntimeException('Ceremony owner mismatch.');
            }

            $passkey = DB::transaction(fn () => $store(
                $request->user(),
                $request->string('name')->toString(),
                $request->credential(),
                $options,
            ));

            $request->session()->regenerate();
            $request->session()->regenerateToken();
            $audit->record('passkey_registered', 'success', [
                'actor_user_id' => $request->user()->id,
                'target_user_id' => $request->user()->id,
                'context' => ['passkey_id' => $passkey->id],
            ], $request);

            return response()->json([
                'message' => 'Passkey adicionada com sucesso.',
                'csrf_token' => $request->session()->token(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $audit->record('webauthn_failed', 'denied', [
                'actor_user_id' => $request->user()->id,
                'context' => ['stage' => 'registration'],
            ], $request);

            return response()->json(['message' => 'Nao foi possivel cadastrar a passkey.'], 422);
        }
    }

    public function revoke(Request $request, Passkey|string $passkeyId, SecurityAuditService $audit): JsonResponse
    {
        $record = $this->resolveOwnedPasskey($request, $passkeyId);
        if (! $record) {
            return response()->json(['message' => 'Passkey não encontrada ou já removida.'], 404);
        }
        $this->authorize('revoke', $record);

        if ($record->revoked_at) {
            return response()->json(['message' => 'Esta passkey já foi revogada.'], 422);
        }

        if ($this->isLastLoginMethod($request, $record)) {
            return response()->json([
                'message' => 'Adicione outro método de acesso (outra passkey ou conta Google/Yahoo) antes de revogar esta passkey.',
            ], 422);
        }

        $record->forceFill([
            'revoked_at' => now(),
            'revoked_by_user_id' => $request->user()->id,
            'revocation_reason' => 'Revogada pelo titular',
        ])->save();

        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $audit->record('passkey_revoked', 'success', [
            'actor_user_id' => $request->user()->id,
            'target_user_id' => $request->user()->id,
            'context' => ['passkey_id' => $record->id],
        ], $request);

        return response()->json([
            'message' => 'Passkey revogada com sucesso.',
            'csrf_token' => $request->session()->token(),
        ]);
    }

    public function destroy(Request $request, Passkey|string $passkeyId, SecurityAuditService $audit): JsonResponse
    {
        $record = $this->resolveOwnedPasskey($request, $passkeyId);
        if (! $record) {
            return response()->json(['message' => 'Passkey não encontrada ou já excluída.'], 404);
        }
        $this->authorize('delete', $record);

        if ($this->isLastLoginMethod($request, $record)) {
            return response()->json([
                'message' => 'Adicione outro método de acesso antes de excluir sua única passkey ativa.',
            ], 422);
        }

        $deletedId = (string) $record->id;
        $wasRevoked = filled($record->revoked_at);
        $record->delete();

        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $audit->record('passkey_deleted', 'success', [
            'actor_user_id' => $request->user()->id,
            'target_user_id' => $request->user()->id,
            'context' => ['passkey_id' => $deletedId, 'was_revoked' => $wasRevoked],
        ], $request);

        return response()->json([
            'message' => 'Passkey excluída permanentemente.',
            'csrf_token' => $request->session()->token(),
        ]);
    }

    private function resolveOwnedPasskey(Request $request, Passkey|string $passkeyId): ?Passkey
    {
        $id = $passkeyId instanceof Passkey ? (string) $passkeyId->getKey() : trim($passkeyId);
        if ($id === '') {
            return null;
        }

        return Passkey::withoutGlobalScope('usable')
            ->where('user_id', $request->user()->id)
            ->whereKey($id)
            ->first();
    }

    private function isLastLoginMethod(Request $request, Passkey $record): bool
    {
        $isActive = ! $record->revoked_at
            && (! $record->expires_at || $record->expires_at->isFuture());

        if (! $isActive) {
            return false;
        }

        $activePasskeys = Passkey::query()->where('user_id', $request->user()->id)->count();
        $hasOAuth = $request->user()->oauthAccounts()->exists();

        return $activePasskeys <= 1 && ! $hasOAuth;
    }
}
