<?php
declare(strict_types=1);

namespace Cis\Core;

use Cis\Ledger\Ledger;

/** Gathers the health of every agency database and ledger node. */
final class SystemStatus
{
    private const LABELS = [
        'identity' => 'Identity core (NIMC)',
        'health' => 'Health',
        'security' => 'Security agencies',
        'stats' => 'Statistics (anonymous totals)',
    ];

    public static function collect(): array
    {
        $databases = [];
        foreach (self::LABELS as $name => $label) {
            try {
                $pdo = Database::get($name);
                $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename <> 'schema_version' ORDER BY tablename")->fetchAll(\PDO::FETCH_COLUMN);
                $rows = [];
                foreach ($tables as $table) {
                    $rows[$table] = (int) $pdo->query('SELECT count(*) FROM ' . $table)->fetchColumn();
                }
                $databases[$name] = ['label' => $label, 'online' => true, 'tables' => $rows];
            } catch (\Throwable $e) {
                $databases[$name] = ['label' => $label, 'online' => false, 'tables' => [], 'error' => 'unreachable'];
            }
        }
        $ledger = Ledger::verifyAll();
        foreach ($ledger['nodes'] as $node => &$n) {
            $n['label'] = Nodes::label($node);
        }
        return ['generated_at' => gmdate('c'), 'databases' => $databases, 'ledger' => $ledger];
    }
}
