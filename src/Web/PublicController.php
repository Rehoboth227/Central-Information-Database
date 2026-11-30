<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Auth\Sms;
use Cis\Core\Database;
use Cis\Core\Env;
use Cis\Core\Nodes;
use Cis\Credential\IdCredential;

/** Landing page, ID verification API, USSD service, and the pilot's SMS inbox. */
final class PublicController
{
    public function home(): void
    {
        echo View::render('home', ['dev' => Env::get('CIS_ENV') === 'development'], '');
    }

    public function verifyKeys(): void
    {
        $pub = IdCredential::issuerPublic();
        header('Cache-Control: public, max-age=3600');
        Router::json(['iss' => IdCredential::ISSUER, 'kid' => $pub['kid'], 'jwk' => $pub['jwk']]);
    }

    /** Online revocation check. The person sees in their access log that their card was checked. */
    public function verifyStatus(string $jti): void
    {
        $status = IdCredential::status($jti);
        if ($status !== 'unknown') {
            Database::get('identity')->prepare(
                "INSERT INTO access_log (actor_role, subject_person, domain, action, purpose)
                 SELECT 'PUBLIC_VERIFIER', person_id, 'VERIFICATION', 'STATUS_CHECK', 'Online check that your digital ID is still valid'
                 FROM id_credentials WHERE jti = ?"
            )->execute([$jti]);
        }
        Router::json(['status' => $status]);
    }

    /**
     * USSD gateway callback (same shape as common African USSD aggregators):
     * POST sessionId, phoneNumber, serviceCode, text  ->  "CON ..." keeps the menu open, "END ..." closes it.
     * Low assurance: it only reveals things by SMS to the phone number already on the record.
     */
    public function ussd(): void
    {
        $key = Env::get('CIS_USSD_KEY');
        if (Env::get('CIS_ENV') !== 'development' && (!$key || !hash_equals($key, (string) ($_SERVER['HTTP_X_USSD_KEY'] ?? '')))) {
            throw new HttpError(403, 'Unknown gateway.');
        }
        header('Content-Type: text/plain; charset=utf-8');
        $phone = preg_replace('/[^+0-9]/', '', (string) ($_POST['phoneNumber'] ?? '')) ?? '';
        $steps = ($_POST['text'] ?? '') === '' ? [] : explode('*', (string) $_POST['text']);
        echo $this->menu($phone, $steps);
    }

    private function menu(string $phone, array $s): string
    {
        $db = Database::get('identity');
        if ($s === []) {
            return "CON Nigeria ID\n1. Check enrolment status\n2. Get my NIN by SMS\n3. Who viewed my record";
        }
        switch ($s[0]) {
            case '1':
                if (!isset($s[1])) {
                    return "CON Where did you enrol?\n1. Lagos\n2. Osun\n3. FCT";
                }
                $node = Nodes::TERRITORIES[(int) $s[1] - 1] ?? null;
                if ($node === null) {
                    return 'END Invalid choice.';
                }
                if (!isset($s[2])) {
                    return 'CON Enter the 8 characters after ENR-' . strtoupper($node) . '- on your slip';
                }
                $ref = 'ENR-' . strtoupper($node) . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s[2]) ?? '');
                $p = Database::node($node)->prepare('SELECT status FROM enrolment_packets WHERE reference = ?');
                $p->execute([$ref]);
                return 'END ' . match ($p->fetchColumn()) {
                    'RECEIVED', 'PROCESSING' => "{$ref}: received, being checked. Your NIN will come by SMS.",
                    'ACCEPTED' => "{$ref}: NIN issued. Choose 2 from the main menu to get it by SMS.",
                    'DUPLICATE' => "{$ref}: you already have a NIN. Choose 2 from the main menu to get it.",
                    'REJECTED' => "{$ref}: details could not be accepted. Please visit the centre.",
                    default => "{$ref}: not found yet. Kits upload when they reach a network; try again later.",
                };
            case '2':
            case '3':
                if (!isset($s[1])) {
                    return 'CON Enter your date of birth as DDMMYYYY';
                }
                $dob = preg_match('/^(\d{2})(\d{2})(\d{4})$/', $s[1], $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
                $person = null;
                if ($dob && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                    $q = $db->prepare("SELECT id, trim(nin) AS nin, first_name FROM persons WHERE phone = ? AND date_of_birth = ? AND status IN ('active', 'provisional')");
                    $q->execute([$phone, $dob]);
                    $person = $q->fetch();
                }
                if ($person && $s[0] === '2') {
                    Sms::send($phone, "Nigeria ID: {$person['first_name']}, your NIN is {$person['nin']}. Keep it private.");
                } elseif ($person) {
                    $q = $db->prepare("SELECT coalesce(actor_agency, initcap(replace(actor_role, '_', ' '))) AS who, count(*) AS n
                                       FROM access_log WHERE subject_person = ? AND at > now() - interval '30 days' GROUP BY 1 ORDER BY 2 DESC LIMIT 3");
                    $q->execute([$person['id']]);
                    $rows = $q->fetchAll();
                    Sms::send($phone, $rows
                        ? 'Nigeria ID: in the last 30 days your record was viewed by ' . implode('; ', array_map(fn ($r) => "{$r['who']} ({$r['n']})", $rows)) . '. Full list in the citizen portal.'
                        : 'Nigeria ID: nobody viewed your record in the last 30 days.');
                }
                // Same answer either way, so the menu does not reveal whether a record exists.
                return 'END If your details match our record, we have sent you an SMS.';
        }
        return 'END Invalid choice.';
    }

    public function smsInbox(): void
    {
        if (Env::get('CIS_ENV') !== 'development') {
            throw new HttpError(404, 'Page not found.');
        }
        $rows = Database::get('identity')->query('SELECT phone, body, created_at FROM sms_outbox ORDER BY id DESC LIMIT 40')->fetchAll();
        echo View::render('sms', ['rows' => $rows], 'SMS inbox (pilot)');
    }
}
