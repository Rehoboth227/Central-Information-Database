<?php
declare(strict_types=1);

/**
 *   php bin/accounts.php demo
 *       creates registrar accounts for Lagos, Osun, FCT and federal, plus an admin,
 *       with random passwords written to storage/demo-accounts.txt (never committed)
 *   php bin/accounts.php create <username> <ROLE> <node> "<Display name>"
 *       prompts for a password
 */

require __DIR__ . '/../src/bootstrap.php';

use Cis\Core\Database;
use Cis\Web\Auth;

$db = Database::get('identity');
$create = function (string $username, string $role, string $node, string $name, string $agency, string $password) use ($db): bool {
    $stmt = $db->prepare('INSERT INTO accounts (username, display_name, role, agency, node, password_hash, assurance_level)
                          VALUES (?, ?, ?, ?, ?, ?, 2) ON CONFLICT (username) DO NOTHING');
    $stmt->execute([$username, $name, $role, $agency, $node, Auth::hash($password)]);
    return $stmt->rowCount() === 1;
};

switch ($argv[1] ?? '') {
    case 'demo':
        $lines = [];
        foreach ([
            ['registrar.lagos', 'REGISTRAR', 'lagos', 'Lagos Registrar', 'NIMC Lagos'],
            ['registrar.osun', 'REGISTRAR', 'osun', 'Osun Registrar', 'NIMC Osun'],
            ['registrar.fct', 'REGISTRAR', 'fct', 'FCT Registrar', 'NIMC FCT'],
            ['registrar.fed', 'REGISTRAR', 'fed', 'Federal Registrar', 'NIMC Headquarters'],
            ['admin', 'ADMIN', 'fed', 'System Administrator', 'NIMC Headquarters'],
            ['doctor.lagos', 'DOCTOR', 'lagos', 'Dr Pilot Lagos', 'Pilot Clinic Ikeja'],
            ['doctor.osun', 'DOCTOR', 'osun', 'Dr Pilot Osun', 'Pilot Clinic Osogbo'],
            ['officer.npf', 'SECURITY', 'fed', 'Police Officer (pilot)', 'NPF'],
            ['officer.nis', 'SECURITY', 'fed', 'Immigration Officer (pilot)', 'NIS'],
            ['border.lagos', 'BORDER', 'lagos', 'Border Desk Lagos Airport (pilot)', 'NIS'],
            ['judge.fct', 'COURT', 'fed', 'Judge (pilot)', 'Federal High Court (pilot)'],
        ] as [$u, $role, $node, $name, $agency]) {
            $password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'xy'), '=');
            if ($create($u, $role, $node, $name, $agency, $password)) {
                $lines[] = "{$u}\t{$password}\t{$role}\t{$node}";
                echo "created {$u}\n";
            } else {
                echo "exists  {$u}\n";
            }
        }
        if ($lines) {
            file_put_contents(CIS_ROOT . '/storage/demo-accounts.txt', implode("\n", $lines) . "\n", FILE_APPEND);
            chmod(CIS_ROOT . '/storage/demo-accounts.txt', 0600);
            echo "Passwords written to storage/demo-accounts.txt\n";
        }
        break;

    case 'create':
        [, , $username, $role, $node, $name] = $argv + array_fill(0, 6, '');
        if ($username === '' || $name === '') {
            fwrite(STDERR, "Usage: php bin/accounts.php create <username> <ROLE> <node> \"<Display name>\"\n");
            exit(1);
        }
        echo 'Password (min 12 characters): ';
        $password = trim((string) fgets(STDIN));
        if (strlen($password) < 12) {
            fwrite(STDERR, "Password too short.\n");
            exit(1);
        }
        echo $create($username, strtoupper($role), $node, $name, 'NIMC', $password) ? "created {$username}\n" : "{$username} already exists\n";
        break;

    default:
        fwrite(STDERR, "Usage: php bin/accounts.php demo | create ...\n");
        exit(1);
}
