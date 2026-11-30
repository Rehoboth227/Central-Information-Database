-- Step 4: border officers, and log domains for border checks and emergency health access.
ALTER TABLE accounts DROP CONSTRAINT accounts_role_check;
ALTER TABLE accounts ADD CONSTRAINT accounts_role_check
    CHECK (role IN ('CITIZEN', 'DOCTOR', 'SECURITY', 'BORDER', 'STATE_AGENT', 'COURT', 'REGISTRAR', 'ADMIN'));

ALTER TABLE access_log DROP CONSTRAINT access_log_domain_check;
ALTER TABLE access_log ADD CONSTRAINT access_log_domain_check
    CHECK (domain IN ('IDENTITY', 'HEALTH', 'HEALTH_EMERGENCY', 'TAX', 'EDUCATION', 'PRODUCTS', 'VERIFICATION', 'BORDER'));
