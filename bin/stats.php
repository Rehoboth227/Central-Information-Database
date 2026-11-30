<?php
declare(strict_types=1);

/**
 * Builds a new snapshot of anonymous national statistics:  php bin/stats.php
 * Run it on a schedule (for example nightly). It needs CIS_DATA_KEY to count religion and income.
 */

require __DIR__ . '/../src/bootstrap.php';

$started = microtime(true);
$r = (new Cis\Stats\SnapshotBuilder())->build();
printf("Snapshot %d: %d totals published, %d groups had small totals merged or hidden, ledger #%d, %.1fs\n",
    $r['snapshot'], $r['rows'], $r['suppressed_groups'], $r['ledger_height'], microtime(true) - $started);
