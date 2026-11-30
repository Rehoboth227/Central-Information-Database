<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Auth\Sms;
use Cis\Core\Database;
use Cis\Core\Env;
use Cis\Core\Lang;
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
        echo Sms::gsm7($this->menu($phone, $steps));
    }

    private function menu(string $phone, array $s): string
    {
        // "9*N*..." picks a language for the rest of the session.
        if (($s[0] ?? null) === '9') {
            if (!isset($s[1])) {
                return 'CON ' . Lang::t('ussd.lang_menu');
            }
            $lang = Lang::SUPPORTED[(int) $s[1] - 1] ?? null;
            if ($lang === null) {
                return 'END ' . Lang::t('ussd.invalid');
            }
            Lang::set($lang);
            $s = array_slice($s, 2);
        }
        $db = Database::get('identity');
        if ($s === []) {
            return 'CON ' . Lang::t('ussd.menu');
        }
        switch ($s[0]) {
            case '1':
                if (!isset($s[1])) {
                    return 'CON ' . Lang::t('ussd.where');
                }
                $node = Nodes::TERRITORIES[(int) $s[1] - 1] ?? null;
                if ($node === null) {
                    return 'END ' . Lang::t('ussd.invalid');
                }
                if (!isset($s[2])) {
                    return 'CON ' . Lang::t('ussd.enter_ref', ['prefix' => 'ENR-' . strtoupper($node) . '-']);
                }
                $ref = 'ENR-' . strtoupper($node) . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s[2]) ?? '');
                $p = Database::node($node)->prepare('SELECT status FROM enrolment_packets WHERE reference = ?');
                $p->execute([$ref]);
                $key = match ($p->fetchColumn()) {
                    'RECEIVED', 'PROCESSING' => 'received', 'ACCEPTED' => 'accepted', 'DUPLICATE' => 'duplicate', 'REJECTED' => 'rejected', default => 'unknown',
                };
                return 'END ' . Lang::t('ussd.st.' . $key, ['ref' => $ref]);
            case '2':
            case '3':
                if (!isset($s[1])) {
                    return 'CON ' . Lang::t('ussd.dob');
                }
                $dob = preg_match('/^(\d{2})(\d{2})(\d{4})$/', $s[1], $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
                $person = null;
                if ($dob && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                    $q = $db->prepare("SELECT id, trim(nin) AS nin, first_name FROM persons WHERE phone = ? AND date_of_birth = ? AND status IN ('active', 'provisional')");
                    $q->execute([$phone, $dob]);
                    $person = $q->fetch();
                }
                if ($person && $s[0] === '2') {
                    Sms::send($phone, Lang::t('sms.nin', ['name' => $person['first_name'], 'nin' => $person['nin']]));
                } elseif ($person) {
                    $q = $db->prepare("SELECT coalesce(actor_agency, initcap(replace(actor_role, '_', ' '))) AS who, count(*) AS n
                                       FROM access_log WHERE subject_person = ? AND at > now() - interval '30 days' GROUP BY 1 ORDER BY 2 DESC LIMIT 3");
                    $q->execute([$person['id']]);
                    $rows = $q->fetchAll();
                    Sms::send($phone, $rows
                        ? Lang::t('sms.views', ['list' => implode('; ', array_map(fn ($r) => "{$r['who']} ({$r['n']})", $rows))])
                        : Lang::t('sms.no_views'));
                }
                // Same answer either way, so the menu does not reveal whether a record exists.
                return 'END ' . Lang::t('ussd.sent');
        }
        return 'END ' . Lang::t('ussd.invalid');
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
