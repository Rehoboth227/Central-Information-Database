<?php
declare(strict_types=1);

namespace Cis\Ledger;

use Cis\Core\Nodes;

/**
 * Ed25519 signing keys, one per ledger node.
 * Pilot: keys are files under storage/keys. Production: each node's key lives in
 * that node's own hardware security module and never leaves it.
 */
final class NodeKeys
{
    public static function dir(): string
    {
        return CIS_ROOT . '/storage/keys';
    }

    /** Creates any missing node keys. Returns the nodes that got a new key. */
    public static function init(): array
    {
        $created = [];
        $public = self::publicKeys();
        foreach (Nodes::all() as $node) {
            if (is_file(self::secretPath($node))) {
                continue;
            }
            $pair = sodium_crypto_sign_keypair();
            file_put_contents(self::secretPath($node), base64_encode(sodium_crypto_sign_secretkey($pair)));
            chmod(self::secretPath($node), 0600);
            $public[$node] = base64_encode(sodium_crypto_sign_publickey($pair));
            $created[] = $node;
        }
        file_put_contents(self::dir() . '/public-keys.json', json_encode($public, JSON_PRETTY_PRINT) . "\n");
        return $created;
    }

    public static function sign(string $node, string $message): string
    {
        Nodes::assertValid($node);
        $secret = @file_get_contents(self::secretPath($node));
        if ($secret === false) {
            throw new \RuntimeException("No signing key for node {$node}. Run: php bin/keys.php init");
        }
        return base64_encode(sodium_crypto_sign_detached($message, base64_decode($secret, true)));
    }

    public static function verify(string $node, string $message, string $signature): bool
    {
        $public = self::publicKeys()[$node] ?? null;
        $sig = base64_decode($signature, true);
        if ($public === null || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        return sodium_crypto_sign_verify_detached($sig, $message, base64_decode($public, true));
    }

    /** @return array<string,string> node => base64 public key */
    public static function publicKeys(): array
    {
        $file = self::dir() . '/public-keys.json';
        return is_file($file) ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    private static function secretPath(string $node): string
    {
        return self::dir() . '/' . $node . '.secret';
    }
}
