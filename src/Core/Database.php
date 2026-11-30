<?php
declare(strict_types=1);

namespace Cis\Core;

use PDO;

/**
 * Connection registry. Each agency database is reached with its own login role,
 * mirroring the federated design: one agency's credentials cannot open another's data.
 */
final class Database
{
    /** Logical name => [database name, role name, password env key] */
    private const DATABASES = [
        'identity' => ['cis_identity', 'cis_identity_app', 'CIS_DB_PASSWORD_IDENTITY'],
        'health'   => ['cis_health',   'cis_health_app',   'CIS_DB_PASSWORD_HEALTH'],
        'security' => ['cis_security', 'cis_security_app', 'CIS_DB_PASSWORD_SECURITY'],
        'stats'    => ['cis_stats',    'cis_stats_app',    'CIS_DB_PASSWORD_STATS'],
    ];

    /** @var array<string,PDO> */
    private static array $pool = [];

    /** @return array<string,array{0:string,1:string,2:string}> every database, nodes included */
    public static function catalogue(): array
    {
        $all = self::DATABASES;
        foreach (Nodes::all() as $node) {
            $all['node:' . $node] = ['cis_node_' . $node, 'cis_node_' . $node . '_app', 'CIS_DB_PASSWORD_NODE'];
        }
        return $all;
    }

    public static function get(string $name): PDO
    {
        if (isset(self::$pool[$name])) {
            return self::$pool[$name];
        }
        $catalogue = self::catalogue();
        if (!isset($catalogue[$name])) {
            throw new \InvalidArgumentException("Unknown database {$name}");
        }
        [$db, $role, $passwordKey] = $catalogue[$name];
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            Env::get('CIS_DB_HOST', '127.0.0.1'),
            Env::get('CIS_DB_PORT', '5432'),
            $db
        );
        return self::$pool[$name] = self::connect($dsn, $role, Env::require($passwordKey));
    }

    public static function node(string $node): PDO
    {
        Nodes::assertValid($node);
        return self::get('node:' . $node);
    }

    public static function admin(?string $database = null): PDO
    {
        $dsn = Env::require('CIS_ADMIN_DSN');
        if ($database !== null) {
            $dsn = preg_replace('/dbname=[^;]+/', 'dbname=' . $database, $dsn) ?? $dsn;
        }
        return self::connect($dsn, Env::require('CIS_ADMIN_USER'), Env::get('CIS_ADMIN_PASSWORD', ''));
    }

    public static function forget(string $name): void
    {
        unset(self::$pool[$name]);
    }

    private static function connect(string $dsn, string $user, string $password): PDO
    {
        return new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 3,
        ]);
    }
}
