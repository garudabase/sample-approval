<?php

declare(strict_types=1);

namespace App\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class SecretBox
{
    private string $key;

    public function __construct(
        #[Autowire(env: 'APP_SECRET')]
        string $appSecret,
    ) {
        $material = '' !== $appSecret ? $appSecret : 'garudabase-dev-fallback-secret-change-in-prod';
        $this->key = hash('sha256', $material, true);
    }

    public function encrypt(string $plaintext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, '', $nonce, $this->key);

        return base64_encode($nonce.$ciphertext);
    }

    public function decrypt(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if (false === $raw || \strlen($raw) <= SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            throw new \RuntimeException('Invalid encrypted payload.');
        }

        $nonce = substr($raw, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = substr($raw, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, '', $nonce, $this->key);
        if (false === $plaintext) {
            throw new \RuntimeException('Failed to decrypt payload.');
        }

        return $plaintext;
    }
}
