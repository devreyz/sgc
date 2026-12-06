<?php

namespace App\Support;

use Illuminate\Support\Facades\Hash;

/** CampoDot V4/V5: 20 data bits, CRC-8/0x07, 28 dots and four anchors. */
final class CampoDot
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    public const DISPLAY_CODE = '0000';

    public const PREFIX = 'cd1:';
    public const REPRINTABLE_PREFIX = 'cd2:';

    public static function generate(): string
    {
        $code = '';
        foreach (str_split(random_bytes(4)) as $byte) {
            $code .= self::ALPHABET[ord($byte) & 31];
        }

        return $code === self::DISPLAY_CODE ? self::generate() : $code;
    }

    public static function valid(string $code): bool
    {
        return preg_match('/\A[0-9A-HJKMNP-TV-Z]{4}\z/', $code) === 1;
    }

    public static function isOpticalHash(string $hash): bool
    {
        return str_starts_with($hash, self::PREFIX) || str_starts_with($hash, self::REPRINTABLE_PREFIX);
    }

    private static function key(): string
    {
        // Keep the pepper outside the database. Do not rotate APP_KEY without reissuing optical cards.
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true) ?: '';
        }
        if (strlen($key) < 32) {
            throw new \RuntimeException('CampoDot requires a strong application key.');
        }

        return $key;
    }

    public static function reprintCode(string $identifier): string
    {
        $bytes = hash_hmac('sha256', "sgc:campodot:print:v2\0".$identifier, self::key(), true);

        return implode('', array_map(fn (string $byte) => self::ALPHABET[ord($byte) & 31], str_split(substr($bytes, 0, 4))));
    }

    private static function secret(string $identifier, string $code): string
    {
        return hash_hmac('sha256', "sgc:campodot:v1\0".$identifier."\0".$code, self::key());
    }

    public static function hash(string $identifier, string $code, bool $reprintable = false): string
    {
        if (! self::valid($code)) {
            throw new \InvalidArgumentException('Invalid CampoDot code.');
        }

        return ($reprintable ? self::REPRINTABLE_PREFIX : self::PREFIX).Hash::make(self::secret($identifier, $code));
    }

    public static function verify(string $identifier, string $code, string $storedHash): bool
    {
        if (! self::isOpticalHash($storedHash)) {
            return preg_match('/\A[0-9]{8}\z/', $code) === 1 && Hash::check($code, $storedHash);
        }

        return self::valid($code) && Hash::check(self::secret($identifier, $code), substr($storedHash, strlen(self::PREFIX)));
    }

    public static function compact(string $identifier): string
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $identifier)) {
            throw new \InvalidArgumentException('Invalid card identifier.');
        }

        return rtrim(strtr(base64_encode(hex2bin($identifier)), '+/', '-_'), '=');
    }

    public static function urlHash(string $identifier): string
    {
        // This binds the request to the canonical QR URL; it is not a second secret.
        return hash('sha256', route('member-card.compact', ['compact' => self::compact($identifier)]));
    }

    public static function bits(string $code): array
    {
        if (! self::valid($code)) {
            throw new \InvalidArgumentException('Invalid CampoDot code.');
        }
        $bits = [];
        foreach (str_split($code) as $char) {
            $value = strpos(self::ALPHABET, $char);
            for ($i = 4; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        }
        $crc = 0;
        foreach ($bits as $bit) {
            $mix = (($crc >> 7) & 1) ^ $bit;
            $crc = ($crc << 1) & 255;
            if ($mix) {
                $crc ^= 7;
            }
        }
        for ($i = 7; $i >= 0; $i--) {
            $bits[] = ($crc >> $i) & 1;
        }

        return $bits;
    }

    public static function svg(string $code): string
    {
        $bits = self::bits($code);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="28mm" height="28mm" viewBox="0 0 28 28">';
        foreach ([5.4, 10.5, 15.5, 20.5] as $r) {
            $svg .= sprintf('<path d="M%.4F 28 A%.4F %.4F 0 0 1 28 %.4F" fill="none" stroke="#b6c6b7" stroke-width=".085"/>', 28 - $r, $r, $r, 28 - $r);
        }
        $i = 0;
        foreach ([[8, 4], [13, 6], [18, 8], [23, 10]] as [$radius,$count]) {
            for ($j = 0; $j < $count; $j++) {
                $a = ($j + .5) * M_PI / (2 * $count);
                $svg .= self::dot(28 - $radius * cos($a), 28 - $radius * sin($a), $bits[$i++] ? .83 : .47, '#6c8b24');
            }
        }
        foreach ([[2.5, 2.5], [26, 2.5], [2.5, 26], [19, 19]] as [$x,$y]) {
            $svg .= self::dot(28 - $x, 28 - $y, 1.15, '#5f8019');
        }

        return $svg.'</svg>';
    }

    private static function dot(float $x, float $y, float $r, string $fill): string
    {
        return sprintf('<circle cx="%.5F" cy="%.5F" r="%.2F" fill="%s"/>', $x, $y, $r, $fill);
    }

    public static function image(string $code): string
    {
        // Match the viewBox units so DomPDF scales the whole marker to the CSS dimensions.
        $svg = str_replace('width="28mm" height="28mm"', 'width="28" height="28"', self::svg($code));

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
