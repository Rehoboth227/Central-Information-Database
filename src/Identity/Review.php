<?php
declare(strict_types=1);

namespace Cis\Identity;

use Cis\Core\Crypto;
use Cis\Core\Database;
use Cis\Ledger\Ledger;
use PDO;

/**
 * Registrar decisions on the mismatch queue and on possible duplicates.
 * Every decision needs written evidence, is fingerprinted on the ledger, and every record a
 * registrar opens is written to the person's access log (which they will see in their portal).
 */
final class Review
{
    private const EDITABLE = ['first_name', 'middle_name', 'last_name', 'date_of_birth', 'phone', 'name_order'];

    public function __construct(private readonly array $officer)
    {
    }

    public function logAccess(string $personId, string $purpose): void
    {
        Database::get('identity')->prepare(
            "INSERT INTO access_log (actor_account, actor_role, actor_agency, subject_person, domain, action, purpose)
             VALUES (?, ?, ?, ?, 'IDENTITY', 'VIEW', ?)"
        )->execute([$this->officer['id'], $this->officer['role'], $this->officer['agency'], $personId, $purpose]);
    }

    /**
     * @param string $resolution NIMC_CORRECT | BVN_CORRECT | NEW_VALUE
     */
    public function resolveMismatch(int $id, string $resolution, string $newValue, string $evidence): void
    {
        $evidence = trim($evidence);
        if (mb_strlen($evidence) < 5) {
            throw new \InvalidArgumentException('Describe the evidence you checked, for example a birth certificate number.');
        }
        if (!in_array($resolution, ['NIMC_CORRECT', 'BVN_CORRECT', 'NEW_VALUE'], true)) {
            throw new \InvalidArgumentException('Choose which value is correct.');
        }
        $db = Database::get('identity');
        $db->beginTransaction();
        try {
            $item = $this->lockOpenMismatch($db, $id);
            $field = $item['field_name'];
            if (!in_array($field, self::EDITABLE, true)) {
                throw new \InvalidArgumentException('This kind of mismatch cannot be corrected here.');
            }
            $person = $this->lockPerson($db, $item['person_id']);
            $oldHash = $person['record_hash'];

            $changes = [];
            if ($field === 'name_order') {
                if ($resolution === 'NEW_VALUE') {
                    throw new \InvalidArgumentException('For a name-order mismatch, choose NIMC or BVN.');
                }
                if ($resolution === 'BVN_CORRECT') {
                    $changes = ['first_name' => $person['last_name'], 'last_name' => $person['first_name']];
                }
                $final = $resolution === 'BVN_CORRECT' ? $item['bvn_value'] : $item['nimc_value'];
            } else {
                $final = match ($resolution) {
                    'NIMC_CORRECT' => (string) $item['nimc_value'],
                    'BVN_CORRECT' => (string) $item['bvn_value'],
                    'NEW_VALUE' => trim($newValue),
                };
                $error = match ($field) {
                    'date_of_birth' => Validate::date($final),
                    'phone' => Validate::phone($final),
                    'middle_name' => Validate::name($final, false),
                    default => Validate::name($final),
                };
                if ($error !== null) {
                    throw new \InvalidArgumentException(ucfirst(str_replace('_', ' ', $field)) . ": {$error}.");
                }
                if ($final !== (string) $person[$field]) {
                    $changes[$field] = $final === '' ? null : $final;
                }
            }

            $newHash = $oldHash;
            if ($changes !== []) {
                $newHash = RecordHash::person(array_merge($person, $changes));
                $sets = implode(', ', array_map(fn ($c) => "{$c} = ?", array_keys($changes)));
                $db->prepare("UPDATE persons SET {$sets}, record_hash = ? WHERE id = ?")
                    ->execute([...array_values($changes), $newHash, $person['id']]);
                $db->prepare(
                    "INSERT INTO field_provenance (person_id, field_name, source, evidence, confidence, recorded_by)
                     VALUES (?, ?, 'CORRECTION', ?, 90, ?)"
                )->execute([$person['id'], $field, $evidence, $this->officer['username']]);
            }
            $db->prepare(
                "UPDATE mismatch_queue SET status = 'RESOLVED', resolution = ?, resolved_value = ?, evidence = ?, resolved_by = ?, resolved_at = now()
                 WHERE id = ?"
            )->execute([$resolution, $final, $evidence, $this->officer['username'], $id]);

            // When nothing is left open for this person, the BVN link becomes verified.
            $open = $db->prepare("SELECT count(*) FROM mismatch_queue WHERE person_id = ? AND status = 'OPEN'");
            $open->execute([$person['id']]);
            if ((int) $open->fetchColumn() === 0) {
                $db->prepare('UPDATE bvn_links SET verified = true, verified_at = now() WHERE person_id = ? AND NOT verified')->execute([$person['id']]);
                $db->prepare('UPDATE persons SET bvn_linked = true WHERE id = ?')->execute([$person['id']]);
            }

            Ledger::append('MISMATCH_RESOLVED', $person['home_node'], [
                'queue_id' => $id, 'field' => $field, 'resolution' => $resolution, 'officer' => $this->officer['username'],
                'old_record_hash' => $oldHash, 'new_record_hash' => $newHash, 'evidence_sha256' => hash('sha256', $evidence),
            ], trim($person['nin']));
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** @param string $decision CONFIRMED_DUPLICATE | NOT_DUPLICATE */
    public function decideDuplicate(int $id, string $decision, ?string $masterId, string $evidence): void
    {
        $evidence = trim($evidence);
        if (mb_strlen($evidence) < 5) {
            throw new \InvalidArgumentException('Describe how you checked, for example fingerprints re-taken at the centre.');
        }
        $db = Database::get('identity');
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT * FROM duplicate_candidates WHERE id = ? AND status = 'OPEN' FOR UPDATE");
            $stmt->execute([$id]);
            $cand = $stmt->fetch() ?: throw new \InvalidArgumentException('This case was already decided.');
            $a = $this->lockPerson($db, $cand['person_a']);
            $b = $this->lockPerson($db, $cand['person_b']);
            $scope = in_array($this->officer['node'], ['lagos', 'osun', 'fct'], true) ? $this->officer['node'] : null;
            if ($scope !== null && !in_array($scope, [$a['home_node'], $b['home_node']], true)) {
                throw new \InvalidArgumentException('Neither record belongs to your territory.');
            }

            if ($decision === 'NOT_DUPLICATE') {
                $db->prepare("UPDATE duplicate_candidates SET status = 'NOT_DUPLICATE', reviewed_by = ?, reviewed_at = now(), reason = reason || ' | ' || ? WHERE id = ?")
                    ->execute([$this->officer['username'], $evidence, $id]);
                Ledger::append('DUPLICATE_DISMISSED', $a['home_node'], [
                    'candidate_id' => $id, 'officer' => $this->officer['username'], 'evidence_sha256' => hash('sha256', $evidence),
                    'other_subject_ref' => Crypto::subjectRef(trim($b['nin'])),
                ], trim($a['nin']));
            } elseif ($decision === 'CONFIRMED_DUPLICATE') {
                if (!in_array($masterId, [$a['id'], $b['id']], true)) {
                    throw new \InvalidArgumentException('Choose which record to keep.');
                }
                [$master, $merged] = $masterId === $a['id'] ? [$a, $b] : [$b, $a];
                $mergedHash = RecordHash::person(['status' => 'merged', 'merged_into' => $master['id']] + $merged);
                $db->prepare("UPDATE persons SET status = 'merged', merged_into = ?, record_hash = ? WHERE id = ?")
                    ->execute([$master['id'], $mergedHash, $merged['id']]);
                $db->prepare('UPDATE bvn_links SET person_id = ? WHERE person_id = ?')->execute([$master['id'], $merged['id']]);
                // Digital ID cards of the retired record stop being valid at once.
                $db->prepare("UPDATE id_credentials SET revoked_at = now(), reason = 'Record merged into another' WHERE person_id = ? AND revoked_at IS NULL")
                    ->execute([$merged['id']]);
                $db->prepare("UPDATE duplicate_candidates SET status = 'CONFIRMED_DUPLICATE', master_person = ?, reviewed_by = ?, reviewed_at = now(), reason = reason || ' | ' || ? WHERE id = ?")
                    ->execute([$master['id'], $this->officer['username'], $evidence, $id]);
                // Other open cases involving the retired record no longer need a decision.
                $db->prepare("UPDATE duplicate_candidates SET status = 'CONFIRMED_DUPLICATE', master_person = ?, reviewed_by = ?, reviewed_at = now()
                              WHERE status = 'OPEN' AND ? IN (person_a, person_b) AND ? IN (person_a, person_b)")
                    ->execute([$master['id'], $this->officer['username'], $merged['id'], $master['id']]);
                Ledger::append('RECORDS_MERGED', $master['home_node'], [
                    'candidate_id' => $id, 'officer' => $this->officer['username'], 'evidence_sha256' => hash('sha256', $evidence),
                    'retired_subject_ref' => Crypto::subjectRef(trim($merged['nin'])), 'retired_record_hash' => $mergedHash,
                ], trim($master['nin']));
            } else {
                throw new \InvalidArgumentException('Choose a decision.');
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private function lockOpenMismatch(PDO $db, int $id): array
    {
        $stmt = $db->prepare("SELECT * FROM mismatch_queue WHERE id = ? AND status = 'OPEN' FOR UPDATE");
        $stmt->execute([$id]);
        $item = $stmt->fetch() ?: throw new \InvalidArgumentException('This mismatch was already resolved.');
        $scope = in_array($this->officer['node'], ['lagos', 'osun', 'fct'], true) ? $this->officer['node'] : null;
        if ($scope !== null) {
            $p = $db->prepare('SELECT home_node FROM persons WHERE id = ?');
            $p->execute([$item['person_id']]);
            if ($p->fetchColumn() !== $scope) {
                throw new \InvalidArgumentException('This record belongs to another territory.');
            }
        }
        return $item;
    }

    private function lockPerson(PDO $db, string $id): array
    {
        $stmt = $db->prepare('SELECT * FROM persons WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $p = $stmt->fetch() ?: throw new \RuntimeException('Person not found.');
        if ($p['status'] === 'merged') {
            throw new \InvalidArgumentException('One of these records was already merged into another.');
        }
        return $p;
    }
}
