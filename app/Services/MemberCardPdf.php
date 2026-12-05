<?php

namespace App\Services;

use App\Models\Associate;
use App\Models\Tenant;
use App\Models\User;
use App\Support\MemberCardPalette;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Generator;

final class MemberCardPdf
{
    public static function membershipNumber(Associate $associate): string
    {
        return (string) ($associate->member_code ?: $associate->registration_number ?: str_pad($associate->id, 6, '0', STR_PAD_LEFT));
    }

    public function render(Tenant $tenant, Associate $associate, ?User $user, bool $cutMarks, ?\App\Models\MemberCardCredential $credential = null, ?string $accessCode = null): string
    {
        if (blank($associate->validation_token)) {
            Associate::query()->whereKey($associate->id)->where('tenant_id', $tenant->id)
                ->where(fn ($query) => $query->whereNull('validation_token')->orWhere('validation_token', ''))
                ->update(['validation_token' => Str::random(64)]);
            $associate->refresh();
        }

        $validationUrl = $credential ? route('member-card.access', ['identifier' => $credential->identifier])
            : route('member-card.validate', ['token' => $associate->validation_token]);
        $qr = (new Generator)->format('svg')->size(220)->margin(4)->errorCorrection('M')->generate($validationUrl);

        return Pdf::loadView('wallet.card-pdf', [
            'tenant' => $tenant,
            'associate' => $associate,
            'name' => $associate->display_name,
            'number' => self::membershipNumber($associate),
            'admission' => ($associate->admission_date ?? $associate->created_at)?->format('d/m/Y'),
            'logo' => $this->localImage($tenant->logo),
            'photo' => $this->photo($associate, $user),
            'accessCode' => $accessCode,
            'accessIdentifier' => $credential?->identifier,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode((string) $qr),
            'cutMarks' => $cutMarks,
            'palette' => MemberCardPalette::for($tenant),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->output();
    }

    private function localImage(?string $path): ?string
    {
        if (! $path || ! preg_match('~^[\w./-]+$~u', $path) || str_contains($path, '..')) {
            return null;
        }

        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $file = realpath($disk->path($path));
        if (! $root || ! $file || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)
            || filesize($file) > 5 * 1024 * 1024) {
            return null;
        }

        $bytes = @file_get_contents($file);
        $size = $bytes === false ? false : @getimagesizefromstring($bytes);
        if (! $size || max($size[0], $size[1]) > 4096
            || ! in_array($size['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return null;
        }

        return 'data:'.$size['mime'].';base64,'.base64_encode($bytes);
    }

    public function photo(Associate $associate, ?User $user = null): ?string
    {
        $path = $associate->card_photo_path;
        if ($path && preg_match('~\Amember-photos/'.(int) $associate->tenant_id.'/[a-f0-9]{40}\.jpg\z~', $path)
            && Storage::disk('local')->exists($path)) {
            return 'data:image/jpeg;base64,'.base64_encode(Storage::disk('local')->get($path));
        }
        return $this->localImage($user?->avatar);
    }
}
