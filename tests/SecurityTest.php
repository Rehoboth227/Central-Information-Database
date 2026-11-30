<?php
declare(strict_types=1);

// These tests write to the development database: they leave TEST- court orders, flags and
// sealed-log entries behind (the sealed log cannot be deleted, by design).

use Cis\Core\Database;
use Cis\Health\HealthRecords;
use Cis\Security\CourtOrders;
use Cis\Security\SecurityService;

$online = (function (): bool {
    try { Database::get('security')->query('SELECT 1'); return true; } catch (Throwable) { return false; }
})();
$skip = 'skip: PostgreSQL not reachable';

$people = $online ? Database::get('identity')->query("SELECT id, trim(nin) AS nin, phone FROM persons WHERE status = 'active' AND phone IS NOT NULL ORDER BY random() LIMIT 2")->fetchAll() : [];
$judge = ['id' => '00000000-0000-4000-8000-000000000001', 'username' => 'test.judge', 'name' => 'Test Judge', 'agency' => 'Test Court', 'node' => 'fed', 'role' => 'COURT'];
$npf = ['id' => '00000000-0000-4000-8000-000000000002', 'username' => 'test.npf', 'name' => 'Test NPF', 'agency' => 'NPF', 'node' => 'fed', 'role' => 'SECURITY'];
$nis = ['id' => '00000000-0000-4000-8000-000000000003', 'username' => 'test.nis', 'name' => 'Test NIS', 'agency' => 'NIS', 'node' => 'fed', 'role' => 'SECURITY'];
$desk = ['id' => '00000000-0000-4000-8000-000000000004', 'username' => 'test.border', 'name' => 'Test border desk', 'agency' => 'NIS', 'node' => 'lagos', 'role' => 'BORDER'];
$ref = fn (string $k) => 'TEST/' . str_replace('_', '-', $k) . '/' . strtoupper(bin2hex(random_bytes(4)));
// The test officers must exist as accounts, because logs reference them.
if ($online) {
    $ins = Database::admin('cis_identity')->prepare("INSERT INTO accounts (id, username, display_name, role, agency, node, password_hash)
                                                     VALUES (?, ?, ?, ?, ?, ?, 'test-only-no-login') ON CONFLICT (id) DO NOTHING");
    foreach ([$judge, $npf, $nis, $desk, ['id' => '00000000-0000-4000-8000-000000000005', 'username' => 'test.doca', 'name' => 'Dr A', 'agency' => 'Test Clinic A', 'node' => 'lagos', 'role' => 'DOCTOR']] as $a) {
        $ins->execute([$a['id'], $a['username'], $a['name'], $a['role'], $a['agency'], $a['node']]);
    }
}
$order = fn (string $nin, string $agency, string $scope, string $ends = '+30 days') => CourtOrders::create($judge, [
    'reference' => $ref($scope), 'subject_nin' => $nin, 'agency' => $agency, 'scope' => $scope, 'expires_on' => date('Y-m-d', strtotime($ends)),
]);

return [
    'a lookup needs an order for this person, this agency and this purpose' => function () use ($online, $skip, $people, $order, $npf) {
        if (!$online) return $skip;
        [$a, $b] = $people;
        $lookup = $order($a['nin'], 'NPF', 'LOOKUP');
        $svc = new SecurityService($npf);
        check(str_contains(expectFailure(fn () => $svc->lookup($b['nin'], $lookup, 'Case 1'), 'other person'), 'different person'), 'person');
        check(str_contains(expectFailure(fn () => (new SecurityService(['agency' => 'DSS'] + $npf))->lookup($a['nin'], $lookup, 'Case 1'), 'other agency'), 'another agency'), 'agency');
        $flagOnly = $order($a['nin'], 'NPF', 'WATCHLIST');
        check(str_contains(expectFailure(fn () => $svc->lookup($a['nin'], $flagOnly, 'Case 1'), 'wrong scope'), 'does not allow'), 'scope');
        expectFailure(fn () => $svc->lookup($a['nin'], 'TEST/NO-SUCH-ORDER', 'Case 1'), 'unknown order');
    },
    'a lookup goes to the sealed log, never to the person\'s own access log' => function () use ($online, $skip, $people, $order, $npf) {
        if (!$online) return $skip;
        $a = $people[0];
        $count = fn (string $sql, string $arg) => (function () use ($sql, $arg) { $s = (str_contains($sql, 'sealed') ? Database::get('security') : Database::get('identity'))->prepare($sql); $s->execute([$arg]); return (int) $s->fetchColumn(); })();
        $sealed = $count('SELECT count(*) FROM sealed_access_log WHERE subject_nin = ?', $a['nin']);
        $open = $count('SELECT count(*) FROM access_log WHERE subject_person = ?', $a['id']);
        $r = (new SecurityService($npf))->lookup($a['nin'], $order($a['nin'], 'NPF', 'LOOKUP'), 'Case 2');
        check($r['person']['nin'] === $a['nin'], 'wrong record');
        check($count('SELECT count(*) FROM sealed_access_log WHERE subject_nin = ?', $a['nin']) === $sealed + 1, 'not in sealed log');
        check($count('SELECT count(*) FROM access_log WHERE subject_person = ?', $a['id']) === $open, 'leaked into the citizen access log');
    },
    'flags: limited to the order, removable only by their agency, and seen at the border only as REFER' => function () use ($online, $skip, $people, $order, $npf, $nis, $desk) {
        if (!$online) return $skip;
        $b = $people[1];
        $travel = $order($b['nin'], 'NPF', 'TRAVEL_BAN', '+20 days');
        $svc = new SecurityService($npf);
        expectFailure(fn () => $svc->createFlag($b['nin'], 'TRAVEL_BAN', $travel, 'Absconding suspect in case 3', date('Y-m-d'), date('Y-m-d', strtotime('+40 days'))), 'flag outlived its order');
        expectFailure(fn () => $svc->createFlag($b['nin'], 'WATCHLIST', $travel, 'Absconding suspect in case 3', date('Y-m-d'), date('Y-m-d', strtotime('+10 days'))), 'flag kind not covered by order');
        $flag = $svc->createFlag($b['nin'], 'TRAVEL_BAN', $travel, 'Absconding suspect in case 3', date('Y-m-d', strtotime('+5 days')), date('Y-m-d', strtotime('+10 days')));
        $border = new SecurityService($desk);
        check($border->borderCheck($b['nin']) === 'REFER', 'flag not seen at border');
        check(str_contains(expectFailure(fn () => (new SecurityService($nis))->removeFlag($flag, 'Not ours'), 'other agency removed'), 'Only the agency'), 'agency check');
        $svc->removeFlag($flag, 'Suspect in custody');
        check($border->borderCheck($b['nin']) === 'CLEAR', 'removed flag still applied');
    },
    'revoking the court order switches its flags off at once' => function () use ($online, $skip, $people, $order, $npf, $desk, $judge) {
        if (!$online) return $skip;
        $b = $people[1];
        $watch = $order($b['nin'], 'NPF', 'WATCHLIST');
        (new SecurityService($npf))->createFlag($b['nin'], 'WATCHLIST', $watch, 'Person of interest in case 4', date('Y-m-d'), date('Y-m-d', strtotime('+7 days')));
        check((new SecurityService($desk))->borderCheck($b['nin']) === 'REFER', 'watchlist not applied');
        CourtOrders::revoke($judge, $watch, 'Investigation closed');
        check((new SecurityService($desk))->borderCheck($b['nin']) === 'CLEAR', 'flag survived its revoked order');
    },
    'redress granted by the court lifts the flags' => function () use ($online, $skip, $people, $order, $nis, $desk, $judge) {
        if (!$online) return $skip;
        $a = $people[0];
        $ban = $order($a['nin'], 'NIS', 'TRAVEL_BAN');
        (new SecurityService($nis))->createFlag($a['nin'], 'TRAVEL_BAN', $ban, 'Pending immigration case 5', date('Y-m-d'), date('Y-m-d', strtotime('+7 days')));
        SecurityService::submitRedress($a['nin'], 'The case was withdrawn by the prosecution last month.', 'MOJ/TEST/5');
        $id = Database::get('security')->query("SELECT id FROM redress_requests WHERE nin = '{$a['nin']}' AND status = 'SUBMITTED' ORDER BY submitted_at DESC LIMIT 1")->fetchColumn();
        check(SecurityService::decideRedress($judge, $id, 'GRANTED', 'Prosecution withdrew the case') >= 1, 'nothing lifted');
        check((new SecurityService($desk))->borderCheck($a['nin']) === 'CLEAR', 'still refused after redress');
    },
    'doctors: other hospitals\' visits need consent or emergency access, which texts the patient' => function () use ($online, $skip, $people) {
        if (!$online) return $skip;
        $a = $people[0];
        $docA = ['id' => '00000000-0000-4000-8000-000000000005', 'username' => 'test.doca', 'name' => 'Dr A', 'agency' => 'Test Clinic A', 'node' => 'lagos', 'role' => 'DOCTOR'];
        $docB = ['agency' => 'Test Clinic B', 'username' => 'test.docb', 'name' => 'Dr B'] + $docA;
        $recA = new HealthRecords($docA);
        $recA->addEncounter($recA->open($a['nin'], 'ROUTINE', 'Check-up'), 'OUTPATIENT', 'Cough', 'Bronchitis', 'Rest', '');
        Database::admin('cis_identity')->prepare("DELETE FROM consents WHERE person_id = ? AND scope = 'HEALTH_RECORD_SHARING'")->execute([$a['id']]);
        $recB = new HealthRecords($docB);
        $routine = $recB->view($recB->open($a['nin'], 'ROUTINE', 'Consultation'));
        check($routine['hiddenCount'] >= 1 && !in_array('Test Clinic A', array_column($routine['encounters'], 'facility_name'), true), 'other clinic visible without consent');
        $sms = (int) Database::get('identity')->query('SELECT count(*) FROM sms_outbox')->fetchColumn();
        $emergency = $recB->view($recB->open($a['nin'], 'EMERGENCY', 'Unconscious after a road accident'));
        check(in_array('Test Clinic A', array_column($emergency['encounters'], 'facility_name'), true), 'emergency did not show history');
        check((int) Database::get('identity')->query('SELECT count(*) FROM sms_outbox')->fetchColumn() === $sms + 1, 'patient not texted');
        expectFailure(fn () => $recB->open($a['nin'], 'EMERGENCY', 'urgent'), 'emergency without a real reason');
    },
];
