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
| 2 | Identity: offline enrolment, NIN/BVN import, mismatch queue, duplicate detection | Next |
| 3 | Citizen portal, access log, signed QR ID, offline verification | Planned |
| 4 | Doctor emergency view, court-referenced security lookups, travel flags | Planned |
| 5 | Anonymised statistics, Hausa / Yoruba / Igbo / Pidgin translations | Planned |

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

Run the tests and open the status page at http://localhost:8080:

```bash
php tests/run.php
```

```bash
php -S localhost:8080 -t public public/index.php
```

## Layout

```
bin/            command-line tools (setup, keys, ledger, generate)
database/schema one SQL file per agency database, plus node.sql for ledger nodes
lang/           interface text; en.json is the base, other languages fall back to it
public/         web root: index.php front controller, CSS, JS
src/Core        configuration, database registry, canonical JSON, encryption, translations
src/Ledger      signed hash-chain ledger: blocks, node keys, replication, verification
src/Seed        synthetic population generator (Lagos, Osun, FCT)
src/Views       page templates
storage/        keys, generated data and logs (never committed)
tests/          dependency-free test runner and tests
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

## Synthetic data

`php bin/generate.php` writes NIMC, BVN, health and sensitive-attribute extracts to
`storage/synthetic/`, about 5,000 people per territory in households, with deliberate problems:
about 5% of BVN records disagree with NIMC, and about 1.5% of adults are registered twice (sometimes in another territory).
`ground_truth.csv` lists every injected problem so step 2 can be scored. The same seed always
gives the same people; the dataset's fingerprint is recorded on the ledger.
