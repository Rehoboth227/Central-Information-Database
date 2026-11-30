<?php
declare(strict_types=1);

namespace Cis\Core;

/**
 * Interface text. English (en) is the base; Hausa (ha), Yoruba (yo), Igbo (ig) and Nigerian Pidgin
 * (pcm) fall back to English key by key. Citizen-facing pages, SMS and USSD are translated;
 * officer screens stay in English.
 */
final class Lang
{
    public const SUPPORTED = ['en', 'ha', 'yo', 'ig', 'pcm'];
    public const NAMES = ['en' => 'English', 'ha' => 'Hausa', 'yo' => 'Yorùbá', 'ig' => 'Igbo', 'pcm' => 'Pidgin'];

    /** @var array<string,array<string,string>> */
    private static array $cache = [];
    private static string $current = 'en';

    public static function t(string $key, array $vars = [], ?string $lang = null): string
    {
        $lang ??= self::$current;
        $text = self::table($lang)[$key] ?? self::table('en')[$key] ?? $key;
        foreach ($vars as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }
        return $text;
    }

    public static function current(): string
    {
        return self::$current;
    }

    public static function set(string $lang): void
    {
        self::$current = in_array($lang, self::SUPPORTED, true) ? $lang : 'en';
    }

    /** Chooses the language for a web request: ?lang=, then the cookie, then the browser's preference. */
    public static function fromRequest(): string
    {
        $asked = $_GET['lang'] ?? null;
        if (is_string($asked) && in_array($asked, self::SUPPORTED, true)) {
            setcookie('lang', $asked, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true, 'secure' => ($_SERVER['HTTPS'] ?? '') === 'on']);
            self::set($asked);
            return $asked;
        }
        $cookie = $_COOKIE['lang'] ?? null;
        if (is_string($cookie) && in_array($cookie, self::SUPPORTED, true)) {
            self::set($cookie);
            return $cookie;
        }
        foreach (explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
            $code = strtolower(trim(explode(';', $part)[0]));
            $code = $code === 'en-ng' ? 'en' : explode('-', $code)[0];
            if (in_array($code, self::SUPPORTED, true)) {
                self::set($code);
                return $code;
            }
        }
        self::set('en');
        return 'en';
    }

    /** @return array<string,string> */
    public static function table(string $lang): array
    {
        if (!in_array($lang, self::SUPPORTED, true)) {
            $lang = 'en';
        }
        if (!isset(self::$cache[$lang])) {
            $file = CIS_ROOT . '/lang/' . $lang . '.json';
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
            unset($data['_meta']);
            self::$cache[$lang] = $data;
        }
        return self::$cache[$lang];
    }
}
