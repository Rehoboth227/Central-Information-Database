-- Step 4: who recorded each encounter, and whether it was entered under emergency access.
ALTER TABLE encounters ADD COLUMN recorded_by text NOT NULL DEFAULT 'unknown';
ALTER TABLE encounters ADD COLUMN emergency boolean NOT NULL DEFAULT false;
