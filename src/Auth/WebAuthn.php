<?php
declare(strict_types=1);

namespace Cis\Auth;

use Cis\Core\Database;
use Cis\Core\Env;
use Cis\Ledger\NodeKeys;

/**
 * Passkeys (W3C WebAuthn Level 2 / FIDO2), ES256 only, user verification required
 * (fingerprint, face or PIN on the device). Attestation is not requested: the pilot trusts the
 * key the browser created; production can require certified authenticators for officers.
 */
final class WebAuthn
{
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function origin(): string
    {
        $configured = Env::get('CIS_ORIGIN');
        if ($configured) {
            return rtrim($configured, '/');
        }
        if (Env::get('CIS_ENV') !== 'development') {
            throw new \RuntimeException('Set CIS_ORIGIN (for example https://id.example.gov.ng) for passkeys.');
        }
        $https = ($_SERVER['HTTPS'] ?? '') === 'on';
        return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    public static function rpId(): string
    {
        return (string) parse_url(self::origin(), PHP_URL_HOST);
    }

    public static function challenge(string $purpose): string
    {
        $c = random_bytes(32);
        $_SESSION['webauthn'][$purpose] = ['challenge' => $c, 'expires' => time() + 300];
        return NodeKeys::b64url($c);
    }

    /** Options for navigator.credentials.create(). */
    public static function registrationOptions(array $account, array $existing): array
    {
        return [
            'challenge' => self::challenge('register'),
            'rp' => ['id' => self::rpId(), 'name' => 'Nigeria Unified Identity Platform'],
            'user' => ['id' => NodeKeys::b64url($account['id']), 'name' => $account['username'], 'displayName' => $account['name']],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7]],
            'authenticatorSelection' => ['userVerification' => 'required', 'residentKey' => 'preferred'],
            'attestation' => 'none',
            'timeout' => 120000,
            'excludeCredentials' => array_map(fn ($id) => ['type' => 'public-key', 'id' => NodeKeys::b64url($id)], $existing),
        ];
    }

    /** Options for navigator.credentials.get(). */
    public static function authenticationOptions(array $allowed): array
    {
        return [
            'challenge' => self::challenge('login'),
            'rpId' => self::rpId(),
            'userVerification' => 'required',
            'timeout' => 120000,
            'allowCredentials' => array_map(fn ($id) => ['type' => 'public-key', 'id' => NodeKeys::b64url($id)], $allowed),
        ];
    }

    /**
     * Verifies a new passkey and stores it.
     * @param array{id:string,clientDataJSON:string,attestationObject:string} $response base64url fields
     */
    public static function register(string $accountId, array $response, string $label): void
    {
        $clientJson = NodeKeys::b64urlDecode((string) ($response['clientDataJSON'] ?? ''));
        self::checkClientData($clientJson, 'webauthn.create', 'register');
        $att = Cbor::decode(NodeKeys::b64urlDecode((string) ($response['attestationObject'] ?? '')));
        if (!is_array($att) || !isset($att['authData']) || !is_string($att['authData'])) {
            throw new \InvalidArgumentException('Malformed attestation.');
        }
        $auth = self::parseAuthData($att['authData'], true);
        if ($auth['credentialId'] !== NodeKeys::b64urlDecode((string) ($response['id'] ?? ''))) {
            throw new \InvalidArgumentException('Credential id mismatch.');
        }
        $stmt = Database::get('identity')->prepare('INSERT INTO passkeys (account_id, credential_id, public_key_pem, sign_count, label) VALUES (?, ?, ?, ?, ?)');
        $stmt->bindValue(1, $accountId);
        $stmt->bindValue(2, $auth['credentialId'], \PDO::PARAM_LOB);
        $stmt->bindValue(3, $auth['publicKeyPem']);
        $stmt->bindValue(4, $auth['signCount'], \PDO::PARAM_INT);
        $stmt->bindValue(5, mb_substr(trim($label) ?: 'Passkey', 0, 60));
        $stmt->execute();
    }

    /**
     * Verifies a sign-in assertion for one of the account's passkeys. Returns the account id.
     * @param array{id:string,clientDataJSON:string,authenticatorData:string,signature:string} $response
     */
    public static function authenticate(?string $accountId, array $response): string
    {
        $clientJson = NodeKeys::b64urlDecode((string) ($response['clientDataJSON'] ?? ''));
        self::checkClientData($clientJson, 'webauthn.get', 'login');
        $authData = NodeKeys::b64urlDecode((string) ($response['authenticatorData'] ?? ''));
        $auth = self::parseAuthData($authData, false);

        $db = Database::get('identity');
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT id, account_id, public_key_pem, sign_count FROM passkeys WHERE credential_id = ? AND revoked_at IS NULL FOR UPDATE');
            $stmt->bindValue(1, NodeKeys::b64urlDecode((string) ($response['id'] ?? '')), \PDO::PARAM_LOB);
            $stmt->execute();
            $key = $stmt->fetch();
            if (!$key || ($accountId !== null && $key['account_id'] !== $accountId)) {
                throw new \InvalidArgumentException('This passkey is not registered for this account.');
            }
            $signed = $authData . hash('sha256', $clientJson, true);
            if (openssl_verify($signed, NodeKeys::b64urlDecode((string) ($response['signature'] ?? '')), $key['public_key_pem'], OPENSSL_ALGO_SHA256) !== 1) {
                throw new \InvalidArgumentException('Passkey signature is not valid.');
            }
            if ($key['sign_count'] > 0 && $auth['signCount'] <= $key['sign_count']) {
                throw new \InvalidArgumentException('This passkey may have been copied. It has been blocked; contact a registrar.');
            }
            $db->prepare('UPDATE passkeys SET sign_count = ?, last_used_at = now() WHERE id = ?')->execute([$auth['signCount'], $key['id']]);
            $db->commit();
            return $key['account_id'];
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** @return list<string> raw credential ids */
    public static function credentialIds(string $accountId): array
    {
        $s = Database::get('identity')->prepare('SELECT credential_id FROM passkeys WHERE account_id = ? AND revoked_at IS NULL');
        $s->execute([$accountId]);
        return array_map(fn ($r) => is_resource($r) ? stream_get_contents($r) : $r, $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    private static function checkClientData(string $json, string $type, string $purpose): void
    {
        $c = json_decode($json, true);
        $expected = $_SESSION['webauthn'][$purpose] ?? null;
        unset($_SESSION['webauthn'][$purpose]); // a challenge can be used once
        if (!is_array($c) || ($c['type'] ?? null) !== $type) {
            throw new \InvalidArgumentException('Wrong passkey operation.');
        }
        if ($expected === null || $expected['expires'] < time()
            || !hash_equals(NodeKeys::b64url($expected['challenge']), (string) ($c['challenge'] ?? ''))) {
            throw new \InvalidArgumentException('The passkey request expired. Try again.');
        }
        if (($c['origin'] ?? null) !== self::origin()) {
            throw new \InvalidArgumentException('Passkey used from the wrong website.');
        }
    }

    /** @return array{signCount:int, credentialId?:string, publicKeyPem?:string} */
    private static function parseAuthData(string $d, bool $withCredential): array
    {
        if (strlen($d) < 37) {
            throw new \InvalidArgumentException('Authenticator data too short.');
        }
        if (!hash_equals(hash('sha256', self::rpId(), true), substr($d, 0, 32))) {
            throw new \InvalidArgumentException('Passkey belongs to another website.');
        }
        $flags = ord($d[32]);
        if (!($flags & 0x01) || !($flags & 0x04)) {
            throw new \InvalidArgumentException('The device did not confirm it was you (fingerprint, face or PIN).');
        }
        $out = ['signCount' => unpack('N', substr($d, 33, 4))[1]];
        if (!$withCredential) {
            return $out;
        }
        if (!($flags & 0x40) || strlen($d) < 55) {
            throw new \InvalidArgumentException('No credential in attestation.');
        }
        $len = unpack('n', substr($d, 53, 2))[1];
        $out['credentialId'] = substr($d, 55, $len);
        $offset = 55 + $len;
        $cose = Cbor::decode($d, $offset);
        if (!is_array($cose) || ($cose[1] ?? null) !== 2 || ($cose[3] ?? null) !== -7 || ($cose[-1] ?? null) !== 1
            || strlen((string) ($cose[-2] ?? '')) !== 32 || strlen((string) ($cose[-3] ?? '')) !== 32) {
            throw new \InvalidArgumentException('Only P-256 (ES256) passkeys are supported.');
        }
        $der = hex2bin(self::SPKI_P256) . "\x04" . $cose[-2] . $cose[-3];
        $out['publicKeyPem'] = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        if (openssl_pkey_get_public($out['publicKeyPem']) === false) {
            throw new \InvalidArgumentException('Passkey public key is not valid.');
        }
        return $out;
    }
}
