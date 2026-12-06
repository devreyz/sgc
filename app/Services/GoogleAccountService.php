<?php

namespace App\Services;

use App\Exceptions\AccountProofRequiredException;
use App\Models\OAuthAccount;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GoogleAccountService
{
    public function resolve(
        string $intent,
        string $subject,
        ?string $email,
        ?User $currentUser,
        int|string|null $expectedUserId,
        bool $emailAuthoritative = true,
    ): array {
        return DB::transaction(function () use ($intent, $subject, $email, $currentUser, $expectedUserId, $emailAuthoritative) {
            $account = OAuthAccount::query()
                ->where('provider', 'google')
                ->where('provider_subject', $subject)
                ->lockForUpdate()
                ->first();

            if ($account) {
                $user = User::query()->whereKey($account->user_id)->lockForUpdate()->firstOrFail();

                if (in_array($intent, ['link', 'reauth'], true)
                    && ((int) $expectedUserId !== (int) $currentUser?->id || (int) $user->id !== (int) $currentUser?->id)) {
                    throw new RuntimeException('Google account belongs to another user.');
                }
            } elseif ($intent === 'link') {
                if (! $currentUser
                    || (int) $expectedUserId !== (int) $currentUser->id
                    || ! $currentUser->recentlyAuthenticated()) {
                    throw new RuntimeException('Recent authentication required.');
                }

                if ($currentUser->oauthAccounts()->where('provider', 'google')->exists()) {
                    throw new RuntimeException('Google already linked.');
                }

                $user = $currentUser;
                $account = new OAuthAccount;
            } elseif ($intent === 'reauth' && $currentUser && $expectedUserId === $currentUser->id
                && $currentUser->google_id === $subject && ! $currentUser->oauthAccounts()->where('provider', 'google')->exists()) {
                $user = $currentUser;
                $account = new OAuthAccount;
            } elseif ($intent === 'login') {
                $user = User::query()->where('google_id', $subject)->lockForUpdate()->first();

                if (! $user) {
                    $user = $this->authorizedUserForGoogleEmail($email, $subject, $emailAuthoritative);
                    $account = new OAuthAccount;
                }
            } else {
                throw new RuntimeException('Google account is not linked.');
            }

            if (! $user->status) {
                throw new RuntimeException('Inactive user.');
            }

            $hasActiveMembership = $user->isSuperAdmin() || TenantUser::query()
                ->where('user_id', $user->id)
                ->where('status', true)
                ->exists();
            if (! $hasActiveMembership) {
                throw new RuntimeException('No active membership.');
            }

            $account->forceFill([
                'user_id' => $user->id,
                'provider' => 'google',
                'provider_subject' => $subject,
                'provider_email' => $email,
                'provider_email_verified' => true,
                'linked_at' => $account->linked_at ?? now(),
                'last_used_at' => now(),
            ])->save();

            if ($emailAuthoritative && blank($user->email_verified_at)) {
                $user->forceFill(['email_verified_at' => now()])->saveQuietly();
            }

            return [$user, $account];
        });
    }

    /**
     * Resolves the first Google sign-in only when the organization has already
     * authorized the exact account through an active TenantUser membership or
     * through the global super administrator role.
     *
     * The verified Google e-mail is an identifier here, never an authorization
     * on its own: an unrelated global User with the same e-mail remains blocked.
     */
    private function authorizedUserForGoogleEmail(?string $email, string $subject, bool $emailAuthoritative): User
    {
        $email = mb_strtolower(trim((string) $email));

        if ($email === '') {
            throw new AccountProofRequiredException('Missing verified Google email.');
        }

        if (! $emailAuthoritative) {
            throw new AccountProofRequiredException('Explicit account linking is required for this email provider.');
        }

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->lockForUpdate()
            ->first();

        if (! $user) {
            throw new AccountProofRequiredException('Google email is not pre-authorized.');
        }

        if (filled($user->google_id) && ! hash_equals((string) $user->google_id, $subject)) {
            throw new AccountProofRequiredException('Google subject does not match the legacy binding.');
        }

        $hasDifferentGoogleAccount = OAuthAccount::query()
            ->where('user_id', $user->id)
            ->where('provider', 'google')
            ->where('provider_subject', '!=', $subject)
            ->lockForUpdate()
            ->exists();
        if ($hasDifferentGoogleAccount) {
            throw new AccountProofRequiredException('Google account already belongs to another identity.');
        }

        $authorized = $user->isSuperAdmin() || TenantUser::query()
            ->where('user_id', $user->id)
            ->where('status', true)
            ->lockForUpdate()
            ->exists();
        if (! $authorized) {
            throw new AccountProofRequiredException('No active organization authorization.');
        }

        return $user;
    }
}
