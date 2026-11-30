<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Core\Database;

/** Public, anonymous national statistics. Reads only the statistics database. */
final class StatsController
{
    public const AREAS = ['all', 'lagos', 'osun', 'fct'];

    public function dashboard(): void
    {
        $area = in_array($_GET['area'] ?? 'all', self::AREAS, true) ? $_GET['area'] ?? 'all' : 'all';
        $db = Database::get('stats');
        $snap = $db->query('SELECT * FROM stat_snapshots WHERE id = (SELECT max(snapshot_id) FROM stat_counts)')->fetch();
        if (!$snap) {
            echo View::render('stats/empty', [], 'National statistics');
            return;
        }
        $s = $db->prepare("SELECT dimension, category, count FROM stat_counts WHERE snapshot_id = ? AND node = ? AND lga = 'ALL'");
        $s->execute([$snap['id'], $area]);
        $dims = [];
        foreach ($s as $r) {
            $dims[$r['dimension']][$r['category']] = (int) $r['count'];
        }
        $areas = $db->prepare("SELECT node, count FROM stat_counts WHERE snapshot_id = ? AND lga = 'ALL' AND dimension = 'POPULATION' AND node <> 'all' ORDER BY count DESC");
        $areas->execute([$snap['id']]);
        $lgas = [];
        if ($area !== 'all') {
            $l = $db->prepare("SELECT lga, category, count FROM stat_counts WHERE snapshot_id = ? AND node = ? AND lga <> 'ALL' AND dimension IN ('POPULATION', 'ADULT')");
            $l->execute([$snap['id'], $area]);
            foreach ($l as $r) {
                $lgas[$r['lga']][$r['category']] = (int) $r['count'];
            }
            uasort($lgas, fn ($a, $b) => ($b['ALL'] ?? 0) <=> ($a['ALL'] ?? 0));
        }
        echo View::render('stats/dashboard', [
            'snap' => $snap, 'area' => $area, 'dims' => $dims, 'areas' => $areas->fetchAll(\PDO::FETCH_KEY_PAIR), 'lgas' => $lgas,
        ], 'National statistics');
    }

    /** SDMX-CSV 2.0 download of the latest snapshot. */
    public function csv(): void
    {
        $db = Database::get('stats');
        $snap = $db->query('SELECT * FROM stat_snapshots WHERE id = (SELECT max(snapshot_id) FROM stat_counts)')->fetch();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ng-identity-statistics-' . ($snap ? substr($snap['taken_at'], 0, 10) : 'empty') . '.csv"');
        $out = fopen('php://output', 'wb');
        fputcsv($out, ['STRUCTURE', 'STRUCTURE_ID', 'ACTION', 'REF_AREA', 'LGA', 'INDICATOR', 'CATEGORY', 'TIME_PERIOD', 'OBS_VALUE', 'OBS_STATUS'], ',', '"', '');
        if ($snap) {
            $s = $db->prepare('SELECT node, lga, dimension, category, count FROM stat_counts WHERE snapshot_id = ? ORDER BY node, lga, dimension, category');
            $s->execute([$snap['id']]);
            foreach ($s as $r) {
                fputcsv($out, ['dataflow', 'NG_PILOT:IDENTITY_REGISTER(1.0)', 'I', strtoupper($r['node']), $r['lga'], $r['dimension'], $r['category'],
                    substr($snap['taken_at'], 0, 10), $r['count'], $r['category'] === 'SUPPRESSED' ? 'C' : 'A'], ',', '"', '');
            }
        }
        fclose($out);
    }
}
