<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Core\Database;
use Cis\Credential\IdCredential;
use Cis\Security\CourtOrders;
use Cis\Security\SecurityService;

/** Security officers, border desks and the court. */
final class SecurityController
{
    // ---------- security officers ----------

    public function home(): void
    {
        $user = Auth::require(['SECURITY']);
        echo View::render('security/home', ['flags' => (new SecurityService($user))->agencyFlags(), 'error' => null, 'old' => [], 'result' => null], 'Security');
    }

    public function lookup(): void
    {
        $user = Auth::require(['SECURITY']);
        Session::checkCsrf($_POST['csrf'] ?? null);
        $svc = new SecurityService($user);
        try {
            $result = $svc->lookup(preg_replace('/\D/', '', (string) ($_POST['nin'] ?? '')) ?? '', (string) ($_POST['court_reference'] ?? ''), (string) ($_POST['purpose'] ?? ''));
            echo View::render('security/record', ['r' => $result], 'Sealed lookup');
        } catch (\InvalidArgumentException $e) {
            http_response_code(403);
            echo View::render('security/home', ['flags' => $svc->agencyFlags(), 'error' => $e->getMessage(), 'old' => $_POST], 'Security');
        }
    }

    public function createFlag(): void
    {
        $user = Auth::require(['SECURITY']);
        Session::checkCsrf($_POST['csrf'] ?? null);
        $svc = new SecurityService($user);
        try {
            $svc->createFlag(preg_replace('/\D/', '', (string) ($_POST['nin'] ?? '')) ?? '', (string) ($_POST['flag_type'] ?? ''), (string) ($_POST['court_reference'] ?? ''),
                (string) ($_POST['reason'] ?? ''), (string) ($_POST['review_on'] ?? ''), (string) ($_POST['expires_on'] ?? ''));
            Session::flash('Flag set. It is recorded on the ledger and the court can review it.');
            Router::redirect('/security#flags');
        } catch (\InvalidArgumentException $e) {
            http_response_code(403);
            echo View::render('security/home', ['flags' => $svc->agencyFlags(), 'error' => $e->getMessage(), 'old' => $_POST], 'Security');
        }
    }

    public function removeFlag(string $id): void
    {
        $user = Auth::require(['SECURITY']);
        Session::checkCsrf($_POST['csrf'] ?? null);
        try {
            (new SecurityService($user))->removeFlag($id, (string) ($_POST['reason'] ?? ''));
            Session::flash('Flag removed.');
        } catch (\InvalidArgumentException $e) {
            Session::flash('Not removed: ' . $e->getMessage());
        }
        Router::redirect('/security#flags');
    }

    // ---------- border desk ----------

    public function border(): void
    {
        $user = Auth::require(['BORDER']);
        $outcome = null;
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            try {
                $token = trim((string) ($_POST['id_token'] ?? ''));
                $nin = $token !== '' ? IdCredential::verify($token)['sub'] : (preg_replace('/\D/', '', (string) ($_POST['nin'] ?? '')) ?? '');
                $outcome = (new SecurityService($user))->borderCheck($nin);
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        echo View::render('security/border', ['outcome' => $outcome, 'error' => $error], 'Border check');
    }

    // ---------- court ----------

    public function court(): void
    {
        $user = Auth::require(['COURT']);
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            try {
                match ($_POST['action'] ?? '') {
                    'create' => Session::flash('Order ' . CourtOrders::create($user, $_POST) . ' issued.'),
                    'revoke' => [CourtOrders::revoke($user, (string) $_POST['reference'], (string) ($_POST['reason'] ?? '')), Session::flash('Order revoked. Flags that rely on it stop working at once.')],
                    'redress' => Session::flash('Decision recorded. Flags lifted: '
                        . SecurityService::decideRedress($user, (string) $_POST['id'], (string) ($_POST['decision'] ?? ''), (string) ($_POST['note'] ?? '')) . '.'),
                    default => throw new \InvalidArgumentException('Unknown action.'),
                };
                Router::redirect('/court');
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        $db = Database::get('security');
        echo View::render('court/home', [
            'error' => $error,
            'old' => $_POST,
            'orders' => $db->query('SELECT *, trim(subject_nin) AS nin, revoked_at IS NULL AND expires_on >= current_date AS in_force,
                                           (SELECT count(*) FROM sealed_access_log l WHERE l.court_reference = o.reference) AS uses
                                    FROM court_orders o ORDER BY created_at DESC LIMIT 50')->fetchAll(),
            'sealed' => $db->query('SELECT at, agency, trim(subject_nin) AS nin, court_reference, purpose FROM sealed_access_log ORDER BY at DESC LIMIT 50')->fetchAll(),
            'flags' => $db->query('SELECT f.flag_type, f.agency, trim(f.nin) AS nin, f.court_reference, f.review_on, f.expires_on, f.review_on < current_date AS overdue
                                   FROM flags f JOIN court_orders o ON o.reference = f.court_reference WHERE ' . \Cis\Security\SecurityService::IN_FORCE . ' ORDER BY f.review_on')->fetchAll(),
            'redress' => $db->query("SELECT r.*, trim(r.nin) AS nin, (SELECT count(*) FROM flags f JOIN court_orders o ON o.reference = f.court_reference
                                     WHERE f.nin = r.nin AND " . \Cis\Security\SecurityService::IN_FORCE . ") AS active_flags
                                     FROM redress_requests r WHERE status IN ('SUBMITTED', 'UNDER_REVIEW') ORDER BY submitted_at")->fetchAll(),
        ], 'Court');
    }
}
