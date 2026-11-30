<?php
declare(strict_types=1);

namespace Cis\Core;

/**
 * Interface text lookup. English is the base; Hausa, Yoruba, Igbo and Pidgin files
 * (lang/ha.json, yo.json, ig.json, pcm.json) fall back to English for missing keys.
 */
final class Lang
{
    public const SUPPORTED = ['en', 'ha', 'yo', 'ig', 'pcm'];

    /** @var array<string,array<string,string>> */
    private static array $cache = [];

    public static function t(string $key, array $vars = [], string $lang = 'en'): string
    {
        $text = self::table($lang)[$key] ?? self::table('en')[$key] ?? $key;
        foreach ($vars as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }
        return $text;
    }

    /** @return array<string,string> */
    private static function table(string $lang): array
    {
        if (!in_array($lang, self::SUPPORTED, true)) {
            $lang = 'en';
        }
        if (!isset(self::$cache[$lang])) {
            $file = CIS_ROOT . '/lang/' . $lang . '.json';
            self::$cache[$lang] = is_file($file) ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
        }
        return self::$cache[$lang];
    }
}
