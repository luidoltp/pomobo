# Pomobo

<p align="center">
  <img src="public/images/pomobo-logo.png" alt="Pomobo" width="420">
</p>

Pomobo is a self-hosted, mobile-first open-source web application for managing
virtual pocket money accounts for families. The first public stable release is
`1.0.0`, licensed under the [MIT License](LICENSE).

## What Pomobo offers

- Administrators manage users, accounts, per-account read/write permissions,
  API tokens, themes, automatic bookings, backups, and the audit log.
- Every deposit and expense is stored in a cent-precise transaction journal.
  Writer corrections remain revision-based; transaction locks protect older
  entries, while audited administrator direct edit/delete actions are available
  for exceptional corrections.
- A permission-filtered **Recent transactions** view combines activity across
  readable accounts. Automatic bookings support deterministic catch-up after
  downtime.
- SQLite is the zero-configuration default. MariaDB/MySQL is supported for
  installations that prefer a separate database server.
- The installable PWA works in German and English, with a documented path for
  additional translations. Pomobo does not pretend that writes succeeded while
  offline.

## Installation

For a standard server layout, extract `pomobo-VERSION.zip` outside the public
webroot, point the domain document root to its `public/` directory, and open the
Pomobo URL to run the browser installer. Production needs PHP 8.5, HTTPS, the
documented PHP extensions, and either SQLite or MariaDB/MySQL. Release packages
already contain production Composer dependencies and built browser assets; Node.js
is not required in production.

## Shared-hosting installation

The primary production path needs only PHP 8.5, HTTPS, and FTP access:

1. Download the verified `pomobo-VERSION-shared-root.zip` release artifact.
2. Extract it locally and upload all contents to the Apache document root.
3. Open the Pomobo URL.
4. Complete the system, configuration, database, and administrator steps.
5. Add the exact scheduler command shown by the installer to the hosting control
   panel.

No SSH, Composer, npm, Node.js, Artisan command, manual application key, manual
SQLite file, or manual migration is needed. The shared-root layout requires
Apache 2.4 with `mod_rewrite` and honored `.htaccess` rules so the internal
`_pomobo/` directory cannot be reached over HTTP.

When the hosting provider can point the document root at `public/`, use the
standard `pomobo-VERSION.zip` layout instead. See the
[production guide](docs/PRODUCTION.md) and [release artifact guide](docs/RELEASES.md).

## Development quick start

Only Git, Docker, and Docker Compose are required on the development host.

```sh
docker compose up -d --build
docker compose exec app composer verify
```

Open <http://localhost:8000>.

## Tooling

- PHP 8.5 and Laravel 13
- SQLite with foreign keys, WAL, and a busy timeout
- MariaDB compatibility testing
- PHPUnit, parallel PHP lint, Pint, and Larastan
- Blade, Vite, and Playwright
- OpenAPI 3.1
- MIT license

Node.js is used only in tool containers for development, asset compilation, and browser tests. It is not needed by the production runtime.

API tokens are created by an administrator, scoped per account, and shown once.
The API exposes accounts, journals, and effective `balance`, `income`, and
positive-magnitude `expense` totals in integer cents. It can be used from Home
Assistant through ordinary authenticated REST requests. Example:

```sh
curl -H "Authorization: Bearer TOKEN" http://localhost:8000/api/v1/accounts
curl -X POST -H "Authorization: Bearer TOKEN" -H "Content-Type: application/json" \
  -H "Idempotency-Key: allowance-2026-08" \
  -d '{"type":"deposit","amount_minor":1250,"note":"allowance"}' \
  http://localhost:8000/api/v1/accounts/1/transactions
```

See [development instructions](docs/DEVELOPMENT.md), [architecture](docs/ARCHITECTURE.md),
[product specification](docs/SPECIFICATION.md), [production deployment](docs/PRODUCTION.md),
[release artifacts](docs/RELEASES.md), [updates](docs/UPDATING.md),
[backup and restore](docs/BACKUP.md), [translation guide](docs/TRANSLATING.md),
the [security policy](SECURITY.md), [contribution guide](CONTRIBUTING.md), and the
[OpenAPI contract](docs/openapi.yaml).

## Highlights

- Three safe triggers for automatic bookings: Artisan scheduler, secret Web-Cron URL, and a low-cost opportunistic request trigger.
- Administrator-managed color profiles with an immutable accessible Blue fallback and immediate per-user selection.
- Personal account ordering with drag-and-drop plus accessible up/down controls.
- Cent-precise UI money formatting such as `€ 50,00` and `-€ 2,99`, without changing the integer-cent API.
- Compact, fully clickable account cards with permission-aware booking shortcuts, plus responsive journal navigation and filtering.
- Traceable writer revisions; audited administrator expert actions can replace the basis or directly soft-delete a transaction while preserving its audit trail.
- Optional per-account transaction deadlines with persistent automatic locks and audited administrator lock/unlock overrides.
- A permission-filtered, paginated recent-transaction activity stream across all readable accounts.
- Effective API statistics for balance, income, and positive-magnitude expense in integer cents.
- Admin downloads for consistent SQLite or portable MariaDB backups and guarded reset workflows.
- Installable PWA metadata and namespaced pomobo-assets icons generated locally from the official project artwork.

## Screenshots

| Desktop dashboard | Mobile dashboard |
| --- | --- |
| ![Pomobo desktop dashboard](docs/screenshots/dashboard-desktop.png) | ![Pomobo mobile dashboard](docs/screenshots/dashboard-mobile.png) |

| Account journal | New booking |
| --- | --- |
| ![Pomobo account journal](docs/screenshots/account-journal.png) | ![Pomobo new booking form](docs/screenshots/new-booking.png) |

| Mobile account | Mobile new booking |
| --- | --- |
| ![Pomobo mobile account](docs/screenshots/account-mobile.png) | ![Pomobo mobile new booking form](docs/screenshots/new-booking-mobile.png) |

| Automatic bookings | Theme selection |
| --- | --- |
| ![Pomobo automatic bookings](docs/screenshots/automatic-bookings.png) | ![Pomobo theme selection](docs/screenshots/theme-selection.png) |

| Managed color profiles |
| --- |
| ![Pomobo color profile management](docs/screenshots/color-profile-management.png) |

## Local demo data

Demo data are never enabled by a production release. In a local or testing environment they can be created explicitly:

```sh
docker compose exec app php artisan migrate:fresh --force
docker compose exec \
  -e POMOBO_DEMO_ADMIN_PASSWORD="$POMOBO_DEMO_ADMIN_PASSWORD" \
  -e POMOBO_DEMO_WRITER_PASSWORD="$POMOBO_DEMO_WRITER_PASSWORD" \
  -e POMOBO_DEMO_READER_PASSWORD="$POMOBO_DEMO_READER_PASSWORD" \
  app php artisan db:seed --class=Database\\Seeders\\DemoSeeder --force
```

Set the three password variables only in the local shell. The demo provides an administrator, the neutral users John and Jane, multiple permission variants and accounts, positive and negative balances, automatic/corrected/deleted transactions, explicit effective lock states, an unlocked `Direct delete test` entry, and activity on each of the latest 30 calendar days. Shared activities and the recent-transaction stream contain enough entries to exercise pagination and native Back navigation. The dates remain relative to the seeding time, while automated tests freeze the clock. The local passwords are deliberately not stored in tracked files.

## AI-assisted development

Pomobo was developed to a significant extent with the support of generative AI. The application itself contains no AI functionality and makes no AI-based decisions. Automated tests and reviews reduce errors, but do not replace an operator's own assessment before production use.

This voluntary notice documents the development process; it is not a claim of legal certification or “EU AI Act compliance”.

## Languages and updates

The installer starts with a language choice and defaults to English for a new installation. English is also the technical fallback. German and English cover the installer, public pages, validation, administration, and per-user preferences. Explicitly stored installation and user locales are preserved by updates. See the [translation guide](docs/TRANSLATING.md) for adding another locale.

Pomobo `1.0.0` includes the integrated web updater. For future releases,
browser-managed shared-root installations expose **Administration → Settings →
Update** as the preferred path for newer trusted shared-root packages. Create and
download a backup before updating. The updater preserves installation configuration,
users, accounts, permissions, API tokens, automatic bookings, transactions,
revisions, audit records, settings, themes, personal account ordering, and the
database. A manual FTP/SFTP or hosting-file-manager path remains documented as a
fallback in [the update guide](docs/UPDATING.md).

Older prerelease or private test installations may instead start with a clean
`1.0.0` installation when their data does not need to be retained. No special
prerelease-to-`1.0.0` migration is required.
