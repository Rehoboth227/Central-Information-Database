<?php
declare(strict_types=1);

namespace Cis\Stats;

use Cis\Core\CanonicalJson;
use Cis\Core\Crypto;
use Cis\Core\Database;
use Cis\Ledger\Ledger;

/**
 * Builds a snapshot of anonymous totals from the identity and health databases and writes it to
 * the statistics database. Runs as a batch job: it is the only place where religion and income are
 * decrypted, and only to be counted. Nothing that identifies a person leaves this class.
 */
final class SnapshotBuilder
{
    public const AGE_BANDS = ['0-4', '5-9', '10-14', '15-19', '20-24', '25-29', '30-34', '35-39', '40-44', '45-49', '50-54', '55-59', '60-64', '65-69', '70-74', '75-79', '80+'];

    /** @return array{snapshot:int, rows:int, suppressed_groups:int, ledger_height:int} */
    public function build(string $today = 'today'): array
    {
        $now = new \DateTimeImmutable($today);
        $genotype = $blood = [];
        foreach (Database::get('health')->query('SELECT trim(nin) AS nin, genotype, blood_group FROM health_profiles') as $h) {
            $genotype[$h['nin']] = $h['genotype'];
            $blood[$h['nin']] = $h['blood_group'];
        }

        $groups = []; // "node|lga|dimension" => [category => count]
        $add = function (string $node, string $lga, string $dim, ?string $cat) use (&$groups): void {
            if ($cat === null || $cat === '') {
                return;
            }
            $groups["{$node}|{$lga}|{$dim}"][$cat] = ($groups["{$node}|{$lga}|{$dim}"][$cat] ?? 0) + 1;
        };

        $rows = Database::get('identity')->query(
            "SELECT trim(p.nin) AS nin, p.sex, p.date_of_birth, p.home_node, p.registered_via, a.lga,
                    s.religion_enc, s.religion_in_stats, s.income_bracket_enc,
                    EXISTS (SELECT 1 FROM bvn_links b WHERE b.person_id = p.id AND b.verified) AS bvn
             FROM persons p
             LEFT JOIN addresses a ON a.person_id = p.id AND a.valid_to IS NULL
             LEFT JOIN sensitive_attributes s ON s.person_id = p.id
             WHERE p.status IN ('active', 'provisional')"
        );
        foreach ($rows as $r) {
            $age = (new \DateTimeImmutable($r['date_of_birth']))->diff($now)->y;
            $band = self::AGE_BANDS[min(16, intdiv($age, 5))];
            $religion = 'NOT_STATED';
            if ($r['religion_enc'] !== null && $r['religion_in_stats']) {
                $religion = Crypto::decrypt(stream_get_contents($r['religion_enc']), 'religion:' . $r['nin']);
            }
            $income = $age < 18 ? null : 'NOT_STATED';
            if ($age >= 18 && $r['income_bracket_enc'] !== null) {
                $income = Crypto::decrypt(stream_get_contents($r['income_bracket_enc']), 'income:' . $r['nin']);
            }
            foreach ([$r['home_node'], 'all'] as $node) {
                $add($node, 'ALL', 'POPULATION', 'ALL');
                $add($node, 'ALL', 'SEX', $r['sex']);
                $add($node, 'ALL', 'AGE_BAND', $band);
                $add($node, 'ALL', 'AGE_SEX', $r['sex'] . ':' . $band);
                $add($node, 'ALL', 'AGE_GROUP', $age < 18 ? 'UNDER_18' : ($age < 65 ? '18_64' : '65_PLUS'));
                $add($node, 'ALL', 'RELIGION', $age >= 18 ? $religion : null);
                $add($node, 'ALL', 'INCOME', $income);
                $add($node, 'ALL', 'GENOTYPE', $genotype[$r['nin']] ?? 'NOT_RECORDED');
                $add($node, 'ALL', 'BLOOD_GROUP', $blood[$r['nin']] ?? 'NOT_RECORDED');
                $add($node, 'ALL', 'BVN_LINKED', $age >= 18 ? ($r['bvn'] ? 'YES' : 'NO') : null);
                $add($node, 'ALL', 'REGISTERED_VIA', $r['registered_via']);
            }
            if ($r['lga'] !== null) {
                $add($r['home_node'], $r['lga'], 'POPULATION', 'ALL');
                $add($r['home_node'], $r['lga'], 'SEX', $r['sex']);
                // Two groups only at LGA level: three would leave 65+ under 10 in small LGAs and hide more than needed.
                $add($r['home_node'], $r['lga'], 'ADULT', $age < 18 ? 'UNDER_18' : '18_PLUS');
            }
        }

        $stats = Database::get('stats');
        $stats->beginTransaction();
        try {
            $snapshot = (int) $stats->query("INSERT INTO stat_snapshots (min_cell_size, note) VALUES (" . Suppression::MIN . ", 'Registered population, synthetic pilot data') RETURNING id")->fetchColumn();
            $ins = $stats->prepare('INSERT INTO stat_counts (snapshot_id, node, lga, dimension, category, count) VALUES (?, ?, ?, ?, ?, ?)');
            $written = 0;
            $suppressed = 0;
            $published = [];
            ksort($groups);
            foreach ($groups as $key => $counts) {
                [$node, $lga, $dim] = explode('|', $key);
                $safe = Suppression::apply($counts);
                if (count($safe) !== count($counts)) {
                    $suppressed++;
                }
                foreach ($safe as $cat => $n) {
                    $ins->execute([$snapshot, $node, $lga, $dim, $cat, $n]);
                    $published[] = [$node, $lga, $dim, $cat, $n];
                    $written++;
                }
            }
            $anchor = Ledger::append('STATS_SNAPSHOT', 'fed', ['snapshot' => $snapshot, 'rows' => $written, 'sha256' => CanonicalJson::hash($published)]);
            $stats->commit();
        } catch (\Throwable $e) {
            $stats->rollBack();
            throw $e;
        }
        return ['snapshot' => $snapshot, 'rows' => $written, 'suppressed_groups' => $suppressed, 'ledger_height' => $anchor['block']->height];
    }
}
