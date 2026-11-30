-- cis_node_<name>: one per ledger node (fed, lagos, osun, fct).
-- Each node keeps a full copy of the ledger and checks every block before storing it.

-- The ledger stores fingerprints (hashes) only. No personal data is ever written here.
CREATE TABLE ledger_blocks (
    height        bigint PRIMARY KEY CHECK (height >= 0),
    prev_hash     char(64) NOT NULL,
    block_hash    char(64) NOT NULL UNIQUE,
    origin_node   text NOT NULL CHECK (origin_node IN ('fed', 'lagos', 'osun', 'fct')),
    entry_type    text NOT NULL,
    subject_ref   char(64),
    payload_hash  char(64) NOT NULL,
    created_at    text NOT NULL,
    signature     text NOT NULL,
    stored_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX ledger_subject_idx ON ledger_blocks (subject_ref) WHERE subject_ref IS NOT NULL;
CREATE TRIGGER ledger_append_only BEFORE UPDATE OR DELETE ON ledger_blocks
    FOR EACH ROW EXECUTE FUNCTION cis_append_only();
CREATE TRIGGER ledger_no_truncate BEFORE TRUNCATE ON ledger_blocks
    FOR EACH STATEMENT EXECUTE FUNCTION cis_append_only();

-- Offline enrolment: packets captured by kits, encrypted, waiting to be processed (step 2).
CREATE TABLE enrolment_packets (
    id               uuid PRIMARY KEY,
    kit_id           text NOT NULL,
    captured_at      timestamptz NOT NULL,
    received_at      timestamptz NOT NULL DEFAULT now(),
    payload_enc      bytea NOT NULL,
    payload_hash     char(64) NOT NULL,
    status           text NOT NULL DEFAULT 'RECEIVED'
                     CHECK (status IN ('RECEIVED', 'PROCESSING', 'ACCEPTED', 'REJECTED', 'DUPLICATE')),
    provisional_nin  char(11),
    notes            text
);
CREATE INDEX enrolment_packets_status_idx ON enrolment_packets (status, received_at);
