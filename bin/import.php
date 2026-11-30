<?php
declare(strict_types=1);

/**
 * Imports the synthetic extracts for every territory (or one):
 * NIMC records, health profiles, encrypted religion and income, then BVN reconciliation.
 *
 *   php bin/import.php
 *   php bin/import.php --territory=osun
 */

require __DIR__ . '/../src/bootstrap.php';

use Cis\Core\Nodes;
use Cis\Identity\Importer;

$opts = getopt('', ['territory::', 'dir::']);
$territories = isset($opts['territory']) ? [$opts['territory']] : Nodes::TERRITORIES;
$dir = $opts['dir'] ?? CIS_ROOT . '/storage/synthetic';
$importer = new Importer('import-cli');

foreach ($territories as $t) {
    Nodes::assertValid($t);
    foreach ([
        'NIMC' => fn () => $importer->importNimc($t, "{$dir}/{$t}/nimc.csv"),
        'HEALTH' => fn () => $importer->importHealth($t, "{$dir}/{$t}/health.csv"),
        'SENSITIVE' => fn () => $importer->importSensitive($t, "{$dir}/{$t}/sensitive.csv"),
        'BVN' => fn () => $importer->reconcileBvn($t, "{$dir}/{$t}/bvn.csv"),
    ] as $source => $run) {
        $started = microtime(true);
        $r = $run();
        printf("%-6s %-9s %-8s read %5d  loaded %5d  rejected %3d%s%s  %.1fs\n",
            $t, $source, $r['status'] === 'imported' ? 'ok' : 'skipped', $r['read'], $r['loaded'], count($r['rejected']),
            isset($r['mismatches_queued']) ? "  mismatches queued {$r['mismatches_queued']}" : '',
            isset($r['ledger_height']) ? "  ledger #{$r['ledger_height']}" : '',
            microtime(true) - $started);
        foreach (array_slice($r['rejected'], 0, 3) as $why) {
            echo "         {$why}\n";
        }
    }
}
