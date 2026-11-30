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

        // P-256 encryption keys: enrolment kits seal packets to a node's public key
        // (Web Crypto ECDH + AES-GCM), so only that node can open them.
        $jwks = self::encryptionJwks();
        foreach (Nodes::all() as $node) {
            $pem = self::dir() . '/' . $node . '.enc.pem';
            if (is_file($pem)) {
                continue;
            }
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            openssl_pkey_export($key, $out);
            file_put_contents($pem, $out);
            chmod($pem, 0600);
            $ec = openssl_pkey_get_details($key)['ec'];
            $jwks[$node] = ['kty' => 'EC', 'crv' => 'P-256', 'x' => self::b64url(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)), 'y' => self::b64url(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))];
            $created[] = $node . ' (encryption)';
        }
        file_put_contents(self::dir() . '/public-enc-keys.json', json_encode($jwks, JSON_PRETTY_PRINT) . "\n");

        // Issuer key for digital ID cards (ES256). Verifiers check cards offline with its public half.
        if (!is_file(self::dir() . '/issuer.pem')) {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            openssl_pkey_export($key, $out);
            file_put_contents(self::dir() . '/issuer.pem', $out);
            chmod(self::dir() . '/issuer.pem', 0600);
            $ec = openssl_pkey_get_details($key)['ec'];
            $jwk = ['kty' => 'EC', 'crv' => 'P-256', 'x' => self::b64url(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)), 'y' => self::b64url(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))];
            $kid = 'ng-id-issuer-' . substr(hash('sha256', json_encode($jwk)), 0, 8);
            file_put_contents(self::dir() . '/issuer.json', json_encode(['kid' => $kid, 'jwk' => $jwk + ['kid' => $kid, 'alg' => 'ES256', 'use' => 'sig']], JSON_PRETTY_PRINT) . "\n");
            $created[] = 'issuer';
        }
        return $created;
    }

    /** @return array<string,array{kty:string,crv:string,x:string,y:string}> node => public JWK */
    public static function encryptionJwks(): array
    {
        $file = self::dir() . '/public-enc-keys.json';
        return is_file($file) ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public static function encryptionPrivateKey(string $node): \OpenSSLAsymmetricKey
    {
        Nodes::assertValid($node);
        $pem = @file_get_contents(self::dir() . '/' . $node . '.enc.pem');
        $key = $pem === false ? false : openssl_pkey_get_private($pem);
        if ($key === false) {
            throw new \RuntimeException("No encryption key for node {$node}. Run: php bin/keys.php init");
        }
        return $key;
    }

    public static function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $text): string
    {
        $raw = base64_decode(strtr($text, '-_', '+/'), true);
        if ($raw === false) {
            throw new \InvalidArgumentException('Invalid base64url text');
        }
        return $raw;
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
