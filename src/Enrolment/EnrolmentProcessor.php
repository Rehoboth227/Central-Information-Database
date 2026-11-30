<?php
declare(strict_types=1);

namespace Cis\Enrolment;

use Cis\Core\Crypto;
use Cis\Core\Database;
use Cis\Identity\DuplicateDetector;
use Cis\Identity\RecordHash;
use Cis\Identity\Validate;
use Cis\Ledger\Ledger;
use Cis\Seed\Geography;

/**
 * Turns sealed enrolment packets into identity records.
 *
 *  - Fingerprints already on file      -> DUPLICATE: the person already has a NIN; none is issued.
 *  - Name and birth date look like someone else's -> NIN issued as provisional + case for a registrar.
 *  - Otherwise                          -> NIN issued, record active.
 *  - Invalid data                       -> REJECTED with the reason, so the centre can re-capture.
 */
final class EnrolmentProcessor
{
    public const STATES = [
        'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Delta', 'Ebonyi',
        'Edo', 'Ekiti', 'Enugu', 'FCT', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 'Kwara',
        'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara',
    ];
    public const RELIGIONS = ['CHRISTIANITY', 'ISLAM', 'TRADITIONAL', 'OTHER', 'NONE'];
    public const INCOME = ['BELOW_50K', '50K_150K', '150K_500K', '500K_1_5M', 'ABOVE_1_5M'];

    public function __construct(private readonly string $officer = 'enrolment-cli')
    {
    }

    /** @return array<string,int> counts by outcome */
    public function run(string $node, int $limit = 200): array
    {
        $nodeDb = Database::node($node);
        $counts = ['ACCEPTED' => 0, 'PROVISIONAL' => 0, 'DUPLICATE' => 0, 'REJECTED' => 0];
        for ($i = 0; $i < $limit; $i++) {
            $nodeDb->beginTransaction();
            $row = $nodeDb->query("SELECT id, payload_enc FROM enrolment_packets WHERE status = 'RECEIVED' ORDER BY received_at LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch();
            if (!$row) {
                $nodeDb->commit();
                break;
            }
            try {
                $envelope = json_decode(stream_get_contents($row['payload_enc']) ?: '', true, 16, JSON_THROW_ON_ERROR);
                [$status, $nin, $note, $outcome] = $this->handle($node, $envelope);
            } catch (\Throwable $e) {
                [$status, $nin, $note, $outcome] = ['REJECTED', null, $e->getMessage(), 'REJECTED'];
            }
            $nodeDb->prepare('UPDATE enrolment_packets SET status = ?, provisional_nin = ?, notes = ?, processed_at = now() WHERE id = ?')
                ->execute([$status, $nin, $note, $row['id']]);
            $nodeDb->commit();
            $counts[$outcome]++;
        }
        return $counts;
    }

    /** @return array{0:string,1:?string,2:string,3:string} packet status, NIN, note, outcome */
    private function handle(string $node, array $envelope): array
    {
        $p = PacketCrypto::open($envelope);
        $str = fn (string $k) => trim((string) ($p[$k] ?? ''));
        $person = [
            'first_name' => $str('first_name'), 'middle_name' => $str('middle_name'), 'last_name' => $str('last_name'),
            'date_of_birth' => $str('date_of_birth'), 'sex' => $str('sex'), 'birth_state' => $str('birth_state'),
            'phone' => $str('phone'), 'email' => $str('email'), 'father_nin' => $str('father_nin'), 'mother_nin' => $str('mother_nin'),
            'biometric_ref' => $str('biometric_ref'),
        ];
        $errors = array_filter([
            'first name' => Validate::name($person['first_name']),
            'middle name' => Validate::name($person['middle_name'], false),
            'last name' => Validate::name($person['last_name']),
            'date of birth' => Validate::date($person['date_of_birth']),
            'sex' => Validate::sex($person['sex']),
            'phone' => Validate::phone($person['phone']),
            'state of origin' => in_array($person['birth_state'], self::STATES, true) ? null : 'not a Nigerian state',
            'LGA' => in_array($str('lga'), Geography::TERRITORIES[$node]['lgas'], true) ? null : 'not an LGA of this territory',
            "father's NIN" => $person['father_nin'] === '' ? null : Validate::nin($person['father_nin']),
            "mother's NIN" => $person['mother_nin'] === '' ? null : Validate::nin($person['mother_nin']),
            'email' => $person['email'] === '' || filter_var($person['email'], FILTER_VALIDATE_EMAIL) ? null : 'not a valid address',
            'consent' => ($p['consent'] ?? false) === true ? null : 'consent was not recorded',
        ]);
        if ($errors) {
            return ['REJECTED', null, implode('; ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($errors), $errors)), 'REJECTED'];
        }

        $db = Database::get('identity');
        $db->beginTransaction();
        try {
            if ($person['biometric_ref'] !== '') {
                $match = $db->prepare("SELECT trim(nin) FROM persons WHERE biometric_ref = ? AND status <> 'merged' LIMIT 1");
                $match->execute([$person['biometric_ref']]);
                if ($existing = $match->fetchColumn()) {
                    $db->rollBack();
                    Ledger::append('ENROLMENT_DUPLICATE', $node, ['packet_id' => $envelope['id'], 'existing_subject_ref' => Crypto::subjectRef($existing)]);
                    return ['DUPLICATE', $existing, "Fingerprints match an existing record. This person already has NIN {$existing}; no new NIN issued.", 'DUPLICATE'];
                }
            }

            $lookalikes = $this->lookalikes($db, $person);
            $status = $lookalikes ? 'provisional' : 'active';
            $nin = $this->newNin($db);
            $record = $person + ['nin' => $nin, 'status' => $status, 'merged_into' => null];
            $hash = RecordHash::person($record);
            $nul = fn (string $v) => $v === '' ? null : $v;
            $ins = $db->prepare(
                "INSERT INTO persons (nin, status, first_name, middle_name, last_name, date_of_birth, sex, birth_state, home_node, phone, email,
                    father_nin, mother_nin, biometric_ref, record_hash, registered_via)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ENROLMENT') RETURNING id"
            );
            $ins->execute([$nin, $status, $person['first_name'], $nul($person['middle_name']), $person['last_name'], $person['date_of_birth'],
                $person['sex'], $person['birth_state'], $node, $nul($person['phone']), $nul($person['email']), $nul($person['father_nin']),
                $nul($person['mother_nin']), $nul($person['biometric_ref']), $hash]);
            $id = $ins->fetchColumn();
            $db->prepare('INSERT INTO addresses (person_id, state, lga, street) VALUES (?, ?, ?, ?)')
                ->execute([$id, Geography::TERRITORIES[$node]['state'], $str('lga'), $nul($str('street'))]);
            $db->prepare("INSERT INTO field_provenance (person_id, field_name, source, evidence, confidence, recorded_by)
                          VALUES (?, 'ALL_FIELDS', 'ENROLMENT', ?, 85, ?)")
                ->execute([$id, 'Packet ' . PacketCrypto::reference($envelope) . ' from ' . $envelope['kit_id'], $this->officer]);

            $religion = in_array($p['religion'] ?? '', self::RELIGIONS, true) ? $p['religion'] : null;
            $income = in_array($p['income_bracket'] ?? '', self::INCOME, true) ? $p['income_bracket'] : null;
            if ($religion !== null || $income !== null) {
                $s = $db->prepare('INSERT INTO sensitive_attributes (person_id, religion_enc, religion_in_stats, income_bracket_enc) VALUES (?, ?, ?, ?)');
                $s->bindValue(1, $id);
                $s->bindValue(2, $religion ? Crypto::encrypt($religion, "religion:{$nin}") : null, $religion ? \PDO::PARAM_LOB : \PDO::PARAM_NULL);
                $s->bindValue(3, $religion !== null && ($p['religion_in_stats'] ?? false) === true, \PDO::PARAM_BOOL);
                $s->bindValue(4, $income ? Crypto::encrypt($income, "income:{$nin}") : null, $income ? \PDO::PARAM_LOB : \PDO::PARAM_NULL);
                $s->execute();
            }

            $cases = [];
            foreach ($lookalikes as [$otherId, $score, $reason]) {
                [$a, $b] = strcmp($id, $otherId) < 0 ? [$id, $otherId] : [$otherId, $id];
                $c = $db->prepare("INSERT INTO duplicate_candidates (person_a, person_b, match_score, method, reason) VALUES (?, ?, ?, 'DEMOGRAPHIC', ?) RETURNING id");
                $c->execute([$a, $b, $score, $reason . ' (new enrolment)']);
                $cases[] = '#' . $c->fetchColumn();
            }
            Ledger::append('ENROLMENT_ACCEPTED', $node, [
                'packet_id' => $envelope['id'], 'packet_sha256' => hash('sha256', $envelope['ct']), 'record_hash' => $hash, 'status' => $status,
            ], $nin);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $lookalikes
            ? ['ACCEPTED', $nin, 'NIN issued as provisional: looks like an existing record. Registrar review case ' . implode(', ', $cases) . '.', 'PROVISIONAL']
            : ['ACCEPTED', $nin, 'NIN issued.', 'ACCEPTED'];
    }

    /** @return list<array{0:string,1:int,2:string}> */
    private function lookalikes(\PDO $db, array $person): array
    {
        $stmt = $db->prepare("SELECT id, trim(nin) AS nin, first_name, middle_name, last_name, date_of_birth, sex, birth_state, phone, biometric_ref, father_nin, mother_nin
                              FROM persons WHERE date_of_birth = ? AND status <> 'merged'");
        $stmt->execute([$person['date_of_birth']]);
        $key = metaphone(Validate::normaliseName($person['last_name']));
        $out = [];
        foreach ($stmt as $other) {
            if (metaphone(Validate::normaliseName($other['last_name'])) !== $key) {
                continue;
            }
            [$score, $reason] = DuplicateDetector::score($person + ['nin' => ''], $other);
            if ($score >= DuplicateDetector::DEMOGRAPHIC_THRESHOLD) {
                $out[] = [$other['id'], $score, $reason];
            }
        }
        return $out;
    }

    private function newNin(\PDO $db): string
    {
        $check = $db->prepare('SELECT 1 FROM persons WHERE nin = ?');
        do {
            $nin = (string) random_int(1, 9) . str_pad((string) random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
            $check->execute([$nin]);
        } while ($check->fetchColumn());
        return $nin;
    }
}
