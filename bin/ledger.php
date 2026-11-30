<?php
declare(strict_types=1);

/**
 *   php bin/ledger.php genesis        create block 0 on the federal node and replicate it
 *   php bin/ledger.php verify         check every node's chain and that all nodes agree
 *   php bin/ledger.php sync [node]    bring territory nodes up to date after an outage
 *   php bin/ledger.php status         show each node's height and head
 */

require __DIR__ . '/../src/bootstrap.php';

use Cis\Core\Nodes;
use Cis\Ledger\Ledger;

$command = $argv[1] ?? 'status';

switch ($command) {
    case 'genesis':
        $block = Ledger::genesis();
        echo $block ? "Genesis block created: {$block->blockHash}\n" : "Ledger already has a genesis block.\n";
        break;

    case 'sync':
        $nodes = isset($argv[2]) ? [$argv[2]] : Nodes::TERRITORIES;
        foreach ($nodes as $node) {
            echo str_pad($node, 7), Ledger::sync($node), " block(s) added\n";
        }
        break;

    case 'verify':
    case 'status':
        $result = Ledger::verifyAll();
        foreach ($result['nodes'] as $node => $r) {
            printf("%-7s %-8s height %-6s %s\n", $node, $r['ok'] ? 'OK' : 'FAIL', $r['height'] ?? '-', $r['error'] ?? substr((string) $r['head'], 0, 16));
        }
        $altered = array_keys(array_filter($result['nodes'], fn ($r) => !$r['ok'] && !str_starts_with((string) $r['error'], 'unreachable')));
        if ($altered) {
            echo 'TAMPERING DETECTED on: ' . implode(', ', $altered) . ". Investigate, then restore that node's ledger from a healthy node.\n";
        } elseif (!$result['in_sync']) {
            echo "Some nodes are behind. Run: php bin/ledger.php sync\n";
        } else {
            echo "All nodes hold the same chain.\n";
        }
        exit($result['ok'] ? 0 : 2);

    default:
        fwrite(STDERR, "Usage: php bin/ledger.php genesis|verify|sync [node]|status\n");
        exit(1);
}
