-- Applied to every database before its own schema.

-- Blocks UPDATE, DELETE and TRUNCATE on append-only tables (ledger, access logs).
-- The application roles are also never granted UPDATE or DELETE on these tables;
-- the trigger is a second lock against mistakes by administrators.
CREATE OR REPLACE FUNCTION cis_append_only() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Table % is append-only: % is not allowed', TG_TABLE_NAME, TG_OP;
END;
$$;

CREATE OR REPLACE FUNCTION cis_touch_updated_at() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    NEW.updated_at := now();
    RETURN NEW;
END;
$$;
