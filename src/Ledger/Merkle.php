<?php
declare(strict_types=1);

namespace Cis\Ledger;

/**
 * Merkle tree over record hashes (RFC 6962 style: leaf and node hashes are domain-separated).
 * One ledger block can anchor thousands of records; any single record can later be proven
 * to be part of that batch with a short proof, without revealing the other records.
 */
final class Merkle
{
    /** @param list<string> $leafHexes */
    public static function root(array $leafHexes): string
    {
        if ($leafHexes === []) {
            return hash('sha256', '');
        }
        $level = array_map([self::class, 'leaf'], $leafHexes);
        while (count($level) > 1) {
            $next = [];
            for ($i = 0, $n = count($level); $i < $n; $i += 2) {
                $next[] = isset($level[$i + 1]) ? self::node($level[$i], $level[$i + 1]) : $level[$i];
            }
            $level = $next;
        }
        return bin2hex($level[0]);
    }

    /** @return list<array{0:string,1:string}> list of [side ('L'|'R'), sibling hash hex] */
    public static function proof(array $leafHexes, int $index): array
    {
        $level = array_map([self::class, 'leaf'], $leafHexes);
        $proof = [];
        while (count($level) > 1) {
            $sibling = $index % 2 === 0 ? $index + 1 : $index - 1;
            if (isset($level[$sibling])) {
                $proof[] = [$index % 2 === 0 ? 'R' : 'L', bin2hex($level[$sibling])];
            }
            $next = [];
            for ($i = 0, $n = count($level); $i < $n; $i += 2) {
                $next[] = isset($level[$i + 1]) ? self::node($level[$i], $level[$i + 1]) : $level[$i];
            }
            $level = $next;
            $index = intdiv($index, 2);
        }
        return $proof;
    }

    public static function verify(string $leafHex, array $proof, string $rootHex): bool
    {
        $hash = self::leaf($leafHex);
        foreach ($proof as [$side, $siblingHex]) {
            $sibling = hex2bin($siblingHex);
            $hash = $side === 'R' ? self::node($hash, $sibling) : self::node($sibling, $hash);
        }
        return hash_equals($rootHex, bin2hex($hash));
    }

    private static function leaf(string $hex): string
    {
        return hash('sha256', "\x00" . $hex, true);
    }

    private static function node(string $left, string $right): string
    {
        return hash('sha256', "\x01" . $left . $right, true);
    }
}
