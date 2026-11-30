<?php
declare(strict_types=1);

namespace Cis\Security;

use Cis\Core\Database;
use Cis\Identity\Validate;
use Cis\Ledger\Ledger;

/**
 * Security-agency work on a person: lookups, flags, border checks and redress.
 * Lookups go to the sealed log (reviewed by the court), never to the person's own access log.
 * A flag is in force only while it is not removed, not past its own end date, and its court
 * order is neither revoked nor expired.
 */
final class SecurityService
{
    /** SQL condition for a flag being in force today (alias f, joined to court_orders o). */
    public const IN_FORCE = 'f.removed_at IS NULL AND f.expires_on >= current_date AND o.revoked_at IS NULL AND o.expires_on >= current_date';

    public function __construct(private readonly array $officer)
    {
    }

    public function lookup(string $nin, string $reference, string $purpose): array
    {
        if (Validate::nin($nin) !== null) {
            throw new \InvalidArgumentException('Enter an 11-digit NIN.');
        }
        if (mb_strlen(trim($purpose)) < 5) {
            throw new \InvalidArgumentException('State the purpose, for example the case number.');
        }
        $order = CourtOrders::requireValid($reference, $nin, $this->officer['agency'], 'LOOKUP');
        $id = Database::get('identity');
        $p = $id->prepare("SELECT p.*, trim(p.nin) AS nin, a.state, a.lga, a.street,
                                  (SELECT string_agg(b.bank, ', ') FROM bvn_links b WHERE b.person_id = p.id) AS banks
                           FROM persons p LEFT JOIN addresses a ON a.person_id = p.id AND a.valid_to IS NULL WHERE p.nin = ?");
        $p->execute([$nin]);
        $person = $p->fetch() ?: throw new \InvalidArgumentException('No record with this NIN.');
        $rel = $id->prepare("SELECT trim(nin) AS nin, first_name || ' ' || last_name AS name, phone,
                                    CASE WHEN nin IN (?, ?) THEN 'Parent' ELSE 'Child' END AS relation
                             FROM persons WHERE status <> 'merged' AND (nin IN (?, ?) OR father_nin = ? OR mother_nin = ?)");
        $rel->execute([$person['father_nin'] ?? '', $person['mother_nin'] ?? '', $person['father_nin'] ?? '', $person['mother_nin'] ?? '', $nin, $nin]);

        $sec = Database::get('security');
        $sec->prepare('INSERT INTO sealed_access_log (officer_account, agency, subject_nin, court_reference, purpose) VALUES (?, ?, ?, ?, ?)')
            ->execute([$this->officer['id'], $this->officer['agency'], $nin, $order['reference'], trim($purpose)]);
        Ledger::append('SEALED_LOOKUP', 'fed', ['agency' => $this->officer['agency'], 'court_reference' => $order['reference'],
            'officer' => $this->officer['username']], $nin);
        return ['person' => $person, 'relatives' => $rel->fetchAll(), 'flags' => $this->flagsFor($nin), 'order' => $order];
    }

    public function createFlag(string $nin, string $type, string $reference, string $reason, string $reviewOn, string $expiresOn): string
    {
        if (!in_array($type, ['TRAVEL_BAN', 'WATCHLIST', 'MISSING_PERSON'], true)) {
            throw new \InvalidArgumentException('Choose the kind of flag.');
        }
        if (mb_strlen(trim($reason)) < 10) {
            throw new \InvalidArgumentException('Give the reason (at least 10 characters). Only your agency and the court will see it.');
        }
        $order = CourtOrders::requireValid($reference, $nin, $this->officer['agency'], $type);
        $review = \DateTimeImmutable::createFromFormat('!Y-m-d', $reviewOn);
        $expires = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiresOn);
        $today = new \DateTimeImmutable('today');
        if (!$review || !$expires || $review < $today || $review > $expires) {
            throw new \InvalidArgumentException('Set a review date from today up to the end date.');
        }
        if ($expires > new \DateTimeImmutable($order['expires_on'])) {
            throw new \InvalidArgumentException('The flag cannot last beyond the court order, which ends on ' . $order['expires_on'] . '.');
        }
        $s = Database::get('security')->prepare('INSERT INTO flags (nin, flag_type, agency, court_reference, reason, created_by, created_by_agency_account, review_on, expires_on)
                                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id');
        $s->execute([$nin, $type, $this->officer['agency'], $order['reference'], trim($reason), $this->officer['username'], $this->officer['id'], $reviewOn, $expiresOn]);
        $id = $s->fetchColumn();
        Ledger::append('FLAG_SET', 'fed', ['flag_id' => $id, 'type' => $type, 'agency' => $this->officer['agency'],
            'court_reference' => $order['reference'], 'expires_on' => $expiresOn], $nin);
        return $id;
    }

    /** Only the agency that set a flag can remove it (the court can also lift it on redress). */
    public function removeFlag(string $flagId, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new \InvalidArgumentException('Give the reason for removing the flag.');
        }
        $db = Database::get('security');
        $s = $db->prepare('SELECT agency, trim(nin) AS nin FROM flags WHERE id = ? AND removed_at IS NULL');
        $s->execute([$flagId]);
        $flag = $s->fetch() ?: throw new \InvalidArgumentException('Flag not found or already removed.');
        if ($flag['agency'] !== $this->officer['agency']) {
            throw new \InvalidArgumentException('Only the agency that set this flag can remove it.');
        }
        $db->prepare('UPDATE flags SET removed_at = now(), removed_by = ?, removal_reason = ? WHERE id = ?')->execute([$this->officer['username'], trim($reason), $flagId]);
        Ledger::append('FLAG_REMOVED', 'fed', ['flag_id' => $flagId, 'agency' => $flag['agency'], 'reason_sha256' => hash('sha256', $reason)], $flag['nin']);
    }

    public function agencyFlags(): array
    {
        $s = Database::get('security')->prepare(
            'SELECT f.*, trim(f.nin) AS nin, (' . self::IN_FORCE . ') AS in_force, f.review_on < current_date AS review_overdue,
                    o.revoked_at IS NOT NULL AS order_revoked, o.expires_on AS order_expires
             FROM flags f JOIN court_orders o ON o.reference = f.court_reference
             WHERE f.agency = ? ORDER BY f.removed_at IS NOT NULL, f.created_at DESC LIMIT 100'
        );
        $s->execute([$this->officer['agency']]);
        return $s->fetchAll();
    }

    public function flagsFor(string $nin): array
    {
        $s = Database::get('security')->prepare('SELECT f.flag_type, f.agency, f.expires_on, f.review_on FROM flags f JOIN court_orders o ON o.reference = f.court_reference
                                                 WHERE f.nin = ? AND ' . self::IN_FORCE);
        $s->execute([$nin]);
        return $s->fetchAll();
    }

    /**
     * Border desk: only "CLEAR" or "REFER". The traveller sees "Border check" in their access log
     * either way, so the log never reveals a flag. A match is also written to the sealed log.
     */
    public function borderCheck(string $nin): string
    {
        if (Validate::nin($nin) !== null) {
            throw new \InvalidArgumentException('Enter an 11-digit NIN, or scan the digital ID.');
        }
        $id = Database::get('identity');
        $p = $id->prepare('SELECT id FROM persons WHERE nin = ?');
        $p->execute([$nin]);
        $personId = $p->fetchColumn();
        if ($personId === false) {
            throw new \InvalidArgumentException('No record with this NIN. Refer to an officer.');
        }
        $s = Database::get('security')->prepare('SELECT f.id, f.court_reference FROM flags f JOIN court_orders o ON o.reference = f.court_reference
                                                 WHERE f.nin = ? AND ' . self::IN_FORCE . ' LIMIT 1');
        $s->execute([$nin]);
        $hit = $s->fetch();
        $id->prepare("INSERT INTO access_log (actor_account, actor_role, actor_agency, subject_person, domain, action, purpose)
                      VALUES (?, 'BORDER', ?, ?, 'BORDER', 'CHECK', ?)")
            ->execute([$this->officer['id'], $this->officer['agency'], $personId, 'Border check at ' . $this->officer['name']]);
        if ($hit) {
            Database::get('security')->prepare('INSERT INTO sealed_access_log (officer_account, agency, subject_nin, court_reference, purpose) VALUES (?, ?, ?, ?, ?)')
                ->execute([$this->officer['id'], $this->officer['agency'], $nin, $hit['court_reference'], 'Border check matched flag ' . $hit['id'] . ' at ' . $this->officer['name']]);
            return 'REFER';
        }
        return 'CLEAR';
    }

    /** Citizen asks the court to lift a restriction once their case is resolved. */
    public static function submitRedress(string $nin, string $statement, string $justiceRef): void
    {
        if (mb_strlen(trim($statement)) < 20) {
            throw new \InvalidArgumentException('Explain what happened and how the case was resolved (at least 20 characters).');
        }
        Database::get('security')->prepare('INSERT INTO redress_requests (nin, statement, justice_reference) VALUES (?, ?, ?)')
            ->execute([$nin, trim($statement), trim($justiceRef) ?: null]);
        Ledger::append('REDRESS_SUBMITTED', 'fed', ['has_justice_reference' => trim($justiceRef) !== ''], $nin);
    }

    /** Court decision. Granting lifts every flag in force on the person. */
    public static function decideRedress(array $judge, string $id, string $decision, string $note): int
    {
        if (!in_array($decision, ['GRANTED', 'REFUSED'], true) || mb_strlen(trim($note)) < 5) {
            throw new \InvalidArgumentException('Choose grant or refuse, and give the reason.');
        }
        $db = Database::get('security');
        $db->beginTransaction();
        try {
            $s = $db->prepare("UPDATE redress_requests SET status = ?, decided_at = now(), decided_by = ?, decision_note = ?
                               WHERE id = ? AND status IN ('SUBMITTED', 'UNDER_REVIEW') RETURNING trim(nin)");
            $s->execute([$decision, $judge['username'], trim($note), $id]);
            $nin = $s->fetchColumn();
            if ($nin === false) {
                throw new \InvalidArgumentException('Request not found or already decided.');
            }
            $lifted = 0;
            if ($decision === 'GRANTED') {
                $u = $db->prepare("UPDATE flags SET removed_at = now(), removed_by = ?, removal_reason = ? WHERE nin = ? AND removed_at IS NULL");
                $u->execute([$judge['username'], 'Court granted redress: ' . trim($note), $nin]);
                $lifted = $u->rowCount();
            }
            Ledger::append('REDRESS_DECIDED', 'fed', ['request_id' => $id, 'decision' => $decision, 'flags_lifted' => $lifted], $nin);
            $db->commit();
            return $lifted;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
