<?php
declare(strict_types=1);

// Let PHP's built-in development server deliver static files (CSS, JS, images) directly.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require __DIR__ . '/../src/bootstrap.php';

use Cis\Core\Lang;
use Cis\Core\SystemStatus;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$requested = is_string($_GET['lang'] ?? null) ? $_GET['lang'] : 'en';
$lang = in_array($requested, Lang::SUPPORTED, true) ? $requested : 'en';
$t = static fn (string $key, array $vars = []): string => htmlspecialchars(Lang::t($key, $vars, $lang), ENT_QUOTES);
$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES);

// Pilot note: the status page will move behind administrator login in step 3.
switch ($path) {
    case '/api/status':
        header('Content-Type: application/json');
        echo json_encode(SystemStatus::collect(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;

    case '/':
        $status = SystemStatus::collect();
        require __DIR__ . '/../src/Views/status.php';
        exit;

    default:
        http_response_code(404);
        header('Content-Type: text/plain');
        echo "Not found\n";
}
