<?php
declare(strict_types=1);

use Cis\Core\Database;
use Cis\Core\Env;
use Cis\Ledger\Ledger;

$online = (function (): bool {
    try {
        Database::get('identity')->query('SELECT 1');
        return true;
    } catch (Throwable) {
        return false;
    }
})();
$skip = 'skip: PostgreSQL not reachable (run bin/setup.php first)';

return [
    'one agency cannot open another agency\'s database' => function () use ($online, $skip) {
        if (!$online) {
            return $skip;
        }
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=cis_health', Env::get('CIS_DB_HOST', '127.0.0.1'), Env::get('CIS_DB_PORT', '5432'));
        expectFailure(fn () => new PDO($dsn, 'cis_identity_app', Env::require('CIS_DB_PASSWORD_IDENTITY')), 'identity role connected to health');
    },
    'the application cannot change or delete ledger blocks' => function () use ($online, $skip) {
        if (!$online) {
            return $skip;
        }
        $pdo = Database::node('fed');
        check(str_contains(expectFailure(fn () => $pdo->exec("UPDATE ledger_blocks SET entry_type = 'X'"), 'update allowed'), 'permission denied'), 'wrong error');
        check(str_contains(expectFailure(fn () => $pdo->exec('DELETE FROM ledger_blocks'), 'delete allowed'), 'permission denied'), 'wrong error');
    },
    'the application cannot delete people' => function () use ($online, $skip) {
        if (!$online) {
            return $skip;
        }
        expectFailure(fn () => Database::get('identity')->exec('DELETE FROM persons'), 'delete allowed');
    },
    'the statistics store refuses totals under 10 people' => function () use ($online, $skip) {
        if (!$online) {
            return $skip;
        }
        $pdo = Database::get('stats');
        $pdo->beginTransaction();
        try {
            $id = $pdo->query("INSERT INTO stat_snapshots (note) VALUES ('test') RETURNING id")->fetchColumn();
            expectFailure(fn () => $pdo->exec("INSERT INTO stat_counts VALUES ({$id}, 'osun', 'Ila', 'religion', 'OTHER', 3)"), 'small cell stored');
        } finally {
            $pdo->rollBack();
        }
    },
    'a flag cannot be created without a court order' => function () use ($online, $skip) {
        if (!$online) {
            return $skip;
        }
        $pdo = Database::get('security');
        expectFailure(fn () => $pdo->exec("INSERT INTO flags (nin, flag_type, agency, court_reference, reason, created_by, review_on, expires_on)
            VALUES ('12345678901', 'TRAVEL_BAN', 'NIS', 'NO-SUCH-ORDER', 'test', 'test', '2027-01-01', '2027-06-01')"), 'flag without court order stored');
    },
    'a security lookup cannot be logged without a court order' => function () use ($online, $skip) {
        if (!$online) {
            return $skip;
        }
        expectFailure(fn () => Database::get('security')->exec("INSERT INTO sealed_access_log (officer_account, agency, subject_nin, court_reference, purpose)
            VALUES (gen_random_uuid(), 'NPF', '12345678901', 'NO-SUCH-ORDER', 'test')"), 'sealed lookup without court order stored');
    },
    'every ledger node verifies and agrees' => function () use ($online, $skip) {
        if (!$online) {
            return $skip;
        }
        $r = Ledger::verifyAll();
        check($r['ok'], 'ledger problem: ' . json_encode(array_column($r['nodes'], 'error')));
    },
];
