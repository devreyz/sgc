<?php

namespace App\Policies;

use App\Models\MemberCardSession;
use App\Services\AssociativeContributions;
use App\Services\MemberCardPdf;
use App\Support\DocumentMask;

/** Explicit allowlist for the isolated member guard. Never authorize User/Spatie operations here. */
final class MemberCardReadPolicy
{
    public function allows(MemberCardSession $identity, string $section): bool
    {
        $credential = $identity->credential;
        if ($identity->revoked_at || ! $identity->expires_at || ! $identity->expires_at->isFuture()
            || ! $credential || $credential->revoked_at || ! $credential->tenant?->active
            || ! $credential->associate || (int) $credential->associate->tenant_id !== (int) $credential->tenant_id) {
            return false;
        }
        if (! in_array($section, ['overview', 'contributions', 'deliveries', 'services', 'payments', 'receipts', 'history', 'card'], true)) {
            return false;
        }

        return $section !== 'contributions' || app(AssociativeContributions::class)->visibleToMember($credential->tenant_id, $credential->associate_id);
    }

    public function card(MemberCardSession $identity): array
    {
        $associate = $identity->credential->associate;

        return [
            'name' => $associate->display_name,
            'number' => MemberCardPdf::membershipNumber($associate),
            'document' => DocumentMask::forDisplay($associate->cpf_cnpj),
            'admission' => $associate->admission_date?->format('d/m/Y'),
        ];
    }
}
