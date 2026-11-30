<?php
declare(strict_types=1);

namespace Cis\Core;

/**
 * The ledger nodes in the pilot. "fed" is the federal node that orders blocks;
 * the three territory nodes each keep a full verified copy of the chain.
 */
final class Nodes
{
    public const FEDERAL = 'fed';
    public const TERRITORIES = ['lagos', 'osun', 'fct'];

    /** @return list<string> */
    public static function all(): array
    {
        return [self::FEDERAL, ...self::TERRITORIES];
    }

    public static function label(string $node): string
    {
        return match ($node) {
            'fed' => 'Federal node (Abuja)',
            'lagos' => 'Lagos State node',
            'osun' => 'Osun State node',
            'fct' => 'FCT node',
            default => throw new \InvalidArgumentException("Unknown node {$node}"),
        };
    }

    public static function assertValid(string $node): void
    {
        if (!in_array($node, self::all(), true)) {
            throw new \InvalidArgumentException("Unknown node {$node}");
        }
    }
}
