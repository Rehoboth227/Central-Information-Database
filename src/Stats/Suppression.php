<?php
declare(strict_types=1);

namespace Cis\Stats;

/**
 * Small-group rule for published totals.
 *
 * 1. Every category under the minimum (10) is moved into one "fewer than 10 each" bucket.
 * 2. If that bucket is itself under the minimum, or holds a single category (which anyone could
 *    work out by subtracting the others from the total), the next smallest category joins it.
 * 3. If nothing can make the bucket safe, it is dropped.
 * So no published number describes fewer than 10 people, and no hidden number can be recovered
 * by subtraction.
 */
final class Suppression
{
    public const MIN = 10;
    public const BUCKET = 'SUPPRESSED';

    /**
     * @param array<string,int> $counts category => count
     * @return array<string,int> safe to publish
     */
    public static function apply(array $counts, int $min = self::MIN): array
    {
        $counts = array_filter($counts, fn ($n) => $n > 0);
        asort($counts);
        $hidden = [];
        foreach ($counts as $category => $n) {
            if ($n < $min) {
                $hidden[$category] = $n;
                unset($counts[$category]);
            }
        }
        if ($hidden === []) {
            arsort($counts);
            return $counts;
        }
        while ((array_sum($hidden) < $min || count($hidden) === 1) && $counts !== []) {
            $category = array_key_first($counts); // smallest remaining
            $hidden[$category] = $counts[$category];
            unset($counts[$category]);
        }
        arsort($counts);
        if (array_sum($hidden) >= $min && count($hidden) > 1) {
            $counts[self::BUCKET] = array_sum($hidden);
        }
        return $counts;
    }
}
