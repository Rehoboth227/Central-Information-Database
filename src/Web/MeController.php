<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Core\Database;
use Cis\Credential\IdCredential;
use Cis\Ledger\Ledger;

/** The citizen portal: own record, who accessed it, consents, digital ID card. */
final class MeController
{
    public const CONSENTS = [
        'BANK_VERIFICATION' => ['Banks may confirm my identity', 'When you open an account, your bank can check your name and date of birth against your NIN instead of asking for copies of documents.'],
        'HEALTH_RECORD_SHARING' => ['Hospitals may share my records with each other', 'A hospital treating you can see records from other hospitals. Emergency staff can always see blood group, genotype and allergies.'],
        'TELECOM_VERIFICATION' => ['Mobile networks may confirm my identity', 'Your network can check your NIN when you register or replace a SIM card.'],
    ];

    public function home(): void
    {
        $user = Auth::require(['CITIZEN'], 1);
        $db = Database::get('identity');
        $s = $db->prepare("SELECT p.*, trim(p.nin) AS nin, a.state, a.lga, a.street FROM persons p
                           LEFT JOIN addresses a ON a.person_id = p.id AND a.valid_to IS NULL WHERE p.id = ?");
        $s->execute([$user['person_id']]);
        $person = $s->fetch();

        if ($user['level'] < 2) {
            echo View::render('citizen/limited', ['person' => $person], 'Your Nigeria ID');
            return;
        }
        $log = $db->prepare('SELECT at, actor_role, actor_agency, domain, action, purpose FROM access_log WHERE subject_person = ? ORDER BY at DESC LIMIT 100');
        $log->execute([$user['person_id']]);
        $consents = $db->prepare('SELECT scope, granted FROM consents WHERE person_id = ?');
        $consents->execute([$user['person_id']]);
        $sensitive = $db->prepare('SELECT religion_enc IS NOT NULL AS religion_given, religion_in_stats, income_bracket_enc IS NOT NULL AS income_given FROM sensitive_attributes WHERE person_id = ?');
        $sensitive->execute([$user['person_id']]);
        $open = $db->prepare("SELECT field_name FROM mismatch_queue WHERE person_id = ? AND status = 'OPEN'");
        $open->execute([$user['person_id']]);
        $bvn = $db->prepare('SELECT bank, verified FROM bvn_links WHERE person_id = ?');
        $bvn->execute([$user['person_id']]);
        $card = $db->prepare('SELECT issued_at, expires_at FROM id_credentials WHERE person_id = ? AND revoked_at IS NULL ORDER BY issued_at DESC LIMIT 1');
        $card->execute([$user['person_id']]);

        // Health data lives with the health sector; the portal asks for it like any other agency would.
        $health = null;
        try {
            $h = Database::get('health')->prepare('SELECT blood_group, genotype, allergies, chronic_conditions FROM health_profiles WHERE nin = ?');
            $h->execute([$person['nin']]);
            $health = $h->fetch() ?: null;
        } catch (\Throwable) {
            $health = false;
        }

        echo View::render('citizen/home', [
            'person' => $person, 'log' => $log->fetchAll(), 'consents' => $consents->fetchAll(\PDO::FETCH_KEY_PAIR),
            'sensitive' => $sensitive->fetch() ?: null, 'openMismatches' => $open->fetchAll(\PDO::FETCH_COLUMN),
            'bvn' => $bvn->fetchAll(), 'health' => $health, 'card' => $card->fetch() ?: null,
        ], 'Your Nigeria ID');
    }

    public function saveConsents(): void
    {
        $user = Auth::require(['CITIZEN'], 2);
        Session::checkCsrf($_POST['csrf'] ?? null);
        $db = Database::get('identity');
        $db->beginTransaction();
        $changes = [];
        $upsert = $db->prepare('INSERT INTO consents (person_id, scope, granted) VALUES (?, ?, ?)
                                ON CONFLICT (person_id, scope) DO UPDATE SET granted = EXCLUDED.granted, updated_at = now()
                                WHERE consents.granted IS DISTINCT FROM EXCLUDED.granted');
        foreach (array_keys(self::CONSENTS) as $scope) {
            $granted = isset($_POST['consent'][$scope]);
            $upsert->execute([$user['person_id'], $scope, $granted ? 't' : 'f']);
            if ($upsert->rowCount()) {
                $changes[$scope] = $granted;
            }
        }
        $stats = $db->prepare('UPDATE sensitive_attributes SET religion_in_stats = ? WHERE person_id = ? AND religion_enc IS NOT NULL
                               AND religion_in_stats IS DISTINCT FROM ?');
        $inStats = isset($_POST['religion_in_stats']);
        $stats->execute([$inStats ? 't' : 'f', $user['person_id'], $inStats ? 't' : 'f']);
        if ($stats->rowCount()) {
            $changes['RELIGION_IN_STATISTICS'] = $inStats;
        }
        if ($changes) {
            $p = $db->prepare('SELECT trim(nin), home_node FROM persons WHERE id = ?');
            $p->execute([$user['person_id']]);
            [$nin, $node] = $p->fetch(\PDO::FETCH_NUM);
            Ledger::append('CONSENT_CHANGED', $node, ['changes' => array_map(fn ($v) => $v ? 'granted' : 'withdrawn', $changes)], $nin);
        }
        $db->commit();
        Session::flash($changes ? 'Your choices are saved.' : 'Nothing changed.');
        Router::redirect('/me#consents');
    }

    public function idCard(): void
    {
        $user = Auth::require(['CITIZEN'], 2);
        $token = null;
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            try {
                $token = IdCredential::issue($user['person_id']);
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        $claims = $token ? IdCredential::verify($token) : null;
        echo View::render('citizen/id', ['token' => $token, 'claims' => $claims, 'error' => $error], 'Digital ID card');
    }

    /** Ask the court to lift a travel restriction once a case is resolved. The person never sees flags themselves. */
    public function redress(): void
    {
        $user = Auth::require(['CITIZEN'], 2);
        $db = Database::get('identity');
        $p = $db->prepare('SELECT trim(nin) FROM persons WHERE id = ?');
        $p->execute([$user['person_id']]);
        $nin = (string) $p->fetchColumn();
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            try {
                \Cis\Security\SecurityService::submitRedress($nin, (string) ($_POST['statement'] ?? ''), (string) ($_POST['justice_reference'] ?? ''));
                Session::flash('Your request has been sent to the court. You will see the decision here.');
                Router::redirect('/me/redress');
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        $r = Database::get('security')->prepare('SELECT submitted_at, status, decided_at, decision_note FROM redress_requests WHERE nin = ? ORDER BY submitted_at DESC');
        $r->execute([$nin]);
        echo View::render('citizen/redress', ['requests' => $r->fetchAll(), 'error' => $error, 'old' => $_POST], 'Travel restrictions');
    }
}
