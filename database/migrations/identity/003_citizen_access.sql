-- Step 3: citizen sign-in, second factors, consents, ID credentials, SMS and USSD.

-- Citizens have no password: they sign in with NIN + SMS code, then a passkey or authenticator app.
ALTER TABLE accounts ALTER COLUMN password_hash DROP NOT NULL;
ALTER TABLE accounts ADD CONSTRAINT accounts_officer_password CHECK (role = 'CITIZEN' OR password_hash IS NOT NULL);
CREATE UNIQUE INDEX accounts_one_citizen_per_person ON accounts (person_id) WHERE role = 'CITIZEN';

-- Passkeys (FIDO2 / WebAuthn).
CREATE TABLE passkeys (
    id             bigserial PRIMARY KEY,
    account_id     uuid NOT NULL REFERENCES accounts(id),
    credential_id  bytea NOT NULL UNIQUE,
    public_key_pem text NOT NULL,
    sign_count     bigint NOT NULL DEFAULT 0,
    label          text NOT NULL,
    created_at     timestamptz NOT NULL DEFAULT now(),
    last_used_at   timestamptz,
    revoked_at     timestamptz
);
CREATE INDEX passkeys_account_idx ON passkeys (account_id) WHERE revoked_at IS NULL;

-- Authenticator-app secrets (RFC 6238), encrypted at rest.
CREATE TABLE totp_secrets (
    account_id    uuid PRIMARY KEY REFERENCES accounts(id),
    secret_enc    bytea NOT NULL,
    confirmed_at  timestamptz,
    last_step     bigint NOT NULL DEFAULT 0
);

-- One-time codes sent by SMS. Only a hash of the code is stored.
CREATE TABLE otp_challenges (
    id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    person_id   uuid NOT NULL REFERENCES persons(id),
    purpose     text NOT NULL CHECK (purpose IN ('CITIZEN_SIGN_IN', 'USSD_NIN')),
    code_hash   char(64) NOT NULL,
    expires_at  timestamptz NOT NULL,
    attempts    smallint NOT NULL DEFAULT 0,
    used_at     timestamptz,
    created_at  timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX otp_person_recent_idx ON otp_challenges (person_id, created_at DESC);

-- Pilot SMS gateway: messages are written here instead of being sent to a phone network.
CREATE TABLE sms_outbox (
    id          bigserial PRIMARY KEY,
    phone       text NOT NULL,
    body        text NOT NULL,
    created_at  timestamptz NOT NULL DEFAULT now()
);

-- What the person allows. Absent row = not granted.
CREATE TABLE consents (
    person_id   uuid NOT NULL REFERENCES persons(id),
    scope       text NOT NULL CHECK (scope IN ('BANK_VERIFICATION', 'HEALTH_RECORD_SHARING', 'TELECOM_VERIFICATION')),
    granted     boolean NOT NULL,
    updated_at  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (person_id, scope)
);

-- Signed digital ID cards issued. Only the id and dates are kept, not the token.
CREATE TABLE id_credentials (
    jti         uuid PRIMARY KEY,
    person_id   uuid NOT NULL REFERENCES persons(id),
    issued_at   timestamptz NOT NULL DEFAULT now(),
    expires_at  timestamptz NOT NULL,
    revoked_at  timestamptz,
    reason      text
);
CREATE INDEX id_credentials_person_idx ON id_credentials (person_id);

ALTER TABLE access_log DROP CONSTRAINT access_log_domain_check;
ALTER TABLE access_log ADD CONSTRAINT access_log_domain_check
    CHECK (domain IN ('IDENTITY', 'HEALTH', 'TAX', 'EDUCATION', 'PRODUCTS', 'VERIFICATION'));
