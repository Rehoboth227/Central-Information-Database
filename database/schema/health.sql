-- cis_health: run for the health sector (NHIA, hospitals). Linked to identity by NIN.

CREATE TABLE health_profiles (
    nin                      char(11) PRIMARY KEY CHECK (nin ~ '^[1-9][0-9]{10}$'),
    blood_group              text CHECK (blood_group IN ('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-')),
    genotype                 text CHECK (genotype IN ('AA', 'AS', 'AC', 'SS', 'SC', 'CC')),
    allergies                text[] NOT NULL DEFAULT '{}',
    chronic_conditions       text[] NOT NULL DEFAULT '{}',
    disabilities             text[] NOT NULL DEFAULT '{}',
    organ_donor              boolean NOT NULL DEFAULT false,
    emergency_contact_name   text,
    emergency_contact_phone  text,
    updated_at               timestamptz NOT NULL DEFAULT now()
);
CREATE TRIGGER health_profiles_touch BEFORE UPDATE ON health_profiles FOR EACH ROW EXECUTE FUNCTION cis_touch_updated_at();

-- Clinical encounters. `resource` holds an HL7 FHIR Encounter resource (step 4).
CREATE TABLE encounters (
    id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    nin                char(11) NOT NULL,
    facility_name      text NOT NULL,
    facility_state     text NOT NULL,
    clinician_license  text NOT NULL,
    encounter_type     text NOT NULL CHECK (encounter_type IN ('EMERGENCY', 'OUTPATIENT', 'INPATIENT', 'VACCINATION', 'SURGERY', 'ROUTINE')),
    occurred_at        timestamptz NOT NULL,
    resource           jsonb NOT NULL,
    record_hash        char(64) NOT NULL,
    created_at         timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX encounters_nin_idx ON encounters (nin, occurred_at DESC);
CREATE TRIGGER encounters_append_only BEFORE UPDATE OR DELETE ON encounters
    FOR EACH ROW EXECUTE FUNCTION cis_append_only();
