<?php
declare(strict_types=1);

/**
 * Creates every pilot database, its own login role, its schema and its permissions.
 *
 *   php bin/setup.php           create anything missing (safe to run again)
 *   php bin/setup.php --reset   drop and recreate everything (development only)
 */

require __DIR__ . '/../src/bootstrap.php';

use Cis\Core\Database;
use Cis\Core\Env;

const APPEND_ONLY = ['ledger_blocks', 'access_log', 'sealed_access_log', 'field_provenance', 'encounters'];

$reset = in_array('--reset', $argv, true);
$admin = Database::admin();
$adminUser = Env::require('CIS_ADMIN_USER');

if ($reset) {
    if (Env::get('CIS_ENV') !== 'development') {
        fwrite(STDERR, "Refusing --reset: CIS_ENV is not 'development'.\n");
        exit(1);
    }
    foreach (Database::catalogue() as [$db, $role]) {
        $admin->exec("DROP DATABASE IF EXISTS {$db} WITH (FORCE)");
        $admin->exec("DROP ROLE IF EXISTS {$role}");
        echo "dropped {$db}\n";
    }
}

foreach (Database::catalogue() as $name => [$db, $role, $passwordKey]) {
    $password = $admin->quote(Env::require($passwordKey));

    $exists = $admin->query("SELECT 1 FROM pg_roles WHERE rolname = '{$role}'")->fetchColumn();
    $admin->exec(($exists ? "ALTER ROLE {$role}" : "CREATE ROLE {$role}") . " LOGIN PASSWORD {$password}");

    if (!$admin->query("SELECT 1 FROM pg_database WHERE datname = '{$db}'")->fetchColumn()) {
        $admin->exec("CREATE DATABASE {$db} OWNER {$adminUser} ENCODING 'UTF8' TEMPLATE template0");
    }
    $admin->exec("REVOKE ALL ON DATABASE {$db} FROM PUBLIC");
    $admin->exec("GRANT CONNECT ON DATABASE {$db} TO {$role}");

    $pdo = Database::admin($db);
    $installed = $pdo->query("SELECT to_regclass('public.schema_version') IS NOT NULL")->fetchColumn();
    if (!$installed) {
        $file = str_starts_with($name, 'node:') ? 'node.sql' : $name . '.sql';
        $pdo->beginTransaction();
        $pdo->exec((string) file_get_contents(CIS_ROOT . '/database/schema/00_common.sql'));
        $pdo->exec((string) file_get_contents(CIS_ROOT . '/database/schema/' . $file));
        $pdo->exec('CREATE TABLE schema_version (version integer PRIMARY KEY, applied_at timestamptz NOT NULL DEFAULT now())');
        $pdo->exec('INSERT INTO schema_version (version) VALUES (1)');
        $pdo->commit();
        echo "created {$db} ({$file})\n";
    } else {
        echo "exists  {$db}\n";
    }

    // Versioned migrations: database/migrations/<schema>/NNN_description.sql
    $schema = str_starts_with($name, 'node:') ? 'node' : $name;
    $current = (int) $pdo->query('SELECT max(version) FROM schema_version')->fetchColumn();
    foreach (glob(CIS_ROOT . "/database/migrations/{$schema}/*.sql") ?: [] as $migration) {
        $version = (int) basename($migration);
        if ($version <= $current) {
            continue;
        }
        $pdo->beginTransaction();
        $pdo->exec((string) file_get_contents($migration));
        $pdo->prepare('INSERT INTO schema_version (version) VALUES (?)')->execute([$version]);
        $pdo->commit();
        echo "  migrated {$db} to version {$version} (" . basename($migration) . ")\n";
    }

    // Least privilege: read, insert and update only. No DELETE anywhere,
    // and no UPDATE on append-only tables.
    $pdo->exec('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
    $pdo->exec("GRANT USAGE ON SCHEMA public TO {$role}");
    $pdo->exec("GRANT SELECT, INSERT, UPDATE ON ALL TABLES IN SCHEMA public TO {$role}");
    $pdo->exec("GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$role}");
    $pdo->exec("REVOKE UPDATE ON schema_version FROM {$role}");
    $pdo->exec("REVOKE INSERT ON schema_version FROM {$role}");
    $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (array_intersect($tables, APPEND_ONLY) as $table) {
        $pdo->exec("REVOKE UPDATE ON {$table} FROM {$role}");
    }
}

echo "Done. Next: php bin/keys.php init && php bin/ledger.php genesis\n";
