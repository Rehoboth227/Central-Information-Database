<?php
declare(strict_types=1);

// Let PHP's built-in development server deliver static files (CSS, JS, images) directly.
if (PHP_SAPI === 'cli-server') {
    $static = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($static) || is_file(rtrim($static, '/') . '/index.html')) {
        return false;
    }
}

require __DIR__ . '/../src/bootstrap.php';

use Cis\Core\SystemStatus;
use Cis\Web\Auth;
use Cis\Web\EnrolmentController;
use Cis\Web\HttpError;
use Cis\Web\RegistrarController;
use Cis\Web\Router;
use Cis\Web\Session;
use Cis\Web\View;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

Session::start();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isApi = str_starts_with($path, '/api/');

$router = new Router();
$registrar = new RegistrarController();
$enrolment = new EnrolmentController();

// Pilot note: the status page moves behind administrator sign-in in step 3.
$router->get('/', fn () => print View::render('status', ['status' => SystemStatus::collect()], 'System status'));
$router->get('/api/status', fn () => Router::json(SystemStatus::collect()));

$router->get('/login', fn () => print View::render('login', ['error' => null, 'username' => ''], 'Sign in'));
$router->post('/login', function () {
    Session::checkCsrf($_POST['csrf'] ?? null);
    $username = trim((string) ($_POST['username'] ?? ''));
    $error = Auth::attempt($username, (string) ($_POST['password'] ?? ''));
    if ($error === null) {
        Router::redirect('/registrar');
    }
    http_response_code(401);
    echo View::render('login', ['error' => $error, 'username' => $username], 'Sign in');
});
$router->post('/logout', function () {
    Session::checkCsrf($_POST['csrf'] ?? null);
    Auth::logout();
    Router::redirect('/login');
});

$router->get('/registrar', fn () => $registrar->dashboard());
$router->get('/registrar/mismatches', fn () => $registrar->mismatches());
$router->get('/registrar/mismatches/(?<id>\d+)', fn (string $id) => $registrar->mismatch($id));
$router->post('/registrar/mismatches/(?<id>\d+)', fn (string $id) => $registrar->mismatch($id));
$router->get('/registrar/duplicates', fn () => $registrar->duplicates());
$router->get('/registrar/duplicates/(?<id>\d+)', fn (string $id) => $registrar->duplicate($id));
$router->post('/registrar/duplicates/(?<id>\d+)', fn (string $id) => $registrar->duplicate($id));
$router->get('/registrar/enrolments', fn () => $enrolment->list());
$router->post('/registrar/enrolments/process', fn () => $enrolment->process());

$router->get('/api/session', fn () => $enrolment->session());
$router->get('/api/kit/config', fn () => $enrolment->config());
$router->post('/api/enrolment/packets', fn () => $enrolment->receive());

try {
    $router->dispatch($method, $path);
} catch (HttpError $e) {
    if ($e->status === 401 && !$isApi) {
        Router::redirect('/login');
    }
    http_response_code($e->status);
    if ($isApi) {
        Router::json(['error' => $e->getMessage()], $e->status);
    }
    echo View::render('error', ['status' => $e->status, 'message' => $e->getMessage()], 'Error');
} catch (Throwable $e) {
    error_log((string) $e);
    http_response_code(500);
    if ($isApi) {
        Router::json(['error' => 'Internal error'], 500);
    }
    echo View::render('error', ['status' => 500, 'message' => 'An internal error occurred. It has been logged.'], 'Error');
}
