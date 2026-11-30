<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Auth\Totp;
use Cis\Auth\WebAuthn;
use Cis\Core\Database;

/**
 * Sign-in state and assurance levels (NIST SP 800-63):
 *   1  citizen: NIN + date of birth + SMS code          -> status only, can add a stronger factor
 *   2  citizen: SMS code + passkey or authenticator app -> full portal
 *   3  officer: password + passkey or authenticator app -> registrar and agency screens
 * (Pilot: level 3 in production also needs hardware-bound keys and fingerprint at the terminal.)
 */
final class Auth
{
    private const MAX_FAILURES = 5;
    private const LOCK_MINUTES = 15;

    public static function hash(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    /** Officer password step. Returns the account row, or a message safe to show. */
    public static function checkPassword(string $username, string $password): array|string
    {
        $db = Database::get('identity');
        $stmt = $db->prepare("SELECT * FROM accounts WHERE username = ? AND role <> 'CITIZEN'");
        $stmt->execute([$username]);
        $account = $stmt->fetch();
        $generic = 'Wrong username or password.';
        if (!$account || !$account['active']) {
            password_verify($password, self::hash('timing-equaliser')); // same work as a real check, so timing reveals nothing
            return $generic;
        }
        if ($account['locked_until'] !== null && strtotime($account['locked_until']) > time()) {
            return 'This account is locked after too many failed attempts. Try again in ' . self::LOCK_MINUTES . ' minutes.';
        }
        if (!password_verify($password, $account['password_hash'])) {
            self::recordFailure($account);
            return $generic;
        }
        return $account;
    }

    public static function recordFailure(array $account): void
    {
        $failures = (int) $account['failed_logins'] + 1;
        Database::get('identity')->prepare('UPDATE accounts SET failed_logins = ?, locked_until = ? WHERE id = ?')->execute([
            $failures >= self::MAX_FAILURES ? 0 : $failures,
            $failures >= self::MAX_FAILURES ? date('c', time() + 60 * self::LOCK_MINUTES) : null,
            $account['id'],
        ]);
    }

    /** First step passed; the second factor (or its setup) is still owed. */
    public static function setPending(array $account, string $stage, int $levelOnSuccess, array $extra = []): void
    {
        session_regenerate_id(true);
        unset($_SESSION['account']);
        $_SESSION['pending'] = ['account_id' => $account['id'], 'stage' => $stage, 'level' => $levelOnSuccess, 'at' => time()] + $extra;
    }

    public static function pending(?string $stage = null): ?array
    {
        $p = $_SESSION['pending'] ?? null;
        if ($p === null || time() - $p['at'] > 600 || ($stage !== null && $p['stage'] !== $stage)) {
            return null;
        }
        return $p;
    }

    public static function complete(string $accountId, int $level): array
    {
        $db = Database::get('identity');
        $stmt = $db->prepare('SELECT * FROM accounts WHERE id = ?');
        $stmt->execute([$accountId]);
        $a = $stmt->fetch() ?: throw new \RuntimeException('Account vanished.');
        $db->prepare('UPDATE accounts SET failed_logins = 0, locked_until = NULL, last_login_at = now() WHERE id = ?')->execute([$accountId]);
        session_regenerate_id(true);
        unset($_SESSION['pending']);
        $_SESSION['account'] = [
            'id' => $a['id'], 'username' => $a['username'], 'name' => $a['display_name'], 'role' => $a['role'],
            'node' => $a['node'], 'agency' => $a['agency'], 'person_id' => $a['person_id'], 'level' => $level,
        ];
        return $_SESSION['account'];
    }

    /** After adding a factor in a level-1 citizen session. */
    public static function raiseLevel(int $level): void
    {
        if (isset($_SESSION['account']) && $_SESSION['account']['level'] < $level) {
            session_regenerate_id(true);
            $_SESSION['account']['level'] = $level;
        }
    }

    public static function hasSecondFactor(string $accountId): bool
    {
        return Totp::hasConfirmed($accountId) || WebAuthn::credentialIds($accountId) !== [];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function user(): ?array
    {
        return $_SESSION['account'] ?? null;
    }

    /** @param list<string> $roles */
    public static function require(array $roles, int $minLevel = 3): array
    {
        $user = self::user();
        if ($user === null) {
            throw new HttpError(401, 'Please sign in.');
        }
        if (!in_array($user['role'], $roles, true)) {
            throw new HttpError(403, 'Your role does not allow this.');
        }
        if (($user['level'] ?? 0) < $minLevel) {
            throw new HttpError(403, 'This needs a stronger sign-in. Add a passkey or authenticator app first.');
        }
        return $user;
    }

    /** Territory a registrar may work on; null means every territory (federal registrars). */
    public static function scope(array $user): ?string
    {
        return in_array($user['node'], ['lagos', 'osun', 'fct'], true) ? $user['node'] : null;
    }

    public static function home(array $user): string
    {
        return match ($user['role']) {
            'CITIZEN' => '/me',
            'ADMIN' => '/admin/status',
            'DOCTOR' => '/health',
            'SECURITY' => '/security',
            'BORDER' => '/border',
            'COURT' => '/court',
            default => '/registrar',
        };
    }
}
