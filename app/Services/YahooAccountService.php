<?php

namespace App\Services;

use App\Exceptions\AccountProofRequiredException;
use App\Models\OAuthAccount;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\User as SocialiteUser;

final class YahooAccountService
{
    public function link(User $actor, SocialiteUser $identity): void
    {
        $subject = (string) $identity->getId();
        $email = mb_strtolower(trim((string) $identity->getEmail()));
        if (blank($subject) || strlen($subject) > 191 || ! $this->isVerifiedEmail($identity, $email)) {
            throw new AccountProofRequiredException('Yahoo identity must be verified.');
        }

        DB::transaction(function () use ($actor, $subject, $email): void {
            $user = User::query()->lockForUpdate()->find($actor->id);
            if (! $user?->status || ! $user->recentlyAuthenticated()) {
                throw new AccountProofRequiredException('Yahoo linking requires recent authentication.');
            }
            $account = $user->oauthAccounts()->where('provider', 'yahoo')->lockForUpdate()->first();
            if ($account && ! hash_equals($account->provider_subject, $subject)) {
                throw new AccountProofRequiredException('A different Yahoo identity is already linked.');
            }
            if (OAuthAccount::query()->where('provider', 'yahoo')->where('provider_subject', $subject)
                ->where('user_id', '!=', $user->id)->exists()) {
                throw new AccountProofRequiredException('Yahoo identity belongs to another user.');
            }

            ($account ?? new OAuthAccount)->fill([
                'provider' => 'yahoo',
                'user_id' => $user->id,
                'provider_subject' => $subject,
                'provider_email' => $email,
                'provider_email_verified' => true,
                'linked_at' => $account?->linked_at ?? now(),
            ])->save();
        }, 3);
    }

    public function resolve(SocialiteUser $identity): User
    {
        $subject = (string) $identity->getId();
        $email = mb_strtolower(trim((string) $identity->getEmail()));
        $verified = $this->isVerifiedEmail($identity, $email);

        if (blank($subject) || strlen($subject) > 191) {
            throw new AccountProofRequiredException('Missing or invalid Yahoo subject.');
        }

        return DB::transaction(function () use ($subject, $email, $verified): User {
            $account = OAuthAccount::query()->where('provider', 'yahoo')
                ->where('provider_subject', $subject)->lockForUpdate()->first();

            if ($account) {
                // A returning identity is bound by subject even if its e-mail changes.
                if (! hash_equals($account->provider_subject, $subject)) {
                    throw new AccountProofRequiredException('Yahoo subject does not match the stored identity.');
                }
                $user = User::query()->whereKey($account->user_id)->lockForUpdate()->first();
            } else {
                if (! $verified || ! in_array(Str::afterLast($email, '@'), ['yahoo.com', 'yahoo.com.br', 'ymail.com', 'rocketmail.com'], true)) {
                    throw new AccountProofRequiredException('Yahoo email is not verified.');
                }

                $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                if ($user?->oauthAccounts()->where('provider', 'yahoo')->exists()) {
                    throw new AccountProofRequiredException('A different Yahoo identity is already linked.');
                }
                $account = new OAuthAccount;
            }

            if (! $user?->status || (! $user->isSuperAdmin() && ! TenantUser::query()
                ->where('user_id', $user->id)->where('status', true)
                ->whereHas('tenant', fn ($query) => $query->where('active', true))->exists())) {
                throw new AccountProofRequiredException('Yahoo sign-in requires an active, authorized user.');
            }

            if ($verified && $email === mb_strtolower((string) $user->email) && ! $user->email_verified_at) {
                $user->email_verified_at = now();
            }
            $user->last_authenticated_at = now();
            $user->saveQuietly();
            $account->fill([
                'user_id' => $user->id,
                'provider' => 'yahoo',
                'provider_subject' => $subject,
                'provider_email' => $verified ? $email : null,
                'provider_email_verified' => $verified,
                'linked_at' => $account->linked_at ?? now(),
                'last_used_at' => now(),
            ])->save();

            return $user;
        }, 3);
    }

    private function isVerifiedEmail(SocialiteUser $identity, string $email): bool
    {
        return in_array($identity->getRaw()['email_verified'] ?? null, [true, 'true'], true)
            && strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
