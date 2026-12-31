<?php

namespace App\Services;

use App\Models\Associate;
use App\Models\Tenant;
use App\Models\User;
use App\Support\MemberCardPalette;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Generator;

final class MemberCardPdf
{
    public static function membershipNumber(Associate $associate): string
    {
        return (string) ($associate->member_code ?: $associate->registration_number ?: str_pad($associate->id, 6, '0', STR_PAD_LEFT));
    }

    public function render(Tenant $tenant, Associate $associate, ?User $user, bool $cutMarks, ?\App\Models\MemberCardCredential $credential = null, ?string $accessCode = null, ?int $bookletYear = null, bool $preview = false): string
    {
        abort_unless((int) $associate->tenant_id === (int) $tenant->id, 403);
        if ($credential) {
            abort_unless((int) $credential->tenant_id === (int) $tenant->id
                && (int) $credential->associate_id === (int) $associate->id && !$credential->revoked_at, 403);
        }
        if ($accessCode !== null) {
            abort_unless($credential && \App\Support\CampoDot::verify($credential->identifier, $accessCode, $credential->code_hash), 403);
        }
        if (! $preview && blank($associate->validation_token)) {
            Associate::query()->whereKey($associate->id)->where('tenant_id', $tenant->id)
                ->where(fn ($query) => $query->whereNull('validation_token')->orWhere('validation_token', ''))
                ->update(['validation_token' => Str::random(64)]);
            $associate->refresh();
        }

        $qr = null;
        if (! $preview) {
            $validationUrl = $credential ? route('member-card.compact', ['compact' => \App\Support\CampoDot::compact($credential->identifier)])
                : route('member-card.validate', ['token' => $associate->validation_token]);
            $qr = 'data:image/svg+xml;base64,'.base64_encode((string) (new Generator)->format('svg')->size(320)->margin(4)->errorCorrection('L')->generate($validationUrl));
        }

        $bookletYear ??= (int) now('America/Sao_Paulo')->year;
        return Pdf::loadView('wallet.card-pdf', [
            'tenant' => $tenant,
            'associate' => $associate,
            'name' => $associate->display_name,
            'number' => self::membershipNumber($associate),
            'admission' => ($associate->admission_date ?? $associate->created_at)?->format('d/m/Y'),
            'birthDate' => $associate->birth_date?->format('d/m/Y'),
            'logo' => $this->localImage($tenant->logo),
            'photo' => $this->photo($associate, $user),
            'accessCode' => $accessCode,
            'accessIdentifier' => $credential?->identifier,
            'qr' => $qr,
            'cutMarks' => $cutMarks,
            'palette' => MemberCardPalette::for($tenant),
            'monthlyDates' => $preview ? collect() : $this->monthlyDates($tenant, $associate, $bookletYear),
            'preview' => $preview,
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->output();
    }

    public function booklet(Tenant $tenant, Associate $associate, int $year, bool $allMonths = false): string
    {
        abort_unless((int) $associate->tenant_id === (int) $tenant->id, 403);
        $dates = $allMonths ? collect() : $this->monthlyDates($tenant, $associate, $year);
        if ($dates->isEmpty()) {
            $dates = collect(range(1, 12))->map(
                fn (int $month) => \Carbon\CarbonImmutable::create($year, $month, 1, timezone: 'America/Sao_Paulo')
            );
        }

        return Pdf::loadView('wallet.booklet-pdf', [
            'tenant' => $tenant,
            'name' => $associate->display_name,
            'number' => self::membershipNumber($associate),
            'palette' => MemberCardPalette::for($tenant),
            'year' => $year,
            'yearDates' => $dates,
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->output();
    }

    private function monthlyDates(Tenant $tenant, Associate $associate, int $bookletYear): Collection
    {
        $monthlyDates = collect();
        if (Schema::hasTable('contribution_settings') && app(AssociativeContributions::class)->enabled($tenant->id)) {
            $monthlyDates = app(AssociativeContributions::class)->memberCharges($tenant->id, $associate->id)
                ->whereYear('due_on', $bookletYear)
                ->whereHas('enrollment.plan', fn ($query) => $query->where('interval_months', 1))
                ->get()->pluck('due_on');
            $enrollments = \App\Models\ContributionEnrollment::forTenant($tenant->id)
                ->where('associate_id', $associate->id)->whereNull('stopped_at')
                ->whereHas('plan', fn ($query) => $query->where('interval_months', 1)->where('active', true))
                ->with('plan')->get();
            foreach ($enrollments as $enrollment) {
                for ($month = 1; $month <= 12; $month++) {
                    $offset = ($bookletYear - $enrollment->first_due_on->year) * 12 + $month - $enrollment->first_due_on->month;
                    if ($offset < 0 || ($enrollment->plan->installments && $offset >= $enrollment->plan->installments)) continue;
                    $due = $enrollment->first_due_on->addMonthsNoOverflow($offset);
                    if ($due->year !== $bookletYear || $due->month !== $month || ($enrollment->end_on && $due->gt($enrollment->end_on))) continue;
                    $monthlyDates->push($due);
                }
            }
        }

        return $monthlyDates->unique(fn ($date) => $date->format('Y-m'))->sort()->values();
    }

    public function logo(Tenant $tenant): ?string
    {
        return $this->localImage($tenant->logo);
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

        $optimized = app(PdfImageOptimizer::class)->optimizeForPdf($file, 600, 600);
        if ($optimized) {
            return $optimized['data_uri'];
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
            $bytes = Storage::disk('local')->get($path);
            $optimized = app(PdfImageOptimizer::class)->optimizeBytesForPdf($bytes, 'member-photo:'.$path, 600, 600);

            return $optimized['data_uri'] ?? 'data:image/jpeg;base64,'.base64_encode($bytes);
        }
        return $this->localImage($user?->avatar);
    }
}
