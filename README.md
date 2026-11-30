# Nigeria Unified Identity Platform — Pilot

A federated national identity platform, presented as an upgrade of the NIN. Each agency keeps
its own database; a small identity core links them; every change and every lookup is fingerprinted
on a signed, replicated ledger. The pilot covers **Lagos, Osun and the FCT** with synthetic data.

> All people in this repository's data are fictitious. No real NIN or BVN data is used.

Design brief (research, decisions, standards, rollout): see `docs/architecture.md`.

## Status

| Step | Scope | State |
|---|---|---|
| 1 | Foundation: databases, roles, ledger, synthetic population, status page | Done |
| 2 | Identity: offline enrolment, NIN/BVN import, mismatch queue, duplicate detection | Done |
| 3 | Citizen portal, access log, signed QR ID, offline verification, strong sign-in, USSD | Done |
| 4 | Doctor emergency view, court-referenced security lookups, travel flags | Done |
| 5 | Anonymised statistics, Hausa / Yoruba / Igbo / Pidgin translations | Done |

## Stack

HTML, CSS and plain JavaScript · PHP 8.3 (no framework) · PostgreSQL 16 · libsodium (Ed25519, XChaCha20-Poly1305).
No Composer packages are needed.

## Quick start

Requirements: PHP 8.3 with `pdo_pgsql` and `sodium`, PostgreSQL 16.

```bash
cp .env.example .env
```

Edit `.env`: set the admin password, change every `CIS_DB_PASSWORD_*`, and fill the two secrets
(each one from `php bin/keys.php secret`):

```bash
php bin/keys.php secret
```

Then create the databases, keys, ledger and synthetic population:

```bash
php bin/setup.php
```

```bash
php bin/keys.php init
```

```bash
php bin/ledger.php genesis
```

```bash
php bin/generate.php
```

Import the extracts, reconcile BVN records, find duplicates and score the result:

```bash
php bin/import.php
```

```bash
php bin/dedupe.php
```

```bash
php bin/score.php
```

Publish the anonymous statistics (run it on a schedule, for example nightly):

```bash
php bin/stats.php
```

Create demo registrar accounts (passwords are written to `storage/demo-accounts.txt`):

```bash
php bin/accounts.php demo
```

Run the tests and start the site at http://localhost:8080 (use `localhost`, not `127.0.0.1`:
browsers refuse passkeys on IP addresses):

```bash
php tests/run.php
```

```bash
php -S localhost:8080 -t public public/index.php
```

Browser end-to-end tests (Node.js with Playwright) are in `tests/browser/`; each file says how to run it.

## Layout

```
bin/            command-line tools (setup, keys, ledger, generate, import, dedupe, score, accounts)
database/schema one SQL file per agency database, plus node.sql for ledger nodes
lang/           interface text; en.json is the base, other languages fall back to it
public/         web root: index.php front controller, CSS, JS
src/Core        configuration, database registry, canonical JSON, encryption, translations
src/Ledger      signed hash-chain ledger: blocks, node keys, replication, verification
src/Seed        synthetic population generator (Lagos, Osun, FCT)
src/Views       page templates
storage/        keys, generated data and logs (never committed)
src/Identity    import, BVN reconciliation, duplicate detection, registrar decisions
src/Enrolment   sealed packets and their processing into NINs
src/Web         router, sessions, sign-in, controllers
public/kit      offline enrolment kit (HTML, JS, service worker)
tests/          dependency-free test runner and tests; tests/browser has the Playwright end-to-end test
```

## Databases

| Database | Run by | Holds |
|---|---|---|
| `cis_identity` | NIMC | Identity core, addresses, provenance, births and deaths, encrypted religion and income, access log, import queues |
| `cis_health` | Health sector | Blood group, genotype, allergies, encounters (HL7 FHIR) |
| `cis_security` | NPF, DSS, NIS, FRSC, EFCC | Court orders, flags, sealed access log, redress requests |
| `cis_stats` | NPC / planning | Anonymous totals only; totals under 10 people are refused by the database |
| `cis_node_fed`, `cis_node_lagos`, `cis_node_osun`, `cis_node_fct` | Each node | Full ledger copy; offline enrolment packets |

Each database has its own login role. Roles can read, insert and update. They cannot delete
anything, and cannot update append-only tables (ledger, access logs, provenance, encounters).

## Ledger

- Stores **hashes only**: the fingerprint of each event, never personal data.
- People are referenced by an HMAC of their NIN, so entries cannot be linked to a person without the secret pepper.
- The federal node orders blocks; the node where an event happened signs it (Ed25519).
- Every territory node checks the hash link and signature before storing a block.
- A node that was offline catches up with `php bin/ledger.php sync`.
- `php bin/ledger.php verify` re-checks every block on every node and tells tampering apart from lag.

In the pilot all node keys sit in `storage/keys` on one machine. In production each node's key
stays in that node's own hardware security module, and the hash chain can be replaced by
Hyperledger Fabric without changing the code that calls `Ledger::append()`.

## Step 2: identity

**Import.** `bin/import.php` loads each territory's NIMC, health and sensitive-attribute files and
reconciles BVN records. Each file is one batch: loaded in a single transaction, fingerprinted with
a Merkle root of its record hashes, and anchored on the ledger. Any single record can later be proven
to belong to its batch. A file that was already imported is refused. Religion and income are
encrypted per person before they reach the database.

**Mismatches.** Each BVN record is compared with the NIMC record for the same NIN. Matches are linked
and verified; differences go to the mismatch queue, classified as name spelling, name order, date of
birth or phone. A registrar must record which value is right and what evidence they checked.
The decision updates the record, its provenance and its hash, and is written to the ledger.

**Duplicates.** `bin/dedupe.php` looks for one person registered under two NINs:
fingerprint matches (through a `BiometricMatcher` interface; the pilot simulates the ABIS) and
look-alike names with the same birth date (for people without usable fingerprints).
Nothing is merged automatically. A registrar confirms or dismisses each case; a merge retires one
record, which keeps its NIN reserved and points to the record that was kept.

**Results on the synthetic data** (`bin/score.php`):

| Check | Planted | Flagged | Caught |
|---|---|---|---|
| BVN mismatches | 272 | 272 | 272, all classified correctly |
| Duplicates by fingerprint | 110 | 110 | 110 |
| Duplicates by name and birth date alone | 110 | – | 110 (if no fingerprints existed) |

Fingerprint matching is exact here because the pilot's templates are references, not real prints;
a real ABIS will produce scores and some borderline cases. The look-alike check also flags a few
young children who share a name and birthday with another child; that is what registrar review is for.

**Offline enrolment kit** (`/kit/`). A page that keeps working with no network (service worker).
Each record is sealed in the browser the moment it is saved: ECDH P-256 with the territory node's
public key, HKDF-SHA256, AES-256-GCM, with the packet id, kit id, node and capture time bound to the
ciphertext. Only sealed packets are stored on the device, so a lost laptop reveals nothing. The
person gets a slip with a reference. When the network returns and an officer is signed in, packets
upload; processing then issues a NIN, refuses a second NIN when fingerprints are already on file, or
issues a provisional NIN and opens a review case when the person looks like an existing record.
Web Crypto needs HTTPS (or localhost).

**Registrar screens** (`/registrar`). Sign-in with lockout after 5 failures, 15-minute idle sign-out,
CSRF tokens on every form. Registrars see only their own territory; federal registrars see all.
Every record a registrar opens is written to that person's access log.

## Step 3: citizens, sign-in, digital ID

**Sign-in levels** (NIST SP 800-63):

| Level | Who | How | Allows |
|---|---|---|---|
| 1 | Citizen | NIN + date of birth + 6-digit SMS code | Record status; adding a stronger factor |
| 2 | Citizen | SMS code + passkey or authenticator app | Full record, access log, consents, digital ID |
| 3 | Officer | Password + passkey or authenticator app | Registrar and agency screens |

Officers cannot get past the second-factor setup on first sign-in. Passkeys (WebAuthn, ES256, user
verification required) and authenticator codes (RFC 6238, single use) are verified in plain PHP,
including a CBOR decoder for the authenticator's data. SMS codes expire after 5 minutes, allow 5
attempts and 3 requests per 15 minutes; only a keyed hash is stored. Adding a factor sends an SMS to
the registered phone and is written to the ledger, so a SIM-swap attacker cannot add one silently.
In production the first strong factor should be added at an enrolment centre or with a one-time
activation code printed on the slip.

**Citizen portal** (`/me`). The person's full identity record, linked BVN and health summary
(fetched from the health database like any other agency would), whether optional answers were given
(never the answers), and **every access to their record**: who, when and why. Security-agency
lookups under a court order go to the sealed log instead and are not shown. Consents for bank,
hospital and mobile-network verification can be granted or withdrawn; every change goes on the ledger.

**Digital ID card** (`/me/id`). A W3C Verifiable Credential in compact JWT form, signed ES256 by
the issuer key, shown as a QR code and printable. A new card cancels earlier ones; merging a record
cancels the retired record's cards.

**Verifier** (`/verify/`). For banks, hospitals and officers. Works offline after one visit: it
scans the QR code with the camera (or takes pasted text), checks the signature on the device with
Web Crypto, and when online also checks that the card has not been cancelled. That online check
sends only the card's id, and the person sees it in their access log.

**Basic phones.** A USSD service (`POST /api/ussd`, the usual aggregator format) lets anyone check
an enrolment by its slip reference, get their NIN by SMS, or get a summary of who viewed their
record. Answers about a person only ever go by SMS to the phone on the record, and the menu gives
the same reply whether or not a record matched. `/ussd/` simulates a phone; `/dev/sms` shows the
messages the pilot would send (development mode only). The pilot uses the fictional code `*000*1#`.

**Status page** moved to `/admin/status`, for administrators only.

## Step 4: health, security agencies, borders and the court

`php bin/accounts.php demo` also creates `doctor.lagos`, `doctor.osun`, `officer.npf`, `officer.nis`,
`border.lagos` and `judge.fct`. All officers sign in with password + second factor.

**Doctors** (`/health`). A clinician opens a record by NIN or by the patient's digital ID, and must
say why; the patient reads that reason in their access log. Access lasts 30 minutes.

| Mode | Sees |
|---|---|
| Routine | Blood group, genotype, allergies, conditions, family to call; own facility's visits; other facilities' visits only if the patient allows hospital sharing |
| Emergency (break-glass) | Everything above plus all past visits. Needs a reason of 10+ characters, texts the patient and is written to the ledger |

Visits are stored as HL7 FHIR R4 `Encounter` resources, fingerprinted on the ledger. A new allergy
is added straight to the emergency details.

**Court** (`/court`). Judges issue orders that name one person, one agency (NPF, DSS, NIS, FRSC,
EFCC) and one purpose (lookup, travel ban, watchlist, missing person), for at most a year. The court
sees every order, how often it was used, the sealed log, the flags in force (with overdue reviews)
and requests to lift restrictions. Revoking an order switches off its flags at once.

**Security officers** (`/security`). A lookup needs an order for that person, for the officer's
agency, for lookups, in force today; anything else is refused with the reason. Lookups go to the
sealed log, never to the person's access log. Flags need an order of the matching kind, a review
date and an end date no later than the order's. Only the agency that set a flag can remove it.

**Border desk** (`/border`). Shows only *Clear* or *Refer to officer*. The traveller sees
"Border check" in their access log whatever the result, so the log never reveals a flag; a match is
also written to the sealed log for the agency and the court.

**Redress** (`/me/redress`). A citizen who was stopped after their case was resolved can ask the
court to lift restrictions, with a Justice Department reference. They never see the flags. If the
court grants it, every flag in force on them is lifted.

Database rules back this up: a flag or sealed-log entry cannot be stored without an existing court
order, and the sealed log cannot be changed or deleted.

## Step 5: national statistics and languages

**Statistics** (`/stats`, public). `bin/stats.php` counts people from the identity and health
databases and writes only totals to the statistics database: by territory and LGA, sex, age
(a population pyramid), religion (only people who agreed to be counted), income, genotype, blood
group, and the share of adults with a verified bank link. It is the only place where religion and
income are decrypted, and only to be counted. Each published snapshot is fingerprinted on the ledger.

The small-group rule (`src/Stats/Suppression.php`): every total under 10 is merged into a
"small groups combined" figure; if that figure would itself be under 10, or would hold one hidden
group that could be worked out by subtraction, the next smallest group joins it. The statistics
database refuses to store any total under 10. At LGA level only two age groups are published, so
small LGAs do not lose more figures than necessary.

The data can be downloaded as SDMX-CSV (`/stats/data.csv`), the format statistics offices exchange.

**Languages.** Citizen pages, sign-in messages, SMS and USSD menus are in English, Hausa, Yoruba,
Igbo and Nigerian Pidgin (`lang/*.json`). The language is chosen with the bar at the top of each
citizen page (remembered in a cookie), or from the browser's language; USSD has option 9.
Officer screens stay in English.

> The Hausa, Yoruba, Igbo and Pidgin texts are **drafts written with AI assistance**. Each file says
> so in its `_meta` block. They must be reviewed and corrected by native speakers (ideally with the
> National Language Centre or the language departments of Nigerian universities) before public use.

SMS and USSD go to basic phones, which show only the GSM-7 alphabet. Those texts are written with
plain letters, and the gateway also converts any accented letters in names (ọ→o, ẹ→e, ṣ→s, ɓ→b,
ƙ→k, ₦→N) so a message never switches to Unicode, which would halve its length. Tests check every
language: same keys as English, same placeholders, nothing missing, and every USSD screen and SMS
within GSM-7 and the length limits.

## Synthetic data

`php bin/generate.php` writes NIMC, BVN, health and sensitive-attribute extracts to
`storage/synthetic/`, about 5,000 people per territory in households, with deliberate problems:
about 5% of BVN records disagree with NIMC, and about 1.5% of adults are registered twice (sometimes in another territory).
`ground_truth.csv` lists every injected problem so step 2 can be scored. The same seed always
gives the same people; the dataset's fingerprint is recorded on the ledger.
