<?php
declare(strict_types=1);

namespace Cis\Identity;

use Cis\Core\Database;
use Cis\Ledger\Ledger;

/**
 * Finds records that may be the same person registered twice, across all territories.
 *
 * 1. Biometric: the matcher's 1:N clusters (strongest evidence).
 * 2. Demographic: same date of birth and similar-sounding surname, then names, birth state and
 *    phone are scored. Catches people with no usable fingerprints (young children, worn prints).
 * Nothing is merged automatically: every candidate goes to a registrar for review.
 */
final class DuplicateDetector
{
    public const DEMOGRAPHIC_THRESHOLD = 70;

    public function __construct(private readonly BiometricMatcher $matcher = new SimulatedBiometricMatcher())
    {
    }

    /** @return array{biometric:int, demographic:int, new_candidates:int, ledger_height:int} */
    public function run(): array
    {
        $db = Database::get('identity');
        $insert = $db->prepare(
            'INSERT INTO duplicate_candidates (person_a, person_b, match_score, method, reason)
             VALUES (?, ?, ?, ?, ?) ON CONFLICT (person_a, person_b) DO NOTHING'
        );
        $found = [];

        foreach ($this->matcher->clusters($db) as $cluster) {
            $ids = $cluster['ids'];
            for ($i = 0; $i < count($ids); $i++) {
                for ($j = $i + 1; $j < count($ids); $j++) {
                    $found[self::key($ids[$i], $ids[$j])] = [$cluster['score'], 'BIOMETRIC', 'Fingerprint templates match'];
                }
            }
        }
        $biometric = count($found);

        $people = $db->query(
            "SELECT id, first_name, middle_name, last_name, date_of_birth, sex, birth_state, phone, biometric_ref, father_nin, mother_nin, trim(nin) AS nin
             FROM persons WHERE status <> 'merged'"
        )->fetchAll();
        $blocks = [];
        foreach ($people as $p) {
            $blocks[$p['date_of_birth'] . '|' . metaphone(Validate::normaliseName($p['last_name']))][] = $p;
        }
        $demographic = 0;
        foreach ($blocks as $block) {
            for ($i = 0; $i < count($block); $i++) {
                for ($j = $i + 1; $j < count($block); $j++) {
                    [$score, $reason] = self::score($block[$i], $block[$j]);
                    $key = self::key($block[$i]['id'], $block[$j]['id']);
                    if ($score < self::DEMOGRAPHIC_THRESHOLD || isset($found[$key])) {
                        continue;
                    }
                    $found[$key] = [$score, 'DEMOGRAPHIC', $reason];
                    $demographic++;
                }
            }
        }

        $new = 0;
        $db->beginTransaction();
        foreach ($found as $key => [$score, $method, $reason]) {
            [$a, $b] = explode('|', $key);
            $insert->execute([$a, $b, $score, $method, $reason]);
            $new += $insert->rowCount();
        }
        $db->commit();

        $anchor = Ledger::append('DEDUPLICATION_RUN', 'fed', [
            'biometric_pairs' => $biometric, 'demographic_pairs' => $demographic, 'new_candidates' => $new,
            'threshold' => self::DEMOGRAPHIC_THRESHOLD,
        ]);
        return ['biometric' => $biometric, 'demographic' => $demographic, 'new_candidates' => $new, 'ledger_height' => $anchor['block']->height];
    }

    /**
     * @param bool $useBiometrics false only for measuring how demographics alone would perform
     * @return array{0:int,1:string} score 0-100 and a plain-language reason
     */
    public static function score(array $a, array $b, bool $useBiometrics = true): array
    {
        if ($a['sex'] !== $b['sex']) {
            return [0, 'different sex'];
        }
        // When both people have fingerprints on file and they differ, the biometric check wins.
        if ($useBiometrics && !empty($a['biometric_ref']) && !empty($b['biometric_ref']) && $a['biometric_ref'] !== $b['biometric_ref']) {
            return [0, 'fingerprints differ'];
        }
        // Parent and child, or siblings with different first names, are not duplicates.
        if (in_array($a['nin'], [$b['father_nin'], $b['mother_nin']], true) || in_array($b['nin'], [$a['father_nin'], $a['mother_nin']], true)) {
            return [0, 'family link'];
        }
        $fa = Validate::normaliseName($a['first_name']);
        $fb = Validate::normaliseName($b['first_name']);
        $score = 40;
        $reasons = ['same date of birth', 'similar surname'];
        if ($fa === $fb) {
            $score += 30;
            $reasons[] = 'same first name';
        } elseif (levenshtein($fa, $fb) <= 2) {
            $score += 20;
            $reasons[] = 'first name differs by a letter or two';
        } else {
            return [0, 'different first names'];
        }
        if (Validate::normaliseName($a['last_name']) === Validate::normaliseName($b['last_name'])) {
            $score += 10;
        }
        $ma = Validate::normaliseName((string) $a['middle_name']);
        $mb = Validate::normaliseName((string) $b['middle_name']);
        if ($ma !== '' && $ma === $mb) {
            $score += 10;
            $reasons[] = 'same middle name';
        } elseif ($ma !== '' && $mb !== '') {
            $score -= 15;
            $reasons[] = 'different middle names';
        }
        if ($a['birth_state'] !== null && $a['birth_state'] === $b['birth_state']) {
            $score += 5;
        }
        if ($a['phone'] !== null && $a['phone'] === $b['phone']) {
            $score += 15;
            $reasons[] = 'same phone';
        }
        return [max(0, min(95, $score)), implode(', ', $reasons)];
    }

    private static function key(string $a, string $b): string
    {
        return strcmp($a, $b) < 0 ? "{$a}|{$b}" : "{$b}|{$a}";
    }
}
