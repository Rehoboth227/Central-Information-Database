# Architecture and design decisions

The full research and design brief, with diagrams, lives in the shared document
"Nigeria Unified Identity Platform — Research & Design Brief". This file records the decisions
the code depends on.

## Principles

1. **Federated, not central.** Each agency keeps its own database. Nothing reads another agency's data directly.
2. **Upgrade of NIN.** Existing NINs are kept; nobody re-registers. NIMC and BVN data are imported and reconciled.
3. **Minimal identity core.** Only what identifies a person: NIN, names, birth details, sex, parents, address, photo and biometric references.
4. **Every access is logged.** Citizens see who accessed their data, except security lookups, which go to a sealed log reviewed by a court.
5. **Court oversight.** Every security lookup and every watchlist or travel flag must cite a court order; flags carry review and expiry dates.
6. **Privacy by design.** Religion is optional and only counted if the person agrees; religion and income are encrypted and only ever published as totals of 10 or more.
7. **Offline first.** Enrolment works without a network and syncs later; IDs are verifiable offline by signature.
8. **Tamper evidence.** Every change is fingerprinted on a signed ledger replicated to every node.
9. **Local hosting.** Government data centres in Nigeria only.
10. **Global standards.** ISO/IEC 27001, NIST SP 800-63, OpenID Connect, FIDO2, W3C Verifiable Credentials, ICAO 9303, ISO/IEC 19794/39794, HL7 FHIR, GS1, SDMX, WCAG 2.2 AA, Nigeria Data Protection Act 2023.

## Rollout

1. Identity (NIMC, NPC, CBN/NIBSS, NCC) — pilot in Lagos, Osun and FCT
2. Health (NHIA, hospitals)
3. Security (NPF, DSS, NIS, FRSC, EFCC)
4. Products (NAFDAC, CAC)
5. Tax (FIRS, state revenue services)
6. Education (JAMB, WAEC, NUC, schools)

Gate after phase 1: Ministry of Interior sign-off, data protection impact assessment filed, court protocol agreed.

## What the pilot simulates

- Fingerprint matching: biometric references stand in for templates from a real ABIS.
- USSD and SMS: an on-screen phone simulator (step 3).
- Courts and the Justice Department: test accounts with those roles.
- Hyperledger Fabric: a signed hash chain in PostgreSQL with the same interface.
