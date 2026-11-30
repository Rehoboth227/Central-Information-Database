<?php
declare(strict_types=1);

namespace Cis\Identity;

use Cis\Core\CanonicalJson;
use Cis\Core\Crypto;
use Cis\Core\Database;
use Cis\Ledger\Ledger;
use Cis\Ledger\Merkle;
use PDO;

/**
 * Loads the NIMC, health and sensitive-attribute extracts, and reconciles BVN records.
 *
 * Each file is one batch: loaded in a single transaction, fingerprinted with a Merkle root of
 * its record hashes, and anchored on the ledger. A file already imported is refused.
 */
final class Importer
{
    public function __construct(private readonly string $actor = 'import-cli')
    {
    }

    /** @return array{status:string, read:int, loaded:int, rejected:list<string>, batch?:int, ledger_height?:int} */
    public function importNimc(string $territory, string $file): array
    {
        $db = Database::get('identity');
        return $this->batch('NIMC', $territory, $file, $db, function (array $row) use ($db, $territory): ?string {
            foreach ([
                'nin' => Validate::nin($row['nin']), 'first_name' => Validate::name($row['first_name']),
                'middle_name' => Validate::name($row['middle_name'], false), 'last_name' => Validate::name($row['last_name']),
                'date_of_birth' => Validate::date($row['date_of_birth']), 'sex' => Validate::sex($row['sex']),
                'phone' => Validate::phone($row['phone']),
            ] as $field => $error) {
                if ($error !== null) {
                    return "{$field}: {$error}";
                }
            }
            $person = $row + ['status' => 'active', 'merged_into' => null];
            $hash = RecordHash::person($person);
            static $insertPerson, $insertAddress, $insertProv;
            $insertPerson ??= $db->prepare(
                'INSERT INTO persons (nin, status, first_name, middle_name, last_name, date_of_birth, sex, birth_state, home_node,
                    phone, email, father_nin, mother_nin, biometric_ref, record_hash, registered_via)
                 VALUES (?, \'active\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'NIMC_IMPORT\')
                 ON CONFLICT (nin) DO NOTHING RETURNING id'
            );
            $insertAddress ??= $db->prepare('INSERT INTO addresses (person_id, state, lga, street) VALUES (?, ?, ?, ?)');
            $insertProv ??= $db->prepare(
                "INSERT INTO field_provenance (person_id, field_name, source, evidence, confidence, recorded_by)
                 VALUES (?, 'ALL_FIELDS', 'NIMC_IMPORT', ?, 80, ?)"
            );
            $n = fn (string $k) => $row[$k] === '' ? null : $row[$k];
            $insertPerson->execute([
                $row['nin'], $row['first_name'], $n('middle_name'), $row['last_name'], $row['date_of_birth'], $row['sex'],
                $n('birth_state'), $territory, $n('phone'), $n('email'), $n('father_nin'), $n('mother_nin'), $n('biometric_ref'), $hash,
            ]);
            $id = $insertPerson->fetchColumn();
            if ($id === false) {
                return 'NIN already registered';
            }
            $insertAddress->execute([$id, $row['state'], $row['lga'], $n('street')]);
            $insertProv->execute([$id, 'NIMC extract ' . basename(dirname($this->currentFile)), $this->actor]);
            $this->leaves[] = $hash;
            return null;
        });
    }

    public function importHealth(string $territory, string $file): array
    {
        $db = Database::get('health');
        $stmt = $db->prepare(
            'INSERT INTO health_profiles (nin, blood_group, genotype, chronic_conditions) VALUES (?, ?, ?, ?)
             ON CONFLICT (nin) DO NOTHING'
        );
        return $this->batch('HEALTH', $territory, $file, $db, function (array $row) use ($stmt): ?string {
            if (($e = Validate::nin($row['nin'])) !== null) {
                return $e;
            }
            // Sickle cell disease is recorded as a chronic condition so emergency staff see it at once.
            $chronic = $row['genotype'] === 'SS' ? '{"Sickle cell disease"}' : '{}';
            $stmt->execute([$row['nin'], $row['blood_group'] ?: null, $row['genotype'] ?: null, $chronic]);
            if ($stmt->rowCount() === 0) {
                return 'health profile already exists';
            }
            $this->leaves[] = CanonicalJson::hash($row);
            return null;
        });
    }

    /** Religion and income are encrypted per person; the plaintext never reaches the database. */
    public function importSensitive(string $territory, string $file): array
    {
        $db = Database::get('identity');
        $ids = $this->personIds($db);
        $stmt = $db->prepare(
            'INSERT INTO sensitive_attributes (person_id, religion_enc, religion_in_stats, income_bracket_enc) VALUES (?, ?, ?, ?)
             ON CONFLICT (person_id) DO NOTHING'
        );
        return $this->batch('SENSITIVE', $territory, $file, $db, function (array $row) use ($stmt, $ids): ?string {
            $id = $ids[$row['nin']] ?? null;
            if ($id === null) {
                return 'no person with this NIN';
            }
            $religion = $row['religion'] === '' ? null : Crypto::encrypt($row['religion'], 'religion:' . $row['nin']);
            $income = $row['income_bracket'] === '' ? null : Crypto::encrypt($row['income_bracket'], 'income:' . $row['nin']);
            $stmt->bindValue(1, $id);
            $stmt->bindValue(2, $religion, $religion === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
            $stmt->bindValue(3, $religion !== null && $row['religion_in_stats'] === '1', PDO::PARAM_BOOL);
            $stmt->bindValue(4, $income, $income === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
            $stmt->execute();
            // The leaf hides the values: it fingerprints the encrypted form, not the religion itself.
            $this->leaves[] = hash('sha256', $row['nin'] . '|' . ($religion ?? '') . '|' . ($income ?? ''));
            return null;
        });
    }

    /**
     * Compares each BVN record with the NIMC record for the same NIN.
     * Matching records are linked and verified; disagreements go to the mismatch queue.
     */
    public function reconcileBvn(string $territory, string $file): array
    {
        $db = Database::get('identity');
        $people = [];
        foreach ($db->query('SELECT id, nin, first_name, middle_name, last_name, date_of_birth, phone FROM persons') as $p) {
            $people[trim($p['nin'])] = $p;
        }
        $link = $db->prepare('INSERT INTO bvn_links (bvn, person_id, bank, verified, verified_at) VALUES (?, ?, ?, ?, ?) ON CONFLICT (bvn) DO NOTHING');
        $queue = $db->prepare(
            "INSERT INTO mismatch_queue (nin, person_id, bvn, field_name, mismatch_kind, nimc_value, bvn_value)
             VALUES (?, ?, ?, ?, ?, ?, ?) ON CONFLICT (nin, field_name) WHERE status = 'OPEN' DO NOTHING"
        );
        $linked = $db->prepare('UPDATE persons SET bvn_linked = true WHERE id = ?');
        $prov = $db->prepare(
            "INSERT INTO field_provenance (person_id, field_name, source, evidence, confidence, recorded_by)
             VALUES (?, 'NAMES_AND_DOB', 'BVN_IMPORT', ?, 95, ?)"
        );
        $this->mismatches = 0;

        $result = $this->batch('BVN', $territory, $file, $db, function (array $row) use ($people, $link, $queue, $linked, $prov): ?string {
            if (!preg_match('/^22[0-9]{9}$/', $row['bvn'])) {
                return 'invalid BVN';
            }
            $person = $people[$row['nin']] ?? null;
            if ($person === null) {
                return 'BVN points to a NIN that does not exist';
            }
            $differences = self::compare($person, $row);
            $verified = $differences === [];
            $link->execute([$row['bvn'], $person['id'], $row['bank'], $verified ? 't' : 'f', $verified ? date('c') : null]);
            if ($link->rowCount() === 0) {
                return 'BVN already linked';
            }
            foreach ($differences as [$field, $kind, $nimc, $bvn]) {
                $queue->execute([$row['nin'], $person['id'], $row['bvn'], $field, $kind, $nimc, $bvn]);
                $this->mismatches++;
            }
            if ($verified) {
                $linked->execute([$person['id']]);
                $prov->execute([$person['id'], 'BVN ' . substr($row['bvn'], 0, 4) . '*******', $this->actor]);
            }
            $this->leaves[] = CanonicalJson::hash($row);
            return null;
        });
        $result['mismatches_queued'] = $this->mismatches;
        return $result;
    }

    /**
     * Field-by-field comparison of a NIMC record with a BVN record.
     * @return list<array{0:string,1:string,2:?string,3:?string}> [field, kind, nimc value, bvn value]
     */
    public static function compare(array $nimc, array $bvn): array
    {
        $norm = [Validate::class, 'normaliseName'];
        $out = [];
        $nf = $norm($nimc['first_name']);
        $nl = $norm($nimc['last_name']);
        $bf = $norm($bvn['first_name']);
        $bl = $norm($bvn['last_name']);
        if ($nf !== $bf && $nf === $bl && $nl === $bf) {
            $out[] = ['name_order', 'NAME_ORDER', $nimc['first_name'] . ' ' . $nimc['last_name'], $bvn['first_name'] . ' ' . $bvn['last_name']];
        } else {
            foreach (['first_name', 'middle_name', 'last_name'] as $f) {
                $a = $norm((string) $nimc[$f]);
                $b = $norm((string) $bvn[$f]);
                if ($a !== $b) {
                    $kind = $a !== '' && $b !== '' && levenshtein($a, $b) <= 2 ? 'NAME_SPELLING' : 'OTHER';
                    $out[] = [$f, $kind, $nimc[$f], $bvn[$f]];
                }
            }
        }
        if ($nimc['date_of_birth'] !== $bvn['date_of_birth']) {
            $out[] = ['date_of_birth', 'DOB', $nimc['date_of_birth'], $bvn['date_of_birth']];
        }
        if ((string) $nimc['phone'] !== $bvn['phone'] && $bvn['phone'] !== '') {
            $out[] = ['phone', 'PHONE', $nimc['phone'], $bvn['phone']];
        }
        return $out;
    }

    /** @var list<string> */
    private array $leaves = [];
    private int $mismatches = 0;
    private string $currentFile = '';

    private function batch(string $source, string $territory, string $file, PDO $db, callable $handle): array
    {
        $sha = hash_file('sha256', $file);
        $identity = Database::get('identity');
        $seen = $identity->prepare('SELECT id FROM import_batches WHERE source = ? AND territory = ? AND file_sha256 = ?');
        $seen->execute([$source, $territory, $sha]);
        if ($seen->fetchColumn()) {
            return ['status' => 'skipped: this file was already imported', 'read' => 0, 'loaded' => 0, 'rejected' => []];
        }

        $this->leaves = [];
        $this->currentFile = $file;
        $read = 0;
        $rejected = [];
        $db->beginTransaction();
        try {
            foreach (Csv::rows($file) as $line => $row) {
                $read++;
                $error = $handle($row);
                if ($error !== null) {
                    $rejected[] = "line {$line}: {$error}";
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        $root = Merkle::root($this->leaves);
        $ins = $identity->prepare(
            'INSERT INTO import_batches (source, territory, file_sha256, rows_read, rows_loaded, merkle_root, imported_by)
             VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id'
        );
        $ins->execute([$source, $territory, $sha, $read, count($this->leaves), $root, $this->actor]);
        $batchId = (int) $ins->fetchColumn();

        $anchor = Ledger::append('IMPORT_BATCH', $territory, [
            'batch_id' => $batchId, 'source' => $source, 'territory' => $territory,
            'file_sha256' => $sha, 'rows_loaded' => count($this->leaves), 'merkle_root' => $root,
        ]);
        $identity->prepare('UPDATE import_batches SET ledger_height = ? WHERE id = ?')->execute([$anchor['block']->height, $batchId]);

        return ['status' => 'imported', 'read' => $read, 'loaded' => count($this->leaves), 'rejected' => $rejected,
            'batch' => $batchId, 'ledger_height' => $anchor['block']->height];
    }

    /** @return array<string,string> NIN => person id */
    private function personIds(PDO $db): array
    {
        $ids = [];
        foreach ($db->query('SELECT nin, id FROM persons') as $r) {
            $ids[trim($r['nin'])] = $r['id'];
        }
        return $ids;
    }
}
