<?php
declare(strict_types=1);

namespace Cis\Ledger;

use Cis\Core\CanonicalJson;
use Cis\Core\Crypto;
use Cis\Core\Database;
use Cis\Core\Nodes;
use PDO;

/**
 * Permissioned hash-chain ledger for the pilot.
 *
 * The federal node orders blocks (like an orderer in Hyperledger Fabric). Each block is
 * signed by the node where the event happened, then sent to every territory node. Each
 * node checks the hash link and signature before storing it, and keeps a full copy.
 * A node that was offline catches up with sync(). Designed to be swapped for Fabric later
 * without changing callers: they only use append(), sync() and verify().
 */
final class Ledger
{
    private const ORDER_LOCK = 734_221;

    /**
     * Records an event. $payload is hashed and discarded: only its fingerprint is stored.
     * @return array{block:Block, replicated:list<string>, lagging:array<string,string>}
     */
    public static function append(string $entryType, string $originNode, array $payload, ?string $subjectNin = null): array
    {
        if (!preg_match('/^[A-Z][A-Z_]{2,39}$/', $entryType)) {
            throw new \InvalidArgumentException("Invalid entry type {$entryType}");
        }
        Nodes::assertValid($originNode);

        $orderer = Database::node(Nodes::FEDERAL);
        $orderer->beginTransaction();
        try {
            $orderer->query('SELECT pg_advisory_xact_lock(' . self::ORDER_LOCK . ')');
            $head = self::head($orderer);
            if ($head === null && $entryType !== 'GENESIS') {
                throw new \RuntimeException('Ledger has no genesis block. Run: php bin/ledger.php genesis');
            }
            $block = (new Block(
                $head === null ? 0 : $head->height + 1,
                $head?->blockHash ?? Block::ZERO_HASH,
                $originNode,
                $entryType,
                $subjectNin === null ? null : Crypto::subjectRef($subjectNin),
                CanonicalJson::hash($payload),
                (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),
            ))->sealed();
            self::store($orderer, $block, $head);
            $orderer->commit();
        } catch (\Throwable $e) {
            $orderer->rollBack();
            throw $e;
        }

        $replicated = [];
        $lagging = [];
        foreach (Nodes::TERRITORIES as $node) {
            try {
                self::sync($node);
                $replicated[] = $node;
            } catch (\Throwable $e) {
                $lagging[$node] = $e->getMessage();
            }
        }
        return ['block' => $block, 'replicated' => $replicated, 'lagging' => $lagging];
    }

    public static function genesis(): ?Block
    {
        if (self::head(Database::node(Nodes::FEDERAL)) !== null) {
            return null;
        }
        $result = self::append('GENESIS', Nodes::FEDERAL, [
            'network' => 'nigeria-unified-identity-pilot',
            'nodes' => Nodes::all(),
            'public_keys' => NodeKeys::publicKeys(),
        ]);
        return $result['block'];
    }

    /** Brings a territory node up to the federal node's height. Returns blocks added. */
    public static function sync(string $node): int
    {
        Nodes::assertValid($node);
        if ($node === Nodes::FEDERAL) {
            return 0;
        }
        $target = Database::node($node);
        $source = Database::node(Nodes::FEDERAL);
        $added = 0;
        $target->beginTransaction();
        try {
            $target->query('SELECT pg_advisory_xact_lock(' . self::ORDER_LOCK . ')');
            $head = self::head($target);
            $from = $head === null ? 0 : $head->height + 1;
            $stmt = $source->prepare('SELECT * FROM ledger_blocks WHERE height >= ? ORDER BY height');
            $stmt->execute([$from]);
            while ($row = $stmt->fetch()) {
                $block = Block::fromRow($row);
                self::store($target, $block, $head);
                $head = $block;
                $added++;
            }
            $target->commit();
        } catch (\Throwable $e) {
            $target->rollBack();
            throw $e;
        }
        return $added;
    }

    /** Checks one node's full chain from genesis to head. */
    public static function verifyNode(string $node): array
    {
        $pdo = Database::node($node);
        $prev = null;
        $count = 0;
        foreach ($pdo->query('SELECT * FROM ledger_blocks ORDER BY height') as $row) {
            $block = Block::fromRow($row);
            $error = self::linkProblem($block, $prev) ?? $block->problem();
            if ($error !== null) {
                return ['ok' => false, 'height' => $prev?->height, 'head' => $prev?->blockHash, 'blocks' => $count, 'error' => $error];
            }
            $prev = $block;
            $count++;
        }
        return ['ok' => true, 'height' => $prev?->height, 'head' => $prev?->blockHash, 'blocks' => $count, 'error' => null];
    }

    /** Verifies every node and checks they all hold the same chain. */
    public static function verifyAll(): array
    {
        $nodes = [];
        foreach (Nodes::all() as $node) {
            try {
                $nodes[$node] = self::verifyNode($node);
            } catch (\Throwable $e) {
                $nodes[$node] = ['ok' => false, 'height' => null, 'head' => null, 'blocks' => 0, 'error' => 'unreachable: ' . $e->getMessage()];
            }
        }
        $heads = array_unique(array_filter(array_column($nodes, 'head')));
        $allOk = !in_array(false, array_column($nodes, 'ok'), true);
        return ['ok' => $allOk && count($heads) === 1, 'in_sync' => count($heads) === 1, 'nodes' => $nodes];
    }

    private static function head(PDO $pdo): ?Block
    {
        $row = $pdo->query('SELECT * FROM ledger_blocks ORDER BY height DESC LIMIT 1')->fetch();
        return $row ? Block::fromRow($row) : null;
    }

    /** A node accepts a block only if it is valid and extends its own head. */
    private static function store(PDO $pdo, Block $block, ?Block $head): void
    {
        $error = self::linkProblem($block, $head) ?? $block->problem();
        if ($error !== null) {
            throw new \RuntimeException("Block rejected: {$error}");
        }
        $row = $block->toRow();
        $cols = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        $pdo->prepare("INSERT INTO ledger_blocks ({$cols}) VALUES ({$marks})")->execute(array_values($row));
    }

    private static function linkProblem(Block $block, ?Block $prev): ?string
    {
        $expectedHeight = $prev === null ? 0 : $prev->height + 1;
        $expectedPrev = $prev?->blockHash ?? Block::ZERO_HASH;
        if ($block->height !== $expectedHeight) {
            return "block {$block->height}: expected height {$expectedHeight}";
        }
        if ($block->prevHash !== $expectedPrev) {
            return "block {$block->height}: does not link to the block before it";
        }
        return null;
    }
}
