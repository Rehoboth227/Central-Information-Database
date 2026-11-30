<?php
declare(strict_types=1);

use Cis\Auth\Cbor;
use Cis\Auth\Totp;
use Cis\Auth\WebAuthn;
use Cis\Core\Database;
use Cis\Credential\IdCredential;
use Cis\Ledger\NodeKeys;

NodeKeys::init();

/** Tiny CBOR encoder, only for building test authenticator responses. */
function cborEncode(mixed $v): string
{
    $head = function (int $major, int $len): string {
        if ($len < 24) return chr(($major << 5) | $len);
        if ($len < 256) return chr(($major << 5) | 24) . chr($len);
        return chr(($major << 5) | 25) . pack('n', $len);
    };
    if (is_int($v)) return $v >= 0 ? $head(0, $v) : $head(1, -1 - $v);
    if (is_string($v)) return (mb_check_encoding($v, 'UTF-8') && !preg_match('/[\x00-\x08]/', $v) && strlen($v) < 20 ? $head(3, strlen($v)) : $head(2, strlen($v))) . $v;
    if (is_array($v) && array_is_list($v) && $v !== []) return $head(4, count($v)) . implode('', array_map('cborEncode', $v));
    $out = $head(5, count($v));
    foreach ($v as $k => $x) $out .= cborEncode($k) . cborEncode($x);
    return $out;
}

/** A software passkey, behaving like a phone's authenticator. */
final class TestAuthenticator
{
    public \OpenSSLAsymmetricKey $key;
    public string $credentialId;
    public int $counter = 0;

    public function __construct(public string $rpId, public string $origin)
    {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->credentialId = random_bytes(32);
    }

    public function create(string $challengeB64): array
    {
        $ec = openssl_pkey_get_details($this->key)['ec'];
        $cose = cborEncode([1 => 2, 3 => -7, -1 => 1, -2 => str_pad($ec['x'], 32, "\0", STR_PAD_LEFT), -3 => str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)]);
        $authData = hash('sha256', $this->rpId, true) . chr(0x45) . pack('N', 0) . str_repeat("\0", 16) . pack('n', 32) . $this->credentialId . $cose;
        return [
            'id' => NodeKeys::b64url($this->credentialId),
            'clientDataJSON' => NodeKeys::b64url(json_encode(['type' => 'webauthn.create', 'challenge' => $challengeB64, 'origin' => $this->origin])),
            'attestationObject' => NodeKeys::b64url(cborEncode(['fmt' => 'none', 'attStmt' => [], 'authData' => $authData])),
        ];
    }

    public function get(string $challengeB64, ?string $origin = null): array
    {
        $this->counter++;
        $authData = hash('sha256', $this->rpId, true) . chr(0x05) . pack('N', $this->counter);
        $client = json_encode(['type' => 'webauthn.get', 'challenge' => $challengeB64, 'origin' => $origin ?? $this->origin]);
        openssl_sign($authData . hash('sha256', $client, true), $sig, $this->key, OPENSSL_ALGO_SHA256);
        return ['id' => NodeKeys::b64url($this->credentialId), 'clientDataJSON' => NodeKeys::b64url($client),
            'authenticatorData' => NodeKeys::b64url($authData), 'signature' => NodeKeys::b64url($sig)];
    }
}

$online = (function (): bool {
    try { Database::get('identity')->query('SELECT 1'); return true; } catch (Throwable) { return false; }
})();

return [
    'authenticator codes match the RFC 6238 test vectors' => function () {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $t => $code) {
            check(Totp::code($secret, intdiv($t, 30)) === $code, "wrong code at t={$t}");
        }
        check(Totp::match($secret, '081804', 1111111109 + 30) !== null, 'one step of clock drift not tolerated');
        check(Totp::match($secret, '081804', 1111111109 + 120) === null, 'old code accepted');
    },
    'CBOR decoder reads maps, negative keys and byte strings, and rejects junk' => function () {
        check(Cbor::decode(cborEncode([1 => 2, -1 => 1, 'fmt' => 'none'])) === [1 => 2, -1 => 1, 'fmt' => 'none'], 'map');
        expectFailure(fn () => Cbor::decode("\xbf"), 'indefinite map accepted');
        expectFailure(fn () => Cbor::decode("\x5a\xff\xff\xff\xff"), 'huge length accepted');
    },
    'ID card: signed, verified, and altered or expired cards refused' => function () {
        $claims = ['iss' => IdCredential::ISSUER, 'sub' => '12345678901', 'jti' => '00000000-0000-4000-8000-000000000000', 'iat' => 1000, 'nbf' => 1000, 'exp' => 2000,
            'vc' => ['credentialSubject' => ['nin' => '12345678901', 'given_name' => 'Ada']]];
        $token = IdCredential::sign($claims);
        check(IdCredential::verify($token, 1500)['vc']['credentialSubject']['given_name'] === 'Ada', 'valid card refused');
        check(str_contains(expectFailure(fn () => IdCredential::verify($token, 2500), 'expired card accepted'), 'expired'), 'wrong error');
        [$h, $p, $s] = explode('.', $token);
        $forged = $h . '.' . NodeKeys::b64url(str_replace('Ada', 'Eve', NodeKeys::b64urlDecode($p))) . '.' . $s;
        check(str_contains(expectFailure(fn () => IdCredential::verify($forged, 1500), 'forged card accepted'), 'altered'), 'wrong error');
    },
    'passkeys: registration, sign-in, and the checks that stop attacks' => function () use ($online) {
        if (!$online) {
            return 'skip: PostgreSQL not reachable';
        }
        putenv('CIS_ORIGIN=http://localhost:8099');
        $_SESSION = [];
        $db = Database::get('identity');
        $account = $db->query("INSERT INTO accounts (username, display_name, role, password_hash) VALUES ('test.passkey." . bin2hex(random_bytes(4)) . "', 'Test', 'ADMIN', 'x') RETURNING id")->fetchColumn();
        try {
            $auth = new TestAuthenticator('localhost', 'http://localhost:8099');
            $opts = WebAuthn::registrationOptions(['id' => $account, 'username' => 't', 'name' => 'T'], []);
            WebAuthn::register($account, $auth->create($opts['challenge']), 'Test key');
            check(WebAuthn::credentialIds($account) === [$auth->credentialId], 'passkey not stored');

            $opts = WebAuthn::authenticationOptions([$auth->credentialId]);
            check(WebAuthn::authenticate($account, $auth->get($opts['challenge'])) === $account, 'valid sign-in refused');

            $replay = $auth->get(WebAuthn::authenticationOptions([])['challenge']);
            WebAuthn::authenticate($account, $replay);
            expectFailure(fn () => WebAuthn::authenticate($account, $replay), 'challenge reused');

            $opts = WebAuthn::authenticationOptions([]);
            expectFailure(fn () => WebAuthn::authenticate($account, $auth->get($opts['challenge'], 'https://phishing.example')), 'wrong origin accepted');

            $opts = WebAuthn::authenticationOptions([]);
            $auth->counter = 0; // a cloned key reports an old counter
            expectFailure(fn () => WebAuthn::authenticate($account, $auth->get($opts['challenge'])), 'cloned key accepted');

            $other = new TestAuthenticator('localhost', 'http://localhost:8099');
            $opts = WebAuthn::authenticationOptions([]);
            expectFailure(fn () => WebAuthn::authenticate($account, $other->get($opts['challenge'])), 'unknown key accepted');
        } finally {
            $admin = Database::admin('cis_identity');
            $admin->prepare('DELETE FROM passkeys WHERE account_id = ?')->execute([$account]);
            $admin->prepare('DELETE FROM accounts WHERE id = ?')->execute([$account]);
            putenv('CIS_ORIGIN');
        }
    },
];
