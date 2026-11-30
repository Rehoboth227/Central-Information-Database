<?php
declare(strict_types=1);

use Cis\Core\Lang;

// GSM 03.38 basic character set plus extension table: what every basic phone can show in SMS and USSD.
const GSM7 = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€";

$en = Lang::table('en');
$placeholders = function (string $s): array { preg_match_all('/\{(\w+)\}/', $s, $m); sort($m[1]); return $m[1]; };
// Officer-only screens stay in English.
$citizenKeys = array_filter(array_keys($en), fn ($k) => !str_starts_with($k, 'status.') && $k !== 'app.pilot' && $k !== 'status.notice' || $k === 'status.notice');
$phoneKeys = array_filter(array_keys($en), fn ($k) => str_starts_with($k, 'ussd.') || str_starts_with($k, 'sms.'));

$tests = [];
foreach (['ha', 'yo', 'ig', 'pcm'] as $lang) {
    $table = Lang::table($lang);
    $tests["{$lang}: no keys that English does not have"] = function () use ($table, $en) {
        $extra = array_diff(array_keys($table), array_keys($en));
        check($extra === [], 'unknown keys: ' . implode(', ', $extra));
    };
    $tests["{$lang}: every citizen-facing text is translated"] = function () use ($table, $citizenKeys) {
        $missing = array_diff($citizenKeys, array_keys($table));
        check($missing === [], count($missing) . ' missing, e.g. ' . implode(', ', array_slice($missing, 0, 5)));
    };
    $tests["{$lang}: placeholders match English"] = function () use ($table, $en, $placeholders) {
        foreach ($table as $k => $v) {
            check($placeholders($v) === $placeholders($en[$k]), "{$k}: placeholders differ");
        }
    };
}
$tests['accented letters become plain GSM-7 letters for phones'] = function () {
    check(Cis\Auth\Sms::gsm7('Ọ̀ṣun ẹ̀rọ ƙasa ɗaya ị ₦50') === 'Osun ero kasa daya i N50', Cis\Auth\Sms::gsm7('Ọ̀ṣun ẹ̀rọ ƙasa ɗaya ị ₦50'));
};
$tests['USSD and SMS texts fit basic phones in every language'] = function () use ($phoneKeys) {
    foreach (Lang::SUPPORTED as $lang) {
        foreach ($phoneKeys as $k) {
            $template = Lang::t($k, [], $lang);
            foreach (preg_split('//u', preg_replace('/\{\w+\}/', '', $template), -1, PREG_SPLIT_NO_EMPTY) as $ch) {
                check(str_contains(GSM7, $ch), "{$lang} {$k}: the text itself has '{$ch}'; write it with plain letters");
            }
            // Inserted values (names, factor names) may carry accents: the gateway converts them.
            $text = Cis\Auth\Sms::gsm7(Lang::t($k, ['ref' => 'ENR-LAGOS-ABCD1234', 'prefix' => 'ENR-LAGOS-', 'code' => '123456', 'name' => 'Oluwaseun',
                'nin' => '12345678901', 'what' => Lang::t('factor.app', [], $lang), 'list' => 'NIMC Lagos (2); Pilot Clinic Ikeja (1)'], $lang));
            foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
                check(str_contains(GSM7, $ch), "{$lang} {$k}: character '{$ch}' needs Unicode SMS, which halves the length");
            }
            $limit = str_starts_with($k, 'ussd.') ? 182 : ($k === 'sms.otp' ? 160 : 306);
            check(mb_strlen($text) <= $limit, "{$lang} {$k}: " . mb_strlen($text) . " characters (limit {$limit})");
        }
    }
};
$tests['every text key used in a page exists in English'] = function () use ($en) {
    $missing = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CIS_ROOT . '/src')) as $f) {
        if ($f->getExtension() !== 'php') continue;
        preg_match_all("/(?:\\\$t|Lang::t)\\('([a-z0-9_.]+[a-z0-9_])'/i", (string) file_get_contents($f->getPathname()), $m);
        foreach ($m[1] as $key) {
            if (!isset($en[$key])) $missing[] = basename($f->getPathname()) . ': ' . $key;
        }
    }
    check($missing === [], implode('; ', array_unique($missing)));
};
return $tests;
