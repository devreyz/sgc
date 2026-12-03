<?php

namespace App\Support;

final class DocumentMask
{
    public static function forCardOwner(?string $document): string
    {
        $digits = preg_replace('/\D/', '', (string) $document);

        return match (strlen($digits)) {
            11 => preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $digits),
            14 => preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $digits),
            default => trim((string) $document),
        };
    }
    /** Mascara documentos pessoais para exibicao; nunca use para persistencia. */
    public static function forDisplay(mixed $document): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($document ?? '')) ?? '';

        return match (strlen($digits)) {
            11 => '***.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-**',
            14 => '**.***.***/'.substr($digits, 8, 4).'-**',
            default => $digits === '' ? '—' : str_repeat('*', max(4, min(12, strlen($digits)))),
        };
    }
}
