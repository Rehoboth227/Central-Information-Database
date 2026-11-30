<?php
declare(strict_types=1);

/**
 *   php bin/keys.php init     create a signing key for every ledger node that lacks one
 *   php bin/keys.php secret   print a new random 64-hex-character secret for .env
 */

require __DIR__ . '/../src/bootstrap.php';

use Cis\Ledger\NodeKeys;

switch ($argv[1] ?? '') {
    case 'init':
        $created = NodeKeys::init();
        echo $created ? 'Created keys for: ' . implode(', ', $created) . "\n" : "All node keys already exist.\n";
        break;
    case 'secret':
        echo bin2hex(random_bytes(32)), "\n";
        break;
    default:
        fwrite(STDERR, "Usage: php bin/keys.php init|secret\n");
        exit(1);
}
