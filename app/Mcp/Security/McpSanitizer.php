<?php

namespace App\Mcp\Security;

final class McpSanitizer
{
    private const BLOCKED_KEYS = [
        'cpf',
        'cpf_cnpj',
        'cnpj',
        'rg',
        'dap_caf',
        'dap_caf_expiry',
        'email',
        'phone',
        'whatsapp',
        'mobile',
        'address',
        'address_number',
        'address_complement',
        'zip_code',
        'birth_date',
        'bank_name',
        'bank_agency',
        'bank_account',
        'bank_account_type',
        'pix_key',
        'pix_key_type',
        'password',
        'tenant_password',
        'remember_token',
        'validation_token',
        'secret',
        'client_secret',
        'client_secret_hash',
        'token',
        'access_token',
        'refresh_token',
        'token_hash',
        'code_verifier',
        'code_challenge',
        'code_hash',
        'document',
        'state_registration',
        'municipal_registration',
        'beneficiary_whatsapp',
        'google_id',
        'webauthn_user_handle',
        'email_history',
        'associate_id',
        'member_id',
        'user_id',
        'file_base64',
        'content_base64',
        'proof_base64',
        'staged_path',
    ];

    private const BLOCKED_KEY_FRAGMENTS = [
        'cpf',
        'cnpj',
        'pix_key',
        'bank_account',
        'bank_agency',
        'password',
        'client_secret',
        'access_token',
        'refresh_token',
        'code_verifier',
        'code_challenge',
        'token_hash',
        'validation_token',
        'dap_caf',
    ];

    private const PASSTHROUGH_HASH_KEYS = [
        'confirmation_digest',
        'operation_id',
        'snapshot_hash',
    ];

    public static function sanitize(mixed $value): mixed
    {
        if (is_array($value)) {
            $isList = array_is_list($value);
            $clean = [];

            foreach ($value as $key => $item) {
                if (! $isList && self::isBlockedKey((string) $key)) {
                    continue;
                }

                if (! $isList
                    && in_array(strtolower((string) $key), self::PASSTHROUGH_HASH_KEYS, true)
                    && is_string($item)
                    && preg_match('/^[a-f0-9-]{32,128}$/iD', $item) === 1) {
                    $clean[$key] = $item;

                    continue;
                }

                $sanitized = self::sanitize($item);
                if ($isList) {
                    $clean[] = $sanitized;
                } else {
                    $clean[$key] = $sanitized;
                }
            }

            return $clean;
        }

        if (is_object($value)) {
            if ($value instanceof \JsonSerializable) {
                return self::sanitize($value->jsonSerialize());
            }

            return self::sanitize(get_object_vars($value));
        }

        if (is_string($value)) {
            return self::maskSensitiveText($value);
        }

        return $value;
    }

    public static function maskSensitiveText(string $text): string
    {
        // Preserve ephemeral MCP capability tokens (/mcp/preview|files|upload/mcp[fu]_<64-hex>)
        // so random consecutive digits inside the hex token are never corrupted as CPF/CNPJ.
        $preserved = [];
        $text = (string) preg_replace_callback(
            '#/mcp/(?:preview|files|upload)/mcp[fu]_[a-f0-9]{64}(?![a-fA-F0-9])#i',
            static function (array $match) use (&$preserved): string {
                $placeholder = '__MCP_EPHEMERAL_URL_'.count($preserved).'__';
                $preserved[$placeholder] = $match[0];

                return $placeholder;
            },
            $text
        );

        // CNPJ formatted or plain 14 digits.
        $text = (string) preg_replace(
            '/(?<!\d)(?:\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2})(?!\d)/',
            '[DADO PROTEGIDO]',
            $text
        );

        // CPF formatted (XXX.XXX.XXX-XX or XXX.XXX.XXX XX) or plain 11 digits.
        $text = (string) preg_replace(
            '/(?<!\d)(?:\d{3}\.\d{3}\.\d{3}[-\s]?\d{2}|\d{3}-?\d{3}-?\d{3}-?\d{2})(?!\d)/',
            '[DADO PROTEGIDO]',
            $text
        );

        // E-mail addresses in free text.
        $text = (string) preg_replace(
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
            '[E-MAIL PROTEGIDO]',
            $text
        );

        if ($preserved !== []) {
            $text = strtr($text, $preserved);
        }

        return $text;
    }

    public static function isBlockedKey(string $key): bool
    {
        $normalized = mb_strtolower(trim($key));

        if (in_array($normalized, self::BLOCKED_KEYS, true)) {
            return true;
        }

        foreach (self::BLOCKED_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
