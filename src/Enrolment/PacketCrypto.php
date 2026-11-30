<?php
declare(strict_types=1);

namespace Cis\Enrolment;

use Cis\Ledger\NodeKeys;

/**
 * Enrolment packets are sealed in the browser with Web Crypto:
 *   ECDH P-256 (fresh key per packet, node's public key) -> HKDF-SHA256 -> AES-256-GCM.
 * Only the destination node's private key can open them. The kit keeps only sealed packets,
 * so a lost or stolen laptop reveals nothing.
 */
final class PacketCrypto
{
    private const INFO = 'cis-enrolment-v1';
    private const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** @return array<string,mixed> decrypted payload */
    public static function open(array $envelope): array
    {
        self::assertShape($envelope);
        $peer = self::publicKeyFromXY(NodeKeys::b64urlDecode($envelope['epk']['x']), NodeKeys::b64urlDecode($envelope['epk']['y']));
        $shared = openssl_pkey_derive($peer, NodeKeys::encryptionPrivateKey($envelope['node']), 32);
        if ($shared === false) {
            throw new \RuntimeException('Key agreement failed.');
        }
        $key = hash_hkdf('sha256', $shared, 32, self::INFO, $envelope['id']);
        $raw = NodeKeys::b64urlDecode($envelope['ct']);
        $plain = openssl_decrypt(substr($raw, 0, -16), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
            NodeKeys::b64urlDecode($envelope['iv']), substr($raw, -16), self::aad($envelope));
        if ($plain === false) {
            throw new \RuntimeException('Packet could not be opened: wrong node or altered in transit.');
        }
        return json_decode($plain, true, 16, JSON_THROW_ON_ERROR);
    }

    /** PHP version of what the browser kit does. Used by tests and by command-line kits. */
    public static function seal(string $node, string $kitId, array $payload, ?string $id = null, ?string $capturedAt = null): array
    {
        $jwk = NodeKeys::encryptionJwks()[$node] ?? throw new \RuntimeException("No public key for {$node}");
        $nodePub = self::publicKeyFromXY(NodeKeys::b64urlDecode($jwk['x']), NodeKeys::b64urlDecode($jwk['y']));
        $eph = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $ec = openssl_pkey_get_details($eph)['ec'];
        $envelope = [
            'v' => 1,
            'id' => $id ?? self::uuid(),
            'kit_id' => $kitId,
            'node' => $node,
            'captured_at' => $capturedAt ?? gmdate('Y-m-d\TH:i:s\Z'),
            'epk' => ['x' => NodeKeys::b64url(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)), 'y' => NodeKeys::b64url(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))],
            'iv' => NodeKeys::b64url($iv = random_bytes(12)),
        ];
        $key = hash_hkdf('sha256', openssl_pkey_derive($nodePub, $eph, 32), 32, self::INFO, $envelope['id']);
        $ct = openssl_encrypt(json_encode($payload), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::aad($envelope), 16);
        $envelope['ct'] = NodeKeys::b64url($ct . $tag);
        return $envelope;
    }

    public static function reference(array $envelope): string
    {
        return 'ENR-' . strtoupper($envelope['node']) . '-' . strtoupper(substr($envelope['id'], 0, 8));
    }

    public static function assertShape(array $e): void
    {
        $ok = ($e['v'] ?? null) === 1
            && is_string($e['id'] ?? null) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $e['id'])
            && is_string($e['kit_id'] ?? null) && preg_match('/^KIT-[A-Z0-9]{4,16}$/', $e['kit_id'])
            && in_array($e['node'] ?? null, ['lagos', 'osun', 'fct'], true)
            && is_string($e['captured_at'] ?? null) && strtotime($e['captured_at']) !== false
            && is_array($e['epk'] ?? null) && is_string($e['epk']['x'] ?? null) && is_string($e['epk']['y'] ?? null)
            && is_string($e['iv'] ?? null) && is_string($e['ct'] ?? null) && strlen($e['ct']) < 20000;
        if (!$ok) {
            throw new \InvalidArgumentException('Malformed enrolment packet.');
        }
    }

    private static function aad(array $e): string
    {
        return $e['id'] . '|' . $e['kit_id'] . '|' . $e['node'] . '|' . $e['captured_at'];
    }

    private static function publicKeyFromXY(string $x, string $y): \OpenSSLAsymmetricKey
    {
        if (strlen($x) !== 32 || strlen($y) !== 32) {
            throw new \InvalidArgumentException('Bad public key.');
        }
        $der = hex2bin(self::P256_SPKI_PREFIX) . "\x04" . $x . $y;
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        return openssl_pkey_get_public($pem) ?: throw new \InvalidArgumentException('Public key is not on the P-256 curve.');
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
