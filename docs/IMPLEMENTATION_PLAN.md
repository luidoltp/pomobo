# Pomobo implementation plan

The supplied product specification in `docs/SPECIFICATION.md` is the source of truth.
Every phase is verified on SQLite and MariaDB and committed independently.

## Foundation

- [x] Laravel 13 / PHP 8.5 Docker runtime
- [x] SQLite safety pragmas and MariaDB compatibility target
- [x] Composer quality gate, Vite build, and desktop/mobile Playwright harness
- [x] Baseline documentation and OpenAPI skeleton

## Phase A: authentication and users

- [x] Custom username/password login and logout
- [x] Rotating, hashed persistent-device tokens
- [x] User administration, password changes, and device revocation
- [x] Security headers, login throttling, and audit trail
- [x] German, accessible, mobile-first Blade screens

## Phase B: accounts and permissions

- [x] Accounts, memberships, balances, and authorization policies
- [x] Account overview and account management

## Phase C: transactions and audit

- [x] Immutable deposits, withdrawals, reversals, and deletion records
- [x] Transaction history, filtering, pagination, and balance invariants

## Phase D: recurring entries

- [x] Daily, weekly, and monthly schedules
- [x] Catch-up processing, idempotency, failure isolation, and scheduler integration

## Phase E: API and idempotency

- [x] Hashed bearer tokens and per-account scopes
- [x] Versioned REST resources, rate limiting, idempotency, and OpenAPI contract

## Phase F: settings, CSV, PWA, localization, and completion

- [x] Settings and retention
- [x] Streaming CSV export, manifest, service worker, and offline shell
- [x] German UI, accessibility, responsive E2E paths, and production review

## Completion verification

- [x] Deterministic browser-driven family journey on desktop and mobile Chromium
- [x] Isolated empty E2E database and explicit recurring due date
- [x] API read/write token flow and unauthorized direct-access check
- [x] SQLite unique-constraint and transaction coverage
- [x] IPC-synchronized API idempotency and recurring-runner races on MariaDB
