<?php
declare(strict_types=1);

/**
 * Generates the synthetic NIMC, BVN, health and sensitive-attribute extracts.
 *
 *   php bin/generate.php                     5,000 people in each of Lagos, Osun and FCT
 *   php bin/generate.php --per=1000 --seed=7 smaller or different population
 *   php bin/generate.php --no-ledger         skip recording the dataset on the ledger
 *
 * Output: storage/synthetic/. The same seed always produces the same people.
 */

require __DIR__ . '/../src/bootstrap.php';

use Cis\Core\Nodes;
use Cis\Ledger\Ledger;
use Cis\Seed\PopulationGenerator;

$opts = getopt('', ['per::', 'seed::', 'no-ledger']);
$per = (int) ($opts['per'] ?? 5000);
$seed = (int) ($opts['seed'] ?? 2026);

$generator = new PopulationGenerator($seed);
$generator->generate(array_fill_keys(Nodes::TERRITORIES, $per));
$manifest = $generator->write(CIS_ROOT . '/storage/synthetic');

foreach ($manifest['people'] as $territory => $n) {
    printf("%-6s %5d NIMC records, %5d BVN records\n", $territory, $n, $manifest['bvn_records'][$territory]);
}
foreach ($manifest['injected'] as $kind => $n) {
    printf("injected %-13s %d\n", $kind, $n);
}

if (!isset($opts['no-ledger'])) {
    $result = Ledger::append('DATASET_GENERATED', Nodes::FEDERAL, $manifest);
    echo "Recorded on ledger at height {$result['block']->height}\n";
}
