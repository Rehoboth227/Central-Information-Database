-- cis_security: run for the security agencies (NPF, DSS, NIS, FRSC, EFCC).
-- Every lookup and every flag must cite a court order recorded here.

CREATE TABLE court_orders (
    reference          text PRIMARY KEY,
    court              text NOT NULL,
    judge              text NOT NULL,
    subject_nin        char(11) NOT NULL,
    issued_for_agency  text NOT NULL,
    scope              text NOT NULL CHECK (scope IN ('LOOKUP', 'TRAVEL_BAN', 'WATCHLIST', 'MISSING_PERSON')),
    issued_on          date NOT NULL,
    expires_on         date NOT NULL,
    revoked_at         timestamptz,
    created_at         timestamptz NOT NULL DEFAULT now(),
    CHECK (expires_on > issued_on)
);
CREATE INDEX court_orders_subject_idx ON court_orders (subject_nin);

-- Watchlist and travel flags. Never visible to the person flagged.
CREATE TABLE flags (
    id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    nin              char(11) NOT NULL,
    flag_type        text NOT NULL CHECK (flag_type IN ('TRAVEL_BAN', 'WATCHLIST', 'MISSING_PERSON')),
    agency           text NOT NULL,
    court_reference  text NOT NULL REFERENCES court_orders(reference),
    reason           text NOT NULL,
    created_by       text NOT NULL,
    created_at       timestamptz NOT NULL DEFAULT now(),
    review_on        date NOT NULL,
    expires_on       date NOT NULL,
    removed_at       timestamptz,
    removed_by       text,
    removal_reason   text,
    CHECK (review_on <= expires_on),
    CHECK ((removed_at IS NULL) = (removed_by IS NULL))
);
CREATE INDEX flags_active_idx ON flags (nin) WHERE removed_at IS NULL;

-- Security lookups. Hidden from the citizen's access log; reviewable by the court.
CREATE TABLE sealed_access_log (
    id               bigserial PRIMARY KEY,
    at               timestamptz NOT NULL DEFAULT now(),
    officer_account  uuid NOT NULL,
    agency           text NOT NULL,
    subject_nin      char(11) NOT NULL,
    court_reference  text NOT NULL REFERENCES court_orders(reference),
    purpose          text NOT NULL,
    ledger_height    bigint
);
CREATE INDEX sealed_access_log_subject_idx ON sealed_access_log (subject_nin, at DESC);
CREATE TRIGGER sealed_access_log_append_only BEFORE UPDATE OR DELETE ON sealed_access_log
    FOR EACH ROW EXECUTE FUNCTION cis_append_only();

-- Requests to lift a flag once a case is resolved, with Justice Department proof.
CREATE TABLE redress_requests (
    id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    nin                char(11) NOT NULL,
    submitted_at       timestamptz NOT NULL DEFAULT now(),
    statement          text NOT NULL,
    justice_reference  text,
    status             text NOT NULL DEFAULT 'SUBMITTED' CHECK (status IN ('SUBMITTED', 'UNDER_REVIEW', 'GRANTED', 'REFUSED')),
    decided_at         timestamptz,
    decided_by         text
);
