<?php
declare(strict_types=1);

namespace Cis\Core;

/** Encryption of sensitive attributes at rest (libsodium XChaCha20-Poly1305). */
final class Crypto
{
    public static function encrypt(string $plaintext, string $context): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $context, $nonce, self::key());
        return $nonce . $cipher;
    }

    public static function decrypt(string $blob, string $context): string
    {
        $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($blob, $n), $context, substr($blob, 0, $n), self::key());
        if ($plain === false) {
            throw new \RuntimeException('Decryption failed: wrong key or tampered data.');
        }
        return $plain;
    }

    /** HMAC of an identifier, so ledger entries can be found per person without holding the NIN. */
    public static function subjectRef(string $nin): string
    {
        return hash_hmac('sha256', $nin, Env::require('CIS_LEDGER_PEPPER'));
    }

    private static function key(): string
    {
        $hex = Env::require('CIS_DATA_KEY');
        if (!preg_match('/^[0-9a-f]{64}$/i', $hex)) {
            throw new \RuntimeException('CIS_DATA_KEY must be 64 hex characters.');
        }
        return hex2bin($hex);
    }
}
