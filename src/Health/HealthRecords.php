<?php
declare(strict_types=1);

namespace Cis\Health;

use Cis\Auth\Sms;
use Cis\Core\CanonicalJson;
use Cis\Core\Database;
use Cis\Identity\Validate;
use Cis\Ledger\Ledger;

/**
 * What a clinician may see, and when:
 *  - Always (routine or emergency): name, age, sex, blood group, genotype, allergies, chronic
 *    conditions, and how to reach the family.
 *  - Past encounters from other facilities: only with the patient's consent, or under emergency
 *    ("break-glass") access, which needs a written reason, texts the patient and goes on the ledger.
 *  - Encounters recorded by the clinician's own facility: always.
 * Every opening of a record is in the patient's access log.
 */
final class HealthRecords
{
    public const GRANT_MINUTES = 30;
    public const ENCOUNTER_TYPES = ['EMERGENCY', 'OUTPATIENT', 'INPATIENT', 'VACCINATION', 'SURGERY', 'ROUTINE'];

    public function __construct(private readonly array $clinician)
    {
    }

    /** Opens a patient's record. Returns the grant to keep in the clinician's session. */
    public function open(string $nin, string $mode, string $reason): array
    {
        if (Validate::nin($nin) !== null) {
            throw new \InvalidArgumentException('Enter an 11-digit NIN, or scan the patient\'s digital ID.');
        }
        $reason = trim($reason);
        if (!in_array($mode, ['ROUTINE', 'EMERGENCY'], true)) {
            throw new \InvalidArgumentException('Choose routine care or emergency.');
        }
        if (mb_strlen($reason) < ($mode === 'EMERGENCY' ? 10 : 3)) {
            throw new \InvalidArgumentException($mode === 'EMERGENCY'
                ? 'Emergency access needs a reason of at least 10 characters, for example "Unconscious after road accident".'
                : 'Say why you are opening the record, for example "Outpatient consultation".');
        }
        $db = Database::get('identity');
        $s = $db->prepare("SELECT id, trim(nin) AS nin, status, merged_into, phone, home_node FROM persons WHERE nin = ?");
        $s->execute([$nin]);
        $p = $s->fetch();
        if ($p && $p['status'] === 'merged') {
            $m = $db->prepare('SELECT id, trim(nin) AS nin, status, merged_into, phone, home_node FROM persons WHERE id = ?');
            $m->execute([$p['merged_into']]);
            $p = $m->fetch();
        }
        if (!$p) {
            throw new \InvalidArgumentException('No record with this NIN.');
        }
        $facility = $this->clinician['agency'] ?: 'a health facility';
        $db->prepare('INSERT INTO access_log (actor_account, actor_role, actor_agency, subject_person, domain, action, purpose) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$this->clinician['id'], 'DOCTOR', $facility, $p['id'], $mode === 'EMERGENCY' ? 'HEALTH_EMERGENCY' : 'HEALTH', 'OPEN',
                ($mode === 'EMERGENCY' ? 'Emergency access: ' : '') . $reason]);
        if ($mode === 'EMERGENCY') {
            Ledger::append('HEALTH_EMERGENCY_ACCESS', $p['home_node'], [
                'clinician' => $this->clinician['username'], 'facility' => $facility, 'reason_sha256' => hash('sha256', $reason),
            ], $p['nin']);
            if ($p['phone']) {
                Sms::send($p['phone'], "Nigeria ID: your health record was opened in an emergency at {$facility}. See who and why in the citizen portal.");
            }
        }
        return ['nin' => $p['nin'], 'person_id' => $p['id'], 'mode' => $mode, 'reason' => $reason, 'until' => time() + 60 * self::GRANT_MINUTES, 'redirected' => $p['nin'] !== $nin];
    }

    public static function grantValid(?array $grant): bool
    {
        return $grant !== null && $grant['until'] > time();
    }

    public function view(array $grant): array
    {
        $id = Database::get('identity');
        $s = $id->prepare("SELECT trim(nin) AS nin, first_name, middle_name, last_name, date_of_birth, sex, phone, father_nin, mother_nin FROM persons WHERE id = ?");
        $s->execute([$grant['person_id']]);
        $person = $s->fetch();

        // Family to call: parents and children, with phone numbers. Nothing else from identity.
        $fam = $id->prepare("SELECT first_name || ' ' || last_name AS name, phone,
                                    CASE WHEN nin IN (?, ?) THEN 'Parent' ELSE 'Child' END AS relation
                             FROM persons WHERE status <> 'merged' AND (nin IN (?, ?) OR father_nin = ? OR mother_nin = ?) AND phone IS NOT NULL
                             ORDER BY relation, date_of_birth LIMIT 6");
        $fam->execute([$person['father_nin'] ?? '', $person['mother_nin'] ?? '', $person['father_nin'] ?? '', $person['mother_nin'] ?? '', $grant['nin'], $grant['nin']]);

        $consent = $id->prepare("SELECT granted FROM consents WHERE person_id = ? AND scope = 'HEALTH_RECORD_SHARING'");
        $consent->execute([$grant['person_id']]);
        $shared = (bool) $consent->fetchColumn();

        $h = Database::get('health');
        $profile = $h->prepare('SELECT * FROM health_profiles WHERE nin = ?');
        $profile->execute([$grant['nin']]);
        $seeAll = $grant['mode'] === 'EMERGENCY' || $shared;
        $enc = $h->prepare('SELECT id, facility_name, facility_state, encounter_type, occurred_at, resource, recorded_by, emergency FROM encounters
                            WHERE nin = ? AND (? OR facility_name = ?) ORDER BY occurred_at DESC LIMIT 50');
        $enc->execute([$grant['nin'], $seeAll ? 't' : 'f', $this->clinician['agency']]);
        $hidden = $h->prepare('SELECT count(*) FROM encounters WHERE nin = ? AND facility_name <> ?');
        $hidden->execute([$grant['nin'], $this->clinician['agency']]);

        return [
            'person' => $person,
            'family' => $fam->fetchAll(),
            'profile' => $profile->fetch() ?: null,
            'encounters' => array_map(fn ($e) => ['resource' => json_decode($e['resource'], true)] + $e, $enc->fetchAll()),
            'hiddenCount' => $seeAll ? 0 : (int) $hidden->fetchColumn(),
            'consent' => $shared,
        ];
    }

    /** Records an encounter as an HL7 FHIR R4 Encounter resource. Returns its id. */
    public function addEncounter(array $grant, string $type, string $complaint, string $diagnosis, string $treatment, string $newAllergy): string
    {
        $complaint = trim($complaint);
        $diagnosis = trim($diagnosis);
        if (!in_array($type, self::ENCOUNTER_TYPES, true) || $complaint === '' || $diagnosis === '') {
            throw new \InvalidArgumentException('Choose the type of visit and write the complaint and the diagnosis.');
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $facility = $this->clinician['agency'];
        $state = ['lagos' => 'Lagos', 'osun' => 'Osun', 'fct' => 'FCT'][$this->clinician['node']] ?? 'Unknown';
        $resource = [
            'resourceType' => 'Encounter',
            'status' => 'finished',
            'class' => ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                'code' => match ($type) { 'EMERGENCY' => 'EMER', 'INPATIENT', 'SURGERY' => 'IMP', default => 'AMB' }],
            'type' => [['text' => ucfirst(strtolower($type))]],
            'subject' => ['identifier' => ['system' => 'urn:ng:nin', 'value' => $grant['nin']]],
            'participant' => [['individual' => ['identifier' => ['system' => 'urn:ng:pilot:clinician', 'value' => $this->clinician['username']], 'display' => $this->clinician['name']]]],
            'period' => ['start' => $now, 'end' => $now],
            'reasonCode' => [['text' => mb_substr($complaint, 0, 500)]],
            'diagnosis' => [['condition' => ['display' => mb_substr($diagnosis, 0, 500)]]],
            'serviceProvider' => ['display' => $facility],
            'extension' => array_values(array_filter([
                trim($treatment) !== '' ? ['url' => 'urn:ng:pilot:treatment', 'valueString' => mb_substr(trim($treatment), 0, 1000)] : null,
            ])),
        ];
        $hash = CanonicalJson::hash($resource);
        $h = Database::get('health');
        $h->beginTransaction();
        try {
            $ins = $h->prepare('INSERT INTO encounters (nin, facility_name, facility_state, clinician_license, encounter_type, occurred_at, resource, record_hash, recorded_by, emergency)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id');
            $ins->execute([$grant['nin'], $facility, $state, 'PILOT-' . $this->clinician['username'], $type, $now, json_encode($resource, JSON_UNESCAPED_SLASHES),
                $hash, $this->clinician['username'], $grant['mode'] === 'EMERGENCY' ? 't' : 'f']);
            $encounterId = $ins->fetchColumn();
            $allergy = trim($newAllergy);
            if ($allergy !== '') {
                $h->prepare("INSERT INTO health_profiles (nin, allergies) VALUES (?, ARRAY[?])
                             ON CONFLICT (nin) DO UPDATE SET allergies = CASE WHEN ? = ANY(health_profiles.allergies) THEN health_profiles.allergies
                                                                            ELSE array_append(health_profiles.allergies, ?) END")
                    ->execute([$grant['nin'], mb_substr($allergy, 0, 80), $allergy, mb_substr($allergy, 0, 80)]);
            }
            $node = in_array($this->clinician['node'], ['lagos', 'osun', 'fct'], true) ? $this->clinician['node'] : 'fed';
            Ledger::append('HEALTH_RECORD_ADDED', $node, ['encounter_id' => $encounterId, 'record_hash' => $hash, 'facility' => $facility], $grant['nin']);
            $h->commit();
        } catch (\Throwable $e) {
            $h->rollBack();
            throw $e;
        }
        return $encounterId;
    }
}
