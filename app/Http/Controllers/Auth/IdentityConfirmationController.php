<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\IdentityConfirmation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class IdentityConfirmationController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        abort_unless($user?->status, 403);
        $hasPasskey = $user->passkeys()->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists();
        $hasDeviceLock = Schema::hasTable('device_biometric_keys')
            && $user->deviceBiometricKeys()->active()->exists();
        $providers = $user->oauthAccounts()->pluck('provider');
        $hasGoogle = filled(config('services.google.client_id')) && ($providers->contains('google') || filled($user->google_id));
        $hasYahoo = YahooAuthController::configured() && $providers->contains('yahoo');

        return response()->view('auth.confirm-identity', [
            'hasPasskey' => $hasPasskey,
            'hasDeviceLock' => $hasDeviceLock,
            'hasGoogle' => $hasGoogle,
            'hasYahoo' => $hasYahoo,
            'userId' => (string) $user->getKey(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function lock(Request $request)
    {
        $user = $request->user();
        if (! $user?->status || ! IdentityConfirmation::isAdministrator($user)) {
            return response()->noContent();
        }

        $request->session()->forget('identity.confirmation');

        return response()->json(['confirmation_required' => true]);
    }

    public function status(Request $request)
    {
        if ($request->boolean('activity') && IdentityConfirmation::current($request)) {
            $request->session()->put('identity.confirmation.activity', now()->timestamp);
        }

        return response()->json([
            'confirmation_required' => ! IdentityConfirmation::current($request)
                && IdentityConfirmation::isAdministrator($request->user()),
        ])->header('Cache-Control', 'no-store, private');
    }
}
