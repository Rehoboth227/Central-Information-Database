<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Core\Database;
use Cis\Identity\Review;

final class RegistrarController
{
    private const ROLES = ['REGISTRAR', 'ADMIN'];
    private const PAGE = 25;

    public function dashboard(): void
    {
        $user = Auth::require(self::ROLES);
        $scope = Auth::scope($user);
        $db = Database::get('identity');
        [$where, $args] = $this->scopeSql($scope, 'p');

        $kinds = $db->prepare("SELECT m.mismatch_kind, count(*) FROM mismatch_queue m JOIN persons p ON p.id = m.person_id
                               WHERE m.status = 'OPEN' {$where} GROUP BY 1 ORDER BY 2 DESC");
        $kinds->execute($args);
        $dups = $db->prepare("SELECT d.method, count(*) FROM duplicate_candidates d
                              JOIN persons pa ON pa.id = d.person_a JOIN persons pb ON pb.id = d.person_b
                              WHERE d.status = 'OPEN'" . ($scope ? ' AND (pa.home_node = ? OR pb.home_node = ?)' : '') . ' GROUP BY 1');
        $dups->execute($scope ? [$scope, $scope] : []);
        $people = $db->prepare("SELECT status, count(*) FROM persons p WHERE true {$where} GROUP BY 1");
        $people->execute($args);

        echo View::render('registrar/dashboard', [
            'scope' => $scope,
            'kinds' => $kinds->fetchAll(\PDO::FETCH_KEY_PAIR),
            'dups' => $dups->fetchAll(\PDO::FETCH_KEY_PAIR),
            'people' => $people->fetchAll(\PDO::FETCH_KEY_PAIR),
            'packets' => $this->packetCounts($scope),
        ], 'Registrar');
    }

    public function mismatches(): void
    {
        $user = Auth::require(self::ROLES);
        $scope = Auth::scope($user);
        $kind = in_array($_GET['kind'] ?? '', ['NAME_SPELLING', 'NAME_ORDER', 'DOB', 'PHONE', 'OTHER'], true) ? $_GET['kind'] : null;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        [$where, $args] = $this->scopeSql($scope, 'p');
        if ($kind) {
            $where .= ' AND m.mismatch_kind = ?';
            $args[] = $kind;
        }
        $db = Database::get('identity');
        $count = $db->prepare("SELECT count(*) FROM mismatch_queue m JOIN persons p ON p.id = m.person_id WHERE m.status = 'OPEN' {$where}");
        $count->execute($args);
        $rows = $db->prepare("SELECT m.id, m.mismatch_kind, m.field_name, m.nimc_value, m.bvn_value, m.created_at, p.home_node
                              FROM mismatch_queue m JOIN persons p ON p.id = m.person_id
                              WHERE m.status = 'OPEN' {$where} ORDER BY m.id LIMIT " . self::PAGE . ' OFFSET ' . (($page - 1) * self::PAGE));
        $rows->execute($args);
        echo View::render('registrar/mismatches', [
            'rows' => $rows->fetchAll(), 'total' => (int) $count->fetchColumn(), 'page' => $page, 'per' => self::PAGE, 'kind' => $kind,
        ], 'Mismatch queue');
    }

    public function mismatch(string $id): void
    {
        $user = Auth::require(self::ROLES);
        $db = Database::get('identity');
        $stmt = $db->prepare('SELECT m.*, p.id AS pid, trim(p.nin) AS pnin, p.first_name, p.middle_name, p.last_name, p.date_of_birth, p.sex,
                                     p.phone, p.home_node, a.lga, a.street
                              FROM mismatch_queue m JOIN persons p ON p.id = m.person_id
                              LEFT JOIN addresses a ON a.person_id = p.id AND a.valid_to IS NULL WHERE m.id = ?');
        $stmt->execute([(int) $id]);
        $item = $stmt->fetch();
        $scope = Auth::scope($user);
        if (!$item || ($scope !== null && $item['home_node'] !== $scope)) {
            throw new HttpError(404, 'Mismatch not found in your territory.');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            try {
                (new Review($user))->resolveMismatch((int) $id, (string) ($_POST['resolution'] ?? ''), (string) ($_POST['new_value'] ?? ''), (string) ($_POST['evidence'] ?? ''));
                Session::flash("Mismatch #{$id} resolved and recorded on the ledger.");
                Router::redirect('/registrar/mismatches');
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        if ($item['status'] === 'OPEN') {
            (new Review($user))->logAccess($item['pid'], "Reviewing mismatch #{$id}");
        }
        echo View::render('registrar/mismatch', ['item' => $item, 'error' => $error ?? null, 'old' => $_POST], "Mismatch #{$id}");
    }

    public function duplicates(): void
    {
        $user = Auth::require(self::ROLES);
        $scope = Auth::scope($user);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $db = Database::get('identity');
        $filter = $scope ? ' AND (pa.home_node = ? OR pb.home_node = ?)' : '';
        $args = $scope ? [$scope, $scope] : [];
        $count = $db->prepare("SELECT count(*) FROM duplicate_candidates d JOIN persons pa ON pa.id = d.person_a JOIN persons pb ON pb.id = d.person_b WHERE d.status = 'OPEN' {$filter}");
        $count->execute($args);
        $rows = $db->prepare("SELECT d.id, d.match_score, d.method, d.reason, pa.first_name || ' ' || pa.last_name AS a_name, pa.home_node AS a_node,
                                     pb.first_name || ' ' || pb.last_name AS b_name, pb.home_node AS b_node
                              FROM duplicate_candidates d JOIN persons pa ON pa.id = d.person_a JOIN persons pb ON pb.id = d.person_b
                              WHERE d.status = 'OPEN' {$filter} ORDER BY d.match_score DESC, d.id LIMIT " . self::PAGE . ' OFFSET ' . (($page - 1) * self::PAGE));
        $rows->execute($args);
        echo View::render('registrar/duplicates', [
            'rows' => $rows->fetchAll(), 'total' => (int) $count->fetchColumn(), 'page' => $page, 'per' => self::PAGE,
        ], 'Possible duplicates');
    }

    public function duplicate(string $id): void
    {
        $user = Auth::require(self::ROLES);
        $db = Database::get('identity');
        $stmt = $db->prepare('SELECT * FROM duplicate_candidates WHERE id = ?');
        $stmt->execute([(int) $id]);
        $cand = $stmt->fetch() ?: throw new HttpError(404, 'Case not found.');
        $person = $db->prepare('SELECT p.*, trim(p.nin) AS nin, a.state, a.lga, a.street,
                                       (SELECT count(*) FROM bvn_links b WHERE b.person_id = p.id) AS bvns
                                FROM persons p LEFT JOIN addresses a ON a.person_id = p.id AND a.valid_to IS NULL WHERE p.id = ?');
        $person->execute([$cand['person_a']]);
        $a = $person->fetch();
        $person->execute([$cand['person_b']]);
        $b = $person->fetch();
        $scope = Auth::scope($user);
        if ($scope !== null && !in_array($scope, [$a['home_node'], $b['home_node']], true)) {
            throw new HttpError(404, 'Case not found in your territory.');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            try {
                (new Review($user))->decideDuplicate((int) $id, (string) ($_POST['decision'] ?? ''), $_POST['master'] ?? null, (string) ($_POST['evidence'] ?? ''));
                Session::flash("Case #{$id} decided and recorded on the ledger.");
                Router::redirect('/registrar/duplicates');
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        if ($cand['status'] === 'OPEN') {
            $review = new Review($user);
            $review->logAccess($a['id'], "Reviewing possible duplicate #{$id}");
            $review->logAccess($b['id'], "Reviewing possible duplicate #{$id}");
        }
        echo View::render('registrar/duplicate', ['cand' => $cand, 'a' => $a, 'b' => $b, 'error' => $error ?? null], "Possible duplicate #{$id}");
    }

    /** @return array{0:string,1:list<string>} */
    private function scopeSql(?string $scope, string $alias): array
    {
        return $scope ? [" AND {$alias}.home_node = ?", [$scope]] : ['', []];
    }

    private function packetCounts(?string $scope): array
    {
        $out = [];
        foreach ($scope ? [$scope] : ['lagos', 'osun', 'fct'] as $node) {
            try {
                $out[$node] = Database::node($node)->query('SELECT status, count(*) FROM enrolment_packets GROUP BY 1')->fetchAll(\PDO::FETCH_KEY_PAIR);
            } catch (\Throwable) {
                $out[$node] = null;
            }
        }
        return $out;
    }
}
