<?php

namespace App\Services;

use App\Models\DeviceBiometricKey;
use InvalidArgumentException;

final class DeviceBiometricLockService
{
    public function normalizeSpkiToPem(string $publicKeyBase64): string
    {
        $der = $this->decodeBase64($publicKeyBase64);
        if ($der === '' || strlen($der) > 256) {
            throw new InvalidArgumentException('Chave pública inválida.');
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($der), 64, "\n")
            ."-----END PUBLIC KEY-----\n";

        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new InvalidArgumentException('Formato de chave pública não suportado.');
        }

        $details = openssl_pkey_get_details($key);
        if (
            ! is_array($details)
            || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC
            || ($details['ec']['curve_name'] ?? null) !== 'prime256v1'
        ) {
            throw new InvalidArgumentException('A chave do dispositivo precisa usar curva EC P-256.');
        }

        return (string) ($details['key'] ?? $pem);
    }

    public function buildPayload(int $userId, string $keyId, string $challenge): string
    {
        return "sgc-device-lock:v1:{$userId}:{$keyId}:{$challenge}";
    }

    public function verifySignature(DeviceBiometricKey $key, string $payload, string $signatureBase64): bool
    {
        $signatureDer = $this->decodeBase64($signatureBase64);
        if ($signatureDer === '' || strlen($signatureDer) > 160) {
            return false;
        }

        $publicKey = openssl_pkey_get_public($key->public_key_pem);
        if ($publicKey === false) {
            return false;
        }

        return openssl_verify($payload, $signatureDer, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    private function decodeBase64(string $input): string
    {
        $normalized = preg_replace('/\s+/', '', trim($input)) ?? '';
        if ($normalized === '') {
            return '';
        }

        $normalized = strtr($normalized, '-_', '+/');
        $remainder = strlen($normalized) % 4;
        if ($remainder > 0) {
            $normalized .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($normalized, true);

        return $decoded === false ? '' : $decoded;
    }
}
