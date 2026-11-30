<?php
declare(strict_types=1);

namespace Cis\Web;

/** Hardened PHP session: strict cookies, idle timeout, CSRF token. */
final class Session
{
    public const IDLE_SECONDS = 900; // officers are signed out after 15 minutes of inactivity

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = ($_SERVER['HTTPS'] ?? '') === 'on';
        session_name($https ? '__Host-cis' : 'cis');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();

        $now = time();
        if (isset($_SESSION['last_seen']) && $now - $_SESSION['last_seen'] > self::IDLE_SECONDS) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash'] = 'You were signed out after 15 minutes of inactivity.';
        }
        $_SESSION['last_seen'] = $now;
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function csrf(): string
    {
        return $_SESSION['csrf'];
    }

    public static function checkCsrf(?string $token): void
    {
        if (!is_string($token) || !hash_equals(self::csrf(), $token)) {
            throw new HttpError(403, 'Your form expired. Go back, reload the page and try again.');
        }
    }

    public static function flash(?string $message = null): ?string
    {
        if ($message !== null) {
            $_SESSION['flash'] = $message;
            return null;
        }
        $m = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $m;
    }
}
