-- Step 2: the reference printed on the enrolment slip, so a person can follow up.
ALTER TABLE enrolment_packets
    ADD COLUMN reference text,
    ADD COLUMN operator text,
    ADD COLUMN processed_at timestamptz;
CREATE UNIQUE INDEX enrolment_packets_reference_idx ON enrolment_packets (reference);
