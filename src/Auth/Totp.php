<?php
declare(strict_types=1);

namespace Cis\Auth;

use Cis\Core\Crypto;
use Cis\Core\Database;

/** Authenticator-app codes (RFC 6238: 30-second steps, 6 digits, SHA-1), with replay protection. */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        return self::base32(random_bytes(20));
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::unbase32($secret), true);
        $offset = ord($hash[19]) & 0x0f;
        $value = (unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff) % 1_000_000;
        return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }

    /** Returns the matching time step (one step either side allowed for clock drift), or null. */
    public static function match(string $secret, string $code, ?int $now = null): ?int
    {
        $step = intdiv($now ?? time(), 30);
        foreach ([$step, $step - 1, $step + 1] as $s) {
            if (hash_equals(self::code($secret, $s), trim($code))) {
                return $s;
            }
        }
        return null;
    }

    public static function uri(string $secret, string $account): string
    {
        return 'otpauth://totp/' . rawurlencode('Nigeria ID:' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode('Nigeria ID') . '&digits=6&period=30';
    }

    public static function beginSetup(string $accountId): string
    {
        $secret = self::newSecret();
        $stmt = Database::get('identity')->prepare(
            'INSERT INTO totp_secrets (account_id, secret_enc) VALUES (?, ?)
             ON CONFLICT (account_id) DO UPDATE SET secret_enc = EXCLUDED.secret_enc, confirmed_at = NULL, last_step = 0
             WHERE totp_secrets.confirmed_at IS NULL'
        );
        $stmt->bindValue(1, $accountId);
        $stmt->bindValue(2, Crypto::encrypt($secret, "totp:{$accountId}"), \PDO::PARAM_LOB);
        $stmt->execute();
        if ($stmt->rowCount() === 0) {
            throw new \InvalidArgumentException('An authenticator app is already set up for this account.');
        }
        return $secret;
    }

    public static function hasConfirmed(string $accountId): bool
    {
        $s = Database::get('identity')->prepare('SELECT 1 FROM totp_secrets WHERE account_id = ? AND confirmed_at IS NOT NULL');
        $s->execute([$accountId]);
        return (bool) $s->fetchColumn();
    }

    /** Checks a code; confirms a pending setup on first success. Each code works once. */
    public static function verify(string $accountId, string $code): bool
    {
        $db = Database::get('identity');
        $db->beginTransaction();
        $s = $db->prepare('SELECT secret_enc, last_step FROM totp_secrets WHERE account_id = ? FOR UPDATE');
        $s->execute([$accountId]);
        $row = $s->fetch();
        if (!$row) {
            $db->rollBack();
            return false;
        }
        $secret = Crypto::decrypt(stream_get_contents($row['secret_enc']), "totp:{$accountId}");
        $step = self::match($secret, $code);
        if ($step === null || $step <= (int) $row['last_step']) {
            $db->rollBack();
            return false;
        }
        $db->prepare('UPDATE totp_secrets SET last_step = ?, confirmed_at = coalesce(confirmed_at, now()) WHERE account_id = ?')->execute([$step, $accountId]);
        $db->commit();
        return true;
    }

    private static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    private static function unbase32(string $text): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($text, '='))) as $c) {
            $i = strpos(self::ALPHABET, $c);
            if ($i === false) {
                throw new \InvalidArgumentException('Bad base32');
            }
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
