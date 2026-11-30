<?php
declare(strict_types=1);

/**
 * Scores the import against the generator's ground truth: how many injected problems were
 * caught (recall) and how many flags were real problems (precision).
 *   php bin/score.php
 */

require __DIR__ . '/../src/bootstrap.php';

use Cis\Core\Database;
use Cis\Identity\Csv;

$truth = iterator_to_array(Csv::rows(CIS_ROOT . '/storage/synthetic/ground_truth.csv'), false);
$db = Database::get('identity');

// BVN mismatches, judged per NIN, plus whether the kind was classified correctly.
$expectedKind = ['misspelt_name' => 'NAME_SPELLING', 'swapped_names' => 'NAME_ORDER', 'wrong_dob' => 'DOB', 'other_phone' => 'PHONE'];
$injected = [];
foreach ($truth as $t) {
    if ($t['kind'] === 'BVN_MISMATCH') {
        $injected[$t['nin']] = $expectedKind[$t['detail']];
    }
}
$flagged = [];
foreach ($db->query('SELECT trim(nin) AS nin, mismatch_kind FROM mismatch_queue') as $r) {
    $flagged[$r['nin']][] = $r['mismatch_kind'];
}
$hit = count(array_intersect_key($flagged, $injected));
$rightKind = count(array_filter(array_keys($injected), fn ($nin) => in_array($injected[$nin], $flagged[$nin] ?? [], true)));
report('BVN mismatches', count($injected), count($flagged), $hit);
printf("  classified correctly: %d of %d\n", $rightKind, $hit);

// Duplicates, judged per pair of NINs.
$pairs = fn (string $a, string $b) => min($a, $b) . '|' . max($a, $b);
$injectedPairs = [];
foreach ($truth as $t) {
    if ($t['kind'] === 'DUPLICATE') {
        $injectedPairs[$pairs($t['nin'], $t['related_nin'])] = $t['detail'];
    }
}
foreach (['BIOMETRIC', 'DEMOGRAPHIC'] as $method) {
    $found = [];
    $stmt = $db->prepare(
        'SELECT trim(a.nin) AS a, trim(b.nin) AS b FROM duplicate_candidates d
         JOIN persons a ON a.id = d.person_a JOIN persons b ON b.id = d.person_b WHERE d.method = ?'
    );
    $stmt->execute([$method]);
    foreach ($stmt as $r) {
        $found[$pairs($r['a'], $r['b'])] = true;
    }
    report("Duplicates ({$method})", count($injectedPairs), count($found), count(array_intersect_key($found, $injectedPairs)));
}

// How would demographics alone do if no fingerprints existed (e.g. young children)?
$byNin = [];
foreach ($db->query('SELECT trim(nin) AS nin, first_name, middle_name, last_name, date_of_birth, sex, birth_state, phone, biometric_ref, father_nin, mother_nin FROM persons') as $p) {
    $byNin[$p['nin']] = $p;
}
$caught = 0;
foreach (array_keys($injectedPairs) as $key) {
    [$a, $b] = explode('|', $key);
    $caught += Cis\Identity\DuplicateDetector::score($byNin[$a], $byNin[$b], false)[0] >= Cis\Identity\DuplicateDetector::DEMOGRAPHIC_THRESHOLD ? 1 : 0;
}
printf("Demographic rules alone (no fingerprints) would catch %d of %d planted duplicates (%.1f%%)\n", $caught, count($injectedPairs), 100 * $caught / max(1, count($injectedPairs)));

function report(string $label, int $injected, int $flagged, int $hit): void
{
    printf("%-26s injected %4d  flagged %4d  caught %4d  recall %5.1f%%  precision %5.1f%%\n",
        $label, $injected, $flagged, $hit, $injected ? 100 * $hit / $injected : 0, $flagged ? 100 * $hit / $flagged : 0);
}
