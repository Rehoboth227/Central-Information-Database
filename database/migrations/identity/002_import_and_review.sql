-- Step 2: import batches, BVN links, mismatch kinds, account lockout.

ALTER TABLE persons ADD COLUMN registered_via text NOT NULL DEFAULT 'NIMC_IMPORT'
    CHECK (registered_via IN ('NIMC_IMPORT', 'ENROLMENT'));

-- One row per file loaded. The same file cannot be imported twice.
CREATE TABLE import_batches (
    id             bigserial PRIMARY KEY,
    source         text NOT NULL CHECK (source IN ('NIMC', 'BVN', 'HEALTH', 'SENSITIVE')),
    territory      text NOT NULL CHECK (territory IN ('lagos', 'osun', 'fct')),
    file_sha256    char(64) NOT NULL,
    rows_read      integer NOT NULL,
    rows_loaded    integer NOT NULL,
    merkle_root    char(64),
    ledger_height  bigint,
    imported_by    text NOT NULL,
    imported_at    timestamptz NOT NULL DEFAULT now(),
    UNIQUE (source, territory, file_sha256)
);

-- A link to the bank verification number, not a copy of the bank's record.
CREATE TABLE bvn_links (
    bvn          char(11) PRIMARY KEY CHECK (bvn ~ '^22[0-9]{9}$'),
    person_id    uuid NOT NULL REFERENCES persons(id),
    bank         text NOT NULL,
    verified     boolean NOT NULL DEFAULT false,
    linked_at    timestamptz NOT NULL DEFAULT now(),
    verified_at  timestamptz
);
CREATE INDEX bvn_links_person_idx ON bvn_links (person_id);

ALTER TABLE mismatch_queue
    ADD COLUMN bvn char(11),
    ADD COLUMN mismatch_kind text NOT NULL DEFAULT 'OTHER'
        CHECK (mismatch_kind IN ('NAME_SPELLING', 'NAME_ORDER', 'DOB', 'PHONE', 'OTHER')),
    ADD COLUMN resolution text CHECK (resolution IN ('NIMC_CORRECT', 'BVN_CORRECT', 'NEW_VALUE'));
CREATE UNIQUE INDEX mismatch_one_open ON mismatch_queue (nin, field_name) WHERE status = 'OPEN';

ALTER TABLE duplicate_candidates ADD COLUMN reason text;

ALTER TABLE accounts
    ADD COLUMN failed_logins smallint NOT NULL DEFAULT 0,
    ADD COLUMN locked_until timestamptz,
    ADD COLUMN last_login_at timestamptz;
