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
use Cis\Web\HealthController;
use Cis\Web\HttpError;
use Cis\Web\SecurityController;
use Cis\Web\MeController;
use Cis\Web\PublicController;
use Cis\Web\SignInController;
use Cis\Web\StatsController;
use Cis\Web\RegistrarController;
use Cis\Web\Router;
use Cis\Web\Session;
use Cis\Web\View;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

Session::start();
Cis\Core\Lang::fromRequest();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isApi = str_starts_with($path, '/api/');

$router = new Router();
$registrar = new RegistrarController();
$enrolment = new EnrolmentController();
$signin = new SignInController();
$me = new MeController();
$public = new PublicController();

$router->get('/', fn () => $public->home());

// System status: administrators only (level 3).
$router->get('/admin/status', function () {
    Auth::require(['ADMIN']);
    echo View::render('status', ['status' => SystemStatus::collect()], 'System status');
});
$router->get('/api/status', function () {
    Auth::require(['ADMIN']);
    Router::json(SystemStatus::collect());
});

// Officers: password, then a second factor (set up on first sign-in).
$router->get('/login', fn () => $signin->officerForm());
$router->post('/login', fn () => $signin->officerLogin());
$router->post('/logout', function () {
    Session::checkCsrf($_POST['csrf'] ?? null);
    Auth::logout();
    Router::redirect('/');
});

// Citizens: NIN + date of birth + SMS code, then passkey or authenticator app.
$router->get('/citizen', fn () => $signin->citizenForm());
$router->post('/citizen', fn () => $signin->citizenStart());
$router->get('/citizen/code', fn () => $signin->citizenCode());
$router->post('/citizen/code', fn () => $signin->citizenCode());

// Second factor at sign-in, and adding factors.
$router->get('/login/verify', fn () => $signin->secondFactor());
$router->post('/login/verify', fn () => $signin->secondFactor());
$router->get('/security/setup', fn () => $signin->setup());
$router->post('/security/totp', fn () => $signin->confirmTotp());
$router->post('/api/passkey/register-options', fn () => $signin->passkeyRegisterOptions());
$router->post('/api/passkey/register', fn () => $signin->passkeyRegister());
$router->post('/api/passkey/login-options', fn () => $signin->passkeyLoginOptions());
$router->post('/api/passkey/login', fn () => $signin->passkeyLogin());

// Citizen portal.
$router->get('/me', fn () => $me->home());
$router->post('/me/consents', fn () => $me->saveConsents());
$router->get('/me/id', fn () => $me->idCard());
$router->post('/me/id', fn () => $me->idCard());

// Registrars.
$router->get('/registrar', fn () => $registrar->dashboard());
$router->get('/registrar/mismatches', fn () => $registrar->mismatches());
$router->get('/registrar/mismatches/(?<id>\d+)', fn (string $id) => $registrar->mismatch($id));
$router->post('/registrar/mismatches/(?<id>\d+)', fn (string $id) => $registrar->mismatch($id));
$router->get('/registrar/duplicates', fn () => $registrar->duplicates());
$router->get('/registrar/duplicates/(?<id>\d+)', fn (string $id) => $registrar->duplicate($id));
$router->post('/registrar/duplicates/(?<id>\d+)', fn (string $id) => $registrar->duplicate($id));
$router->get('/registrar/enrolments', fn () => $enrolment->list());
$router->post('/registrar/enrolments/process', fn () => $enrolment->process());

// Enrolment kit and ID verification APIs.
$router->get('/api/session', fn () => $enrolment->session());
$router->get('/api/kit/config', fn () => $enrolment->config());
$router->post('/api/enrolment/packets', fn () => $enrolment->receive());
$router->get('/api/verify/keys', fn () => $public->verifyKeys());
$router->get('/api/verify/status/(?<jti>[0-9a-f-]{36})', fn (string $jti) => $public->verifyStatus($jti));

// Health, security, border and court.
$health = new HealthController();
$security = new SecurityController();
$router->get('/health', fn () => $health->search());
$router->post('/health/open', fn () => $health->open());
$router->get('/health/patient', fn () => $health->patient());
$router->post('/health/patient', fn () => $health->patient());
$router->post('/health/close', fn () => $health->close());
$router->get('/security', fn () => $security->home());
$router->post('/security/lookup', fn () => $security->lookup());
$router->post('/security/flags', fn () => $security->createFlag());
$router->post('/security/flags/(?<id>[0-9a-f-]{36})/remove', fn (string $id) => $security->removeFlag($id));
$router->get('/border', fn () => $security->border());
$router->post('/border', fn () => $security->border());
$router->get('/court', fn () => $security->court());
$router->post('/court', fn () => $security->court());
$router->get('/me/redress', fn () => $me->redress());
$router->post('/me/redress', fn () => $me->redress());

// Public anonymous statistics.
$stats = new StatsController();
$router->get('/stats', fn () => $stats->dashboard());
$router->get('/stats/data.csv', fn () => $stats->csv());

// Basic phones and pilot tools.
$router->post('/api/ussd', fn () => $public->ussd());
$router->get('/dev/sms', fn () => $public->smsInbox());

try {
    $router->dispatch($method, $path);
} catch (HttpError $e) {
    if ($e->status === 401 && !$isApi) {
        Router::redirect(str_starts_with($path, '/me') ? '/citizen' : '/login');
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
