<?php
declare(strict_types=1);

namespace Cis\Credential;

use Cis\Core\Database;
use Cis\Ledger\Ledger;
use Cis\Ledger\NodeKeys;

/**
 * Digital ID card: a W3C Verifiable Credential in compact JWT form, signed ES256 (JOSE).
 * Anyone holding the issuer's public key can check it with no network. An online status check
 * (by credential id only, no personal data) tells high-value verifiers if it has been revoked.
 */
final class IdCredential
{
    public const ISSUER = 'NG-IDENTITY-PILOT';
    public const VALID_DAYS = 365;

    public static function issuerPublic(): array
    {
        $file = NodeKeys::dir() . '/issuer.json';
        if (!is_file($file)) {
            throw new \RuntimeException('No issuer key. Run: php bin/keys.php init');
        }
        return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Issues a new card and revokes the person's earlier ones. Returns the token. */
    public static function issue(string $personId): string
    {
        $db = Database::get('identity');
        $stmt = $db->prepare("SELECT trim(p.nin) AS nin, p.first_name, p.middle_name, p.last_name, p.date_of_birth, p.sex, p.status, p.home_node, a.state
                              FROM persons p LEFT JOIN addresses a ON a.person_id = p.id AND a.valid_to IS NULL WHERE p.id = ?");
        $stmt->execute([$personId]);
        $p = $stmt->fetch() ?: throw new \RuntimeException('Person not found.');
        if ($p['status'] !== 'active') {
            throw new \InvalidArgumentException('A digital ID can only be issued once the record is active (not provisional, merged or closed).');
        }
        $jti = $db->query('SELECT gen_random_uuid()')->fetchColumn();
        $now = time();
        $claims = [
            'iss' => self::ISSUER,
            'sub' => $p['nin'],
            'jti' => $jti,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + 86400 * self::VALID_DAYS,
            'vc' => [
                '@context' => ['https://www.w3.org/2018/credentials/v1'],
                'type' => ['VerifiableCredential', 'NationalIdentityCredential'],
                'credentialSubject' => array_filter([
                    'nin' => $p['nin'], 'given_name' => $p['first_name'], 'middle_name' => $p['middle_name'],
                    'family_name' => $p['last_name'], 'birthdate' => $p['date_of_birth'], 'sex' => $p['sex'], 'state' => $p['state'],
                ], fn ($v) => $v !== null && $v !== ''),
            ],
        ];
        $db->beginTransaction();
        $db->prepare("UPDATE id_credentials SET revoked_at = now(), reason = 'Replaced by a new card' WHERE person_id = ? AND revoked_at IS NULL")->execute([$personId]);
        $db->prepare('INSERT INTO id_credentials (jti, person_id, expires_at) VALUES (?, ?, to_timestamp(?))')->execute([$jti, $personId, $claims['exp']]);
        $token = self::sign($claims);
        Ledger::append('ID_CREDENTIAL_ISSUED', $p['home_node'], ['jti' => $jti, 'token_sha256' => hash('sha256', $token), 'exp' => $claims['exp']], $p['nin']);
        $db->commit();
        return $token;
    }

    public static function revokeAll(string $personId, string $reason): int
    {
        $s = Database::get('identity')->prepare('UPDATE id_credentials SET revoked_at = now(), reason = ? WHERE person_id = ? AND revoked_at IS NULL');
        $s->execute([$reason, $personId]);
        return $s->rowCount();
    }

    /** Online status by credential id: active | revoked | expired | unknown. Reveals no personal data. */
    public static function status(string $jti): string
    {
        if (!preg_match('/^[0-9a-f-]{36}$/', $jti)) {
            return 'unknown';
        }
        $s = Database::get('identity')->prepare(
            "SELECT c.revoked_at IS NOT NULL OR p.status IN ('merged', 'deceased', 'suspended') AS revoked, c.expires_at < now() AS expired
             FROM id_credentials c JOIN persons p ON p.id = c.person_id WHERE c.jti = ?"
        );
        $s->execute([$jti]);
        $r = $s->fetch();
        return !$r ? 'unknown' : ($r['revoked'] ? 'revoked' : ($r['expired'] ? 'expired' : 'active'));
    }

    public static function sign(array $claims): string
    {
        $pub = self::issuerPublic();
        $input = NodeKeys::b64url(json_encode(['alg' => 'ES256', 'typ' => 'vc+jwt', 'kid' => $pub['kid']]))
            . '.' . NodeKeys::b64url(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $key = openssl_pkey_get_private((string) file_get_contents(NodeKeys::dir() . '/issuer.pem'));
        openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256);
        return $input . '.' . NodeKeys::b64url(self::derToRaw($der));
    }

    /** PHP verifier (the browser verifier does the same with Web Crypto). @return array claims */
    public static function verify(string $token, ?int $now = null): array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 3) {
            throw new \InvalidArgumentException('Not an ID card code.');
        }
        $header = json_decode(NodeKeys::b64urlDecode($parts[0]), true);
        $pub = self::issuerPublic();
        if (($header['alg'] ?? null) !== 'ES256' || ($header['kid'] ?? null) !== $pub['kid']) {
            throw new \InvalidArgumentException('Card was not signed by the recognised issuer.');
        }
        $raw = NodeKeys::b64urlDecode($parts[2]);
        if (strlen($raw) !== 64) {
            throw new \InvalidArgumentException('Malformed signature.');
        }
        $der = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04"
            . NodeKeys::b64urlDecode($pub['jwk']['x']) . NodeKeys::b64urlDecode($pub['jwk']['y'])), 64, "\n") . "-----END PUBLIC KEY-----\n";
        if (openssl_verify($parts[0] . '.' . $parts[1], self::rawToDer($raw), $der, OPENSSL_ALGO_SHA256) !== 1) {
            throw new \InvalidArgumentException('Signature is not valid: the card has been altered or forged.');
        }
        $claims = json_decode(NodeKeys::b64urlDecode($parts[1]), true, 16, JSON_THROW_ON_ERROR);
        $t = $now ?? time();
        if (($claims['iss'] ?? null) !== self::ISSUER || ($claims['nbf'] ?? PHP_INT_MAX) > $t + 300) {
            throw new \InvalidArgumentException('Card is not valid yet or has the wrong issuer.');
        }
        if (($claims['exp'] ?? 0) < $t) {
            throw new \InvalidArgumentException('Card has expired.');
        }
        return $claims;
    }

    private static function derToRaw(string $der): string
    {
        // SEQUENCE { INTEGER r, INTEGER s } -> r || s, each 32 bytes
        $offset = 2;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$offset + 1]);
            $int = substr($der, $offset + 2, $len);
            $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $len;
        }
        return $out;
    }

    private static function rawToDer(string $raw): string
    {
        $int = function (string $v): string {
            $v = ltrim($v, "\0");
            if ($v === '' || ord($v[0]) & 0x80) {
                $v = "\0" . $v;
            }
            return "\x02" . chr(strlen($v)) . $v;
        };
        $body = $int(substr($raw, 0, 32)) . $int(substr($raw, 32, 32));
        return "\x30" . chr(strlen($body)) . $body;
    }
}
