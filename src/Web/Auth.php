<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Core\Database;

/**
 * Officer sign-in. Step 2 uses passwords with lockout; step 3 adds passkeys (FIDO2) and
 * authenticator codes so officers reach assurance level 3.
 */
final class Auth
{
    private const MAX_FAILURES = 5;
    private const LOCK_MINUTES = 15;

    public static function hash(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    /** Returns null on success, or a message safe to show the user. */
    public static function attempt(string $username, string $password): ?string
    {
        $db = Database::get('identity');
        $stmt = $db->prepare('SELECT * FROM accounts WHERE username = ?');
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
            $failures = (int) $account['failed_logins'] + 1;
            $db->prepare('UPDATE accounts SET failed_logins = ?, locked_until = ? WHERE id = ?')->execute([
                $failures >= self::MAX_FAILURES ? 0 : $failures,
                $failures >= self::MAX_FAILURES ? date('c', time() + 60 * self::LOCK_MINUTES) : null,
                $account['id'],
            ]);
            return $generic;
        }
        $db->prepare('UPDATE accounts SET failed_logins = 0, locked_until = NULL, last_login_at = now() WHERE id = ?')->execute([$account['id']]);
        session_regenerate_id(true);
        $_SESSION['account'] = [
            'id' => $account['id'], 'username' => $account['username'], 'name' => $account['display_name'],
            'role' => $account['role'], 'node' => $account['node'], 'agency' => $account['agency'],
        ];
        return null;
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
    public static function require(array $roles): array
    {
        $user = self::user();
        if ($user === null) {
            throw new HttpError(401, 'Please sign in.');
        }
        if (!in_array($user['role'], $roles, true)) {
            throw new HttpError(403, 'Your role does not allow this.');
        }
        return $user;
    }

    /** Territory a registrar may work on; null means every territory (federal registrars). */
    public static function scope(array $user): ?string
    {
        return in_array($user['node'], ['lagos', 'osun', 'fct'], true) ? $user['node'] : null;
    }
}
