<?php

declare(strict_types=1);

namespace App\Core\Security;

final class PiiMasker
{
    private const array SENSITIVE_KEYS = [
        'password',
        'passphrase',
        'secret',
        'token',
        'access_token',
        'refresh_token',
        'authorization',
        'cookie',
        'set-cookie',
        'api_key',
        'apikey',
        'otp',
        'totp',
        'mfa_secret',
        'private_key',
        'ssn',
        'credit_card',
    ];

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    public function maskArray(array $data): array
    {
        $masked = [];

        foreach ($data as $key => $value) {
            if (\is_string($key) && $this->isSensitiveKey($key)) {
                $masked[$key] = '[REDACTED]';
                continue;
            }

            if (\is_array($value)) {
                $masked[$key] = $this->maskArray($value);
                continue;
            }

            $masked[$key] = $value;
        }

        return $masked;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if ($normalized === $sensitive || str_contains($normalized, $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
