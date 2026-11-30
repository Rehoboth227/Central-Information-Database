-- Step 4: who entered each order, and how redress requests relate to decisions.
ALTER TABLE court_orders ADD COLUMN created_by text NOT NULL DEFAULT 'court-registry';
ALTER TABLE court_orders ADD COLUMN revoked_by text;
ALTER TABLE flags ADD COLUMN created_by_agency_account uuid;
ALTER TABLE redress_requests ADD COLUMN decision_note text;
-- An order covers one person for one purpose; one reference cannot be reused for another person.
CREATE INDEX court_orders_active_idx ON court_orders (subject_nin, issued_for_agency, scope) WHERE revoked_at IS NULL;
