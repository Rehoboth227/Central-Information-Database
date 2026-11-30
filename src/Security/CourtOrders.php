<?php
declare(strict_types=1);

namespace Cis\Security;

use Cis\Core\Database;
use Cis\Identity\Validate;
use Cis\Ledger\Ledger;

/**
 * Court orders authorise security work on one named person, for one agency, for one purpose.
 * Lookups and flags must cite an order that matches all three and is in force today.
 */
final class CourtOrders
{
    public const AGENCIES = ['NPF' => 'Nigeria Police Force', 'DSS' => 'Department of State Services', 'NIS' => 'Nigeria Immigration Service',
        'FRSC' => 'Federal Road Safety Corps', 'EFCC' => 'Economic and Financial Crimes Commission'];
    public const SCOPES = ['LOOKUP' => 'Look up the person\'s identity record', 'TRAVEL_BAN' => 'Stop the person leaving the country',
        'WATCHLIST' => 'Refer the person to an officer at borders', 'MISSING_PERSON' => 'Report the person missing'];
    public const MAX_DAYS = 365;

    public static function create(array $judge, array $in): string
    {
        $ref = strtoupper(trim((string) ($in['reference'] ?? '')));
        $nin = preg_replace('/\D/', '', (string) ($in['subject_nin'] ?? '')) ?? '';
        $agency = (string) ($in['agency'] ?? '');
        $scope = (string) ($in['scope'] ?? '');
        $expires = (string) ($in['expires_on'] ?? '');
        if (!preg_match('#^[A-Z0-9][A-Z0-9/-]{5,39}$#', $ref)) {
            throw new \InvalidArgumentException('Reference: 6–40 letters, numbers, / or -, for example FHC/ABJ/CS/101/2026.');
        }
        if (Validate::nin($nin) !== null) {
            throw new \InvalidArgumentException('Enter the 11-digit NIN of the person the order is about.');
        }
        if (!isset(self::AGENCIES[$agency]) || !isset(self::SCOPES[$scope])) {
            throw new \InvalidArgumentException('Choose the agency and what the order allows.');
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $expires);
        $today = new \DateTimeImmutable('today');
        if ($d === false || $d <= $today || $d > $today->modify('+' . self::MAX_DAYS . ' days')) {
            throw new \InvalidArgumentException('The order must end after today and within ' . self::MAX_DAYS . ' days; it can be renewed.');
        }
        $person = Database::get('identity')->prepare("SELECT home_node FROM persons WHERE nin = ? AND status <> 'merged'");
        $person->execute([$nin]);
        $node = $person->fetchColumn();
        if ($node === false) {
            throw new \InvalidArgumentException('No current record with that NIN.');
        }
        $db = Database::get('security');
        $db->beginTransaction();
        try {
            $exists = $db->prepare('SELECT 1 FROM court_orders WHERE reference = ?');
            $exists->execute([$ref]);
            if ($exists->fetchColumn()) {
                throw new \InvalidArgumentException('An order with this reference already exists.');
            }
            $db->prepare('INSERT INTO court_orders (reference, court, judge, subject_nin, issued_for_agency, scope, issued_on, expires_on, created_by)
                          VALUES (?, ?, ?, ?, ?, ?, current_date, ?, ?)')
                ->execute([$ref, $judge['agency'], $judge['name'], $nin, $agency, $scope, $expires, $judge['username']]);
            Ledger::append('COURT_ORDER_ISSUED', 'fed', ['reference' => $ref, 'agency' => $agency, 'scope' => $scope, 'expires_on' => $expires], $nin);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return $ref;
    }

    /** Returns the order if it authorises this agency to do $scope on this person today; otherwise explains why not. */
    public static function requireValid(string $reference, string $nin, string $agency, string $scope): array
    {
        $s = Database::get('security')->prepare('SELECT *, expires_on < current_date AS expired, issued_on > current_date AS future FROM court_orders WHERE reference = ?');
        $s->execute([strtoupper(trim($reference))]);
        $o = $s->fetch();
        $reason = match (true) {
            !$o => 'No court order with this reference.',
            $o['revoked_at'] !== null => 'This court order has been revoked.',
            $o['expired'] => 'This court order expired on ' . $o['expires_on'] . '.',
            $o['future'] => 'This court order is not in force yet.',
            trim($o['subject_nin']) !== $nin => 'This court order is about a different person.',
            $o['issued_for_agency'] !== $agency => 'This court order was issued to another agency.',
            $o['scope'] !== $scope => 'This court order does not allow this: it covers "' . strtolower(self::SCOPES[$o['scope']]) . '".',
            default => null,
        };
        if ($reason !== null) {
            throw new \InvalidArgumentException($reason);
        }
        return $o;
    }

    public static function revoke(array $judge, string $reference, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new \InvalidArgumentException('Give the reason for revoking the order.');
        }
        $db = Database::get('security');
        $s = $db->prepare('UPDATE court_orders SET revoked_at = now(), revoked_by = ? WHERE reference = ? AND revoked_at IS NULL RETURNING trim(subject_nin)');
        $s->execute([$judge['username'], $reference]);
        $nin = $s->fetchColumn();
        if ($nin === false) {
            throw new \InvalidArgumentException('Order not found or already revoked.');
        }
        Ledger::append('COURT_ORDER_REVOKED', 'fed', ['reference' => $reference, 'reason_sha256' => hash('sha256', $reason)], $nin);
    }
}
