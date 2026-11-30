<?php
declare(strict_types=1);

/** Runs duplicate detection across all territories:  php bin/dedupe.php */

require __DIR__ . '/../src/bootstrap.php';

$r = (new Cis\Identity\DuplicateDetector())->run();
printf("Biometric matches: %d pairs\nDemographic matches: %d pairs\nNew candidates for review: %d\nRecorded on ledger at height %d\n",
    $r['biometric'], $r['demographic'], $r['new_candidates'], $r['ledger_height']);
