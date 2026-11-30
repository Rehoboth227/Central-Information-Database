<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Auth\Otp;
use Cis\Auth\Sms;
use Cis\Auth\Totp;
use Cis\Auth\WebAuthn;
use Cis\Core\Database;
use Cis\Identity\Validate;
use Cis\Ledger\Ledger;

/** Officer and citizen sign-in, second factors, and their setup. */
final class SignInController
{
    // ---------- officers ----------

    public function officerForm(): void
    {
        echo View::render('login', ['error' => null, 'username' => ''], 'Officer sign-in');
    }

    public function officerLogin(): void
    {
        Session::checkCsrf($_POST['csrf'] ?? null);
        $username = trim((string) ($_POST['username'] ?? ''));
        $result = Auth::checkPassword($username, (string) ($_POST['password'] ?? ''));
        if (is_string($result)) {
            http_response_code(401);
            echo View::render('login', ['error' => $result, 'username' => $username], 'Officer sign-in');
            return;
        }
        if (Auth::hasSecondFactor($result['id'])) {
            Auth::setPending($result, 'second', 3);
            Router::redirect('/login/verify');
        }
        Auth::setPending($result, 'setup', 3);
        Session::flash('Officers must add a second factor before they can continue.');
        Router::redirect('/security/setup');
    }

    // ---------- citizens ----------

    public function citizenForm(): void
    {
        echo View::render('citizen/start', ['error' => null, 'nin' => '', 'dob' => ''], 'Citizen sign-in');
    }

    public function citizenStart(): void
    {
        Session::checkCsrf($_POST['csrf'] ?? null);
        $nin = preg_replace('/\D/', '', (string) ($_POST['nin'] ?? '')) ?? '';
        $dob = (string) ($_POST['dob'] ?? '');
        $error = null;
        if (Validate::nin($nin) !== null || Validate::date($dob) !== null) {
            $error = 'Enter your 11-digit NIN and your date of birth.';
        } else {
            $db = Database::get('identity');
            $s = $db->prepare("SELECT id, first_name, last_name, phone, home_node FROM persons
                               WHERE nin = ? AND date_of_birth = ? AND status IN ('active', 'provisional')");
            $s->execute([$nin, $dob]);
            $person = $s->fetch();
            if (!$person || !$person['phone']) {
                $error = 'We could not match those details to a record with a phone number. Check them, or visit an enrolment centre.';
            } else {
                try {
                    $account = $this->citizenAccount($person, $nin);
                    [$challenge, $code] = Otp::issue($person['id'], 'CITIZEN_SIGN_IN');
                    Sms::send($person['phone'], "Your Nigeria ID sign-in code is {$code}. It expires in 5 minutes. Never share it with anyone, including officials.");
                    Auth::setPending($account, 'otp', 1, ['otp' => $challenge, 'phone' => Sms::mask($person['phone'])]);
                    Router::redirect('/citizen/code');
                } catch (\InvalidArgumentException $e) {
                    $error = $e->getMessage();
                }
            }
        }
        http_response_code(400);
        echo View::render('citizen/start', ['error' => $error, 'nin' => $nin, 'dob' => $dob], 'Citizen sign-in');
    }

    public function citizenCode(): void
    {
        $pending = Auth::pending('otp') ?? Router::redirect('/citizen');
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            try {
                Otp::verify($pending['otp'], (string) ($_POST['code'] ?? ''), 'CITIZEN_SIGN_IN');
                if (Auth::hasSecondFactor($pending['account_id'])) {
                    $_SESSION['pending'] = ['stage' => 'second', 'level' => 2, 'at' => time()] + $pending;
                    Router::redirect('/login/verify');
                }
                Auth::complete($pending['account_id'], 1);
                Router::redirect('/me');
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        echo View::render('citizen/code', ['error' => $error, 'phone' => $pending['phone']], 'Enter your code');
    }

    // ---------- second factor at sign-in ----------

    public function secondFactor(): void
    {
        $pending = Auth::pending('second') ?? Router::redirect('/');
        $error = null;
        if ($this->locked($pending['account_id'])) {
            Auth::logout();
            throw new HttpError(403, 'This account is locked after too many failed attempts. Try again in 15 minutes.');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            if (Totp::verify($pending['account_id'], (string) ($_POST['code'] ?? ''))) {
                $user = Auth::complete($pending['account_id'], $pending['level']);
                Router::redirect(Auth::home($user));
            }
            $this->failure($pending['account_id']);
            $error = 'That code is not right, or was already used. Wait for the next code and try again.';
        }
        echo View::render('second_factor', [
            'error' => $error,
            'hasTotp' => Totp::hasConfirmed($pending['account_id']),
            'hasPasskey' => WebAuthn::credentialIds($pending['account_id']) !== [],
        ], 'Confirm it is you');
    }

    public function passkeyLoginOptions(): void
    {
        Session::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        $pending = Auth::pending('second') ?? throw new HttpError(401, 'Start signing in again.');
        Router::json(WebAuthn::authenticationOptions(WebAuthn::credentialIds($pending['account_id'])));
    }

    public function passkeyLogin(): void
    {
        Session::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        $pending = Auth::pending('second') ?? throw new HttpError(401, 'Start signing in again.');
        if ($this->locked($pending['account_id'])) {
            throw new HttpError(403, 'This account is locked after too many failed attempts. Try again in 15 minutes.');
        }
        try {
            WebAuthn::authenticate($pending['account_id'], $this->body());
        } catch (\InvalidArgumentException $e) {
            $this->failure($pending['account_id']);
            throw new HttpError(400, $e->getMessage());
        }
        $user = Auth::complete($pending['account_id'], $pending['level']);
        Router::json(['redirect' => Auth::home($user)]);
    }

    // ---------- adding factors ----------

    public function setup(): void
    {
        $account = $this->setupAccount();
        $totpPending = isset($_SESSION['totp_setup'][$account['id']]);
        if (!$totpPending && !Totp::hasConfirmed($account['id']) && isset($_GET['totp'])) {
            try {
                $_SESSION['totp_setup'][$account['id']] = Totp::uri(Totp::beginSetup($account['id']), $account['username']);
                $totpPending = true;
            } catch (\InvalidArgumentException $e) {
                Session::flash($e->getMessage());
            }
        }
        echo View::render('security_setup', [
            'account' => $account,
            'forced' => Auth::pending('setup') !== null,
            'hasTotp' => Totp::hasConfirmed($account['id']),
            'totpUri' => $totpPending ? $_SESSION['totp_setup'][$account['id']] : null,
            'passkeys' => $this->passkeys($account['id']),
            'error' => $_SESSION['setup_error'] ?? null,
        ], 'Sign-in security');
        unset($_SESSION['setup_error']);
    }

    public function confirmTotp(): void
    {
        Session::checkCsrf($_POST['csrf'] ?? null);
        $account = $this->setupAccount();
        if (!Totp::verify($account['id'], (string) ($_POST['code'] ?? ''))) {
            $_SESSION['setup_error'] = 'That code is not right. Check the time on your phone and try the next code.';
            Router::redirect('/security/setup');
        }
        unset($_SESSION['totp_setup'][$account['id']]);
        Router::redirect($this->factorAdded($account, 'authenticator app'));
    }

    public function passkeyRegisterOptions(): void
    {
        Session::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        $account = $this->setupAccount();
        Router::json(WebAuthn::registrationOptions(['id' => $account['id'], 'username' => $account['username'], 'name' => $account['display_name']], WebAuthn::credentialIds($account['id'])));
    }

    public function passkeyRegister(): void
    {
        Session::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        $account = $this->setupAccount();
        $body = $this->body();
        try {
            WebAuthn::register($account['id'], $body, (string) ($body['label'] ?? 'Passkey'));
        } catch (\InvalidArgumentException $e) {
            throw new HttpError(400, $e->getMessage());
        }
        Router::json(['redirect' => $this->factorAdded($account, 'passkey')]);
    }

    // ---------- helpers ----------

    /** The account adding a factor: an officer forced into setup, or anyone signed in. */
    private function setupAccount(): array
    {
        $id = Auth::pending('setup')['account_id'] ?? Auth::user()['id'] ?? throw new HttpError(401, 'Please sign in.');
        $s = Database::get('identity')->prepare('SELECT * FROM accounts WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: throw new HttpError(401, 'Please sign in.');
    }

    /** Where to go next after a factor is added, and the side effects. */
    private function factorAdded(array $account, string $what): string
    {
        if ($account['role'] === 'CITIZEN') {
            $p = Database::get('identity')->prepare('SELECT trim(nin) AS nin, phone, home_node FROM persons WHERE id = ?');
            $p->execute([$account['person_id']]);
            $person = $p->fetch();
            // Tell the person on their phone, so a SIM-swap attacker cannot add a factor silently.
            Sms::send($person['phone'], "A new {$what} was added to your Nigeria ID sign-in. If this was not you, visit an enrolment centre at once.");
            Ledger::append('SIGN_IN_FACTOR_ADDED', $person['home_node'], ['kind' => $what, 'account' => $account['id']], $person['nin']);
            Auth::raiseLevel(2);
            Session::flash("Your {$what} is set up. You can now see your full record.");
            return '/me';
        }
        if (Auth::pending('setup')) {
            $user = Auth::complete($account['id'], 3);
            Session::flash("Your {$what} is set up. You will need it every time you sign in.");
            return Auth::home($user);
        }
        Session::flash("Your {$what} is set up.");
        return '/security/setup';
    }

    private function citizenAccount(array $person, string $nin): array
    {
        $db = Database::get('identity');
        $s = $db->prepare("SELECT * FROM accounts WHERE person_id = ? AND role = 'CITIZEN'");
        $s->execute([$person['id']]);
        if ($a = $s->fetch()) {
            if (!$a['active'] || ($a['locked_until'] !== null && strtotime($a['locked_until']) > time())) {
                throw new \InvalidArgumentException('Sign-in is paused for this record after too many failed attempts. Try again in 15 minutes.');
            }
            return $a;
        }
        $ins = $db->prepare("INSERT INTO accounts (username, display_name, role, node, person_id, assurance_level)
                             VALUES (?, ?, 'CITIZEN', ?, ?, 2) RETURNING *");
        $ins->execute(['nin:' . $nin, $person['first_name'] . ' ' . $person['last_name'], $person['home_node'], $person['id']]);
        return $ins->fetch();
    }

    private function passkeys(string $accountId): array
    {
        $s = Database::get('identity')->prepare('SELECT label, created_at, last_used_at FROM passkeys WHERE account_id = ? AND revoked_at IS NULL ORDER BY created_at');
        $s->execute([$accountId]);
        return $s->fetchAll();
    }

    private function locked(string $accountId): bool
    {
        $s = Database::get('identity')->prepare('SELECT locked_until > now() FROM accounts WHERE id = ?');
        $s->execute([$accountId]);
        return (bool) $s->fetchColumn();
    }

    private function failure(string $accountId): void
    {
        $s = Database::get('identity')->prepare('SELECT * FROM accounts WHERE id = ?');
        $s->execute([$accountId]);
        if ($a = $s->fetch()) {
            Auth::recordFailure($a);
        }
    }

    private function body(): array
    {
        $data = json_decode(file_get_contents('php://input', false, null, 0, 32_000) ?: '', true);
        if (!is_array($data)) {
            throw new HttpError(400, 'Malformed request.');
        }
        return $data;
    }
}
