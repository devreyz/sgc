<?php

namespace App\Support;

use App\Models\Tenant;

final class MemberCardPalette
{
    public const SETTING = 'member_card_organization_colors';

    public static function for(Tenant $tenant): array
    {
        $enabled = (bool) data_get($tenant->settings, self::SETTING, false);
        $primary = self::color($enabled ? $tenant->primary_color : null, '#173c2e');
        $accent = self::color($enabled ? $tenant->accent_color : null, '#d9f172');

        return ['primary' => $primary, 'onPrimary' => self::ink($primary), 'accent' => $accent, 'onAccent' => self::ink($accent)];
    }

    private static function color(?string $color, string $fallback): string
    {
        return preg_match('/^#[0-9a-f]{6}$/iD', (string) $color) ? $color : $fallback;
    }

    private static function ink(string $color): string
    {
        $channels = array_map(static function (string $value): float {
            $srgb = hexdec($value) / 255;

            return $srgb <= 0.04045 ? $srgb / 12.92 : (($srgb + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));
        $luminance = .2126 * $channels[0] + .7152 * $channels[1] + .0722 * $channels[2];

        return $luminance > .179 ? '#000000' : '#ffffff';
    }
}
