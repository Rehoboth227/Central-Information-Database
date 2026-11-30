<?php
declare(strict_types=1);

/**
 * Minimal test runner (no external dependencies).
 *   php tests/run.php            unit tests, plus database tests if PostgreSQL is reachable
 * Each tests/*Test.php file returns an array of 'description' => closure.
 * A test passes if its closure returns without throwing; it can return 'skip: reason'.
 */

require __DIR__ . '/../src/bootstrap.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectFailure(callable $fn, string $message): string
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e->getMessage();
    }
    throw new RuntimeException($message);
}

$passed = $failed = $skipped = 0;
foreach (glob(__DIR__ . '/*Test.php') as $file) {
    echo basename($file, '.php'), "\n";
    foreach (require $file as $name => $test) {
        try {
            $result = $test();
            if (is_string($result) && str_starts_with($result, 'skip')) {
                echo "  - SKIP {$name} ({$result})\n";
                $skipped++;
                continue;
            }
            echo "  ✓ {$name}\n";
            $passed++;
        } catch (Throwable $e) {
            echo "  ✗ {$name}\n      {$e->getMessage()}\n";
            $failed++;
        }
    }
}
echo "\n{$passed} passed, {$failed} failed, {$skipped} skipped\n";
exit($failed > 0 ? 1 : 0);
