<?php
declare(strict_types=1);

namespace Cis\Core;

/**
 * Deterministic JSON: object keys sorted, no whitespace, no escaped slashes or unicode.
 * Two systems hashing the same data must get the same bytes, or ledger hashes break.
 * Floats are rejected because their text form is not stable across platforms.
 */
final class CanonicalJson
{
    public static function encode(mixed $value): string
    {
        return json_encode(self::normalise($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function hash(mixed $value): string
    {
        return hash('sha256', self::encode($value));
    }

    private static function normalise(mixed $value): mixed
    {
        if (is_float($value)) {
            throw new \InvalidArgumentException('Floats are not allowed in canonical JSON; use integers or strings.');
        }
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map([self::class, 'normalise'], $value);
        }
        ksort($value, SORT_STRING);
        $out = [];
        foreach ($value as $k => $v) {
            $out[(string) $k] = self::normalise($v);
        }
        return (object) $out;
    }
}
