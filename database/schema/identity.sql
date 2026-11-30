-- cis_identity: the identity core run by NIMC.
-- Holds only what identifies a person. Health, security, tax and education data
-- live in their own agencies' databases and link here by NIN.

CREATE TABLE persons (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    nin             char(11) NOT NULL UNIQUE CHECK (nin ~ '^[1-9][0-9]{10}$'),
    status          text NOT NULL DEFAULT 'provisional'
                    CHECK (status IN ('provisional', 'active', 'deceased', 'merged', 'suspended')),
    merged_into     uuid REFERENCES persons(id),
    first_name      text NOT NULL,
    middle_name     text,
    last_name       text NOT NULL,
    date_of_birth   date NOT NULL,
    sex             char(1) NOT NULL CHECK (sex IN ('M', 'F')),
    birth_state     text,
    birth_lga       text,
    home_node       text NOT NULL CHECK (home_node IN ('lagos', 'osun', 'fct')),
    phone           text CHECK (phone ~ '^\+234[0-9]{10}$'),
    email           text,
    father_nin      char(11),
    mother_nin      char(11),
    photo_ref       text,
    biometric_ref   text,
    bvn_linked      boolean NOT NULL DEFAULT false,
    record_hash     char(64),
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    CHECK (status <> 'merged' OR merged_into IS NOT NULL)
);
CREATE INDEX persons_name_dob_idx ON persons (lower(last_name), lower(first_name), date_of_birth);
CREATE INDEX persons_biometric_idx ON persons (biometric_ref);
CREATE INDEX persons_home_node_idx ON persons (home_node);
CREATE TRIGGER persons_touch BEFORE UPDATE ON persons FOR EACH ROW EXECUTE FUNCTION cis_touch_updated_at();

CREATE TABLE addresses (
    id          bigserial PRIMARY KEY,
    person_id   uuid NOT NULL REFERENCES persons(id),
    state       text NOT NULL,
    lga         text NOT NULL,
    ward        text,
    street      text,
    plus_code   text,
    valid_from  date NOT NULL DEFAULT current_date,
    valid_to    date,
    CHECK (valid_to IS NULL OR valid_to >= valid_from)
);
CREATE UNIQUE INDEX addresses_one_current ON addresses (person_id) WHERE valid_to IS NULL;
CREATE INDEX addresses_area_idx ON addresses (state, lga) WHERE valid_to IS NULL;

-- Where each value came from and how much we trust it. Append-only.
CREATE TABLE field_provenance (
    id           bigserial PRIMARY KEY,
    person_id    uuid NOT NULL REFERENCES persons(id),
    field_name   text NOT NULL,
    source       text NOT NULL CHECK (source IN ('NIMC_IMPORT', 'BVN_IMPORT', 'ENROLMENT', 'CORRECTION', 'VITAL_EVENT')),
    evidence     text,
    confidence   smallint NOT NULL CHECK (confidence BETWEEN 0 AND 100),
    recorded_by  text NOT NULL,
    recorded_at  timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX field_provenance_person_idx ON field_provenance (person_id, field_name);
CREATE TRIGGER field_provenance_append_only BEFORE UPDATE OR DELETE ON field_provenance
    FOR EACH ROW EXECUTE FUNCTION cis_append_only();

-- Religion and income: encrypted at rest; never shown on a record.
-- Only the statistics job decrypts them, and only to produce anonymous totals.
CREATE TABLE sensitive_attributes (
    person_id          uuid PRIMARY KEY REFERENCES persons(id),
    religion_enc       bytea,
    religion_in_stats  boolean NOT NULL DEFAULT false,
    income_bracket_enc bytea,
    updated_at         timestamptz NOT NULL DEFAULT now()
);
CREATE TRIGGER sensitive_touch BEFORE UPDATE ON sensitive_attributes FOR EACH ROW EXECUTE FUNCTION cis_touch_updated_at();

-- Births and deaths, shared with the National Population Commission.
CREATE TABLE vital_events (
    id                 bigserial PRIMARY KEY,
    event_type         text NOT NULL CHECK (event_type IN ('BIRTH', 'DEATH')),
    person_id          uuid NOT NULL REFERENCES persons(id),
    event_date         date NOT NULL,
    place_state        text NOT NULL,
    place_lga          text NOT NULL,
    certificate_no     text UNIQUE,
    registered_by_node text NOT NULL CHECK (registered_by_node IN ('lagos', 'osun', 'fct')),
    recorded_at        timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX vital_events_one_each ON vital_events (person_id, event_type);

-- Step 2: values that disagree between the NIMC and BVN records.
CREATE TABLE mismatch_queue (
    id             bigserial PRIMARY KEY,
    nin            char(11) NOT NULL,
    person_id      uuid REFERENCES persons(id),
    field_name     text NOT NULL,
    nimc_value     text,
    bvn_value      text,
    status         text NOT NULL DEFAULT 'OPEN' CHECK (status IN ('OPEN', 'RESOLVED', 'REJECTED')),
    resolved_value text,
    evidence       text,
    resolved_by    text,
    created_at     timestamptz NOT NULL DEFAULT now(),
    resolved_at    timestamptz
);
CREATE INDEX mismatch_queue_open_idx ON mismatch_queue (status, created_at);

-- Step 2: pairs of records that may be the same person registered twice.
CREATE TABLE duplicate_candidates (
    id             bigserial PRIMARY KEY,
    person_a       uuid NOT NULL REFERENCES persons(id),
    person_b       uuid NOT NULL REFERENCES persons(id),
    match_score    smallint NOT NULL CHECK (match_score BETWEEN 0 AND 100),
    method         text NOT NULL CHECK (method IN ('BIOMETRIC', 'DEMOGRAPHIC')),
    status         text NOT NULL DEFAULT 'OPEN' CHECK (status IN ('OPEN', 'CONFIRMED_DUPLICATE', 'NOT_DUPLICATE')),
    master_person  uuid REFERENCES persons(id),
    reviewed_by    text,
    created_at     timestamptz NOT NULL DEFAULT now(),
    reviewed_at    timestamptz,
    CHECK (person_a < person_b),
    UNIQUE (person_a, person_b)
);

-- Login accounts for citizens and officers.
CREATE TABLE accounts (
    id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    username         text NOT NULL UNIQUE,
    display_name     text NOT NULL,
    role             text NOT NULL CHECK (role IN ('CITIZEN', 'DOCTOR', 'SECURITY', 'STATE_AGENT', 'COURT', 'REGISTRAR', 'ADMIN')),
    agency           text,
    node             text CHECK (node IN ('fed', 'lagos', 'osun', 'fct')),
    person_id        uuid REFERENCES persons(id),
    password_hash    text NOT NULL,
    assurance_level  smallint NOT NULL DEFAULT 1 CHECK (assurance_level BETWEEN 1 AND 3),
    active           boolean NOT NULL DEFAULT true,
    created_at       timestamptz NOT NULL DEFAULT now(),
    CHECK (role <> 'CITIZEN' OR person_id IS NOT NULL)
);

-- Every read of a person's data, shown to that person in their portal.
-- Security-agency lookups are NOT written here; they go to the sealed log in cis_security.
CREATE TABLE access_log (
    id              bigserial PRIMARY KEY,
    at              timestamptz NOT NULL DEFAULT now(),
    actor_account   uuid REFERENCES accounts(id),
    actor_role      text NOT NULL,
    actor_agency    text,
    subject_person  uuid NOT NULL REFERENCES persons(id),
    domain          text NOT NULL CHECK (domain IN ('IDENTITY', 'HEALTH', 'TAX', 'EDUCATION', 'PRODUCTS')),
    action          text NOT NULL,
    purpose         text NOT NULL,
    consent_ref     text,
    ledger_height   bigint
);
CREATE INDEX access_log_subject_idx ON access_log (subject_person, at DESC);
CREATE TRIGGER access_log_append_only BEFORE UPDATE OR DELETE ON access_log
    FOR EACH ROW EXECUTE FUNCTION cis_append_only();
