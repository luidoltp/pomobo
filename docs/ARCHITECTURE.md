# Pomobo architecture

## System context

Pomobo is a self-hosted Laravel 13 web application running on PHP 8.5. Blade renders the browser interface. A versioned REST API will be documented with OpenAPI 3.1 before endpoints are implemented.

SQLite is the primary database. MariaDB is a compatibility target and is exercised by the verification suite. The application talks to both through PDO and Laravel's database abstraction.

## Runtime topology

The development topology contains two always-on services:

- `app`: PHP 8.5 CLI development server, Composer, PDO SQLite, and PDO MySQL.
- `mariadb`: MariaDB 11.8 compatibility-test database.

Two profile-gated tool services are intentionally short-lived:

- `node`: Node.js/npm for Vite development and production asset builds.
- `e2e`: Playwright with browser binaries for end-to-end tests.

Production needs only a conventional PHP 8.5 web server, the PHP extensions listed in `Dockerfile`, Composer-installed dependencies, and prebuilt static assets. Node.js is not a production runtime dependency. The web server document root must be `/var/www/pomobo/public`.

## Application boundaries

Product code follows these boundaries:

1. HTTP routes, controllers, requests, and Blade views translate external input and output.
2. Application services coordinate use cases and transactions.
3. Domain objects express rules without depending on HTTP or a specific database engine.
4. Eloquent models and repositories persist data through Laravel's database abstraction.
5. Integrations remain behind explicit interfaces.

Authentication uses Laravel sessions for regular requests. Optional persistent-device
cookies contain a UUID plus a high-entropy secret; only the SHA-256 digest is stored.
The secret rotates whenever it restores a session and is revoked on logout, password
change, or account deactivation. Administrative authorization is enforced by middleware,
and security-relevant actions are written to append-only audit records without secrets.

## Database strategy

SQLite uses foreign keys, a 5-second busy timeout, WAL journal mode, and NORMAL synchronous mode. Tests use an in-memory SQLite database with a memory journal. Write use cases should perform validation before opening a transaction and keep the transaction short.

Schema migrations and queries must remain portable to MariaDB. Avoid engine-specific column definitions, raw SQL, and SQLite-only business rules unless an explicitly documented adapter isolates them.

The default MariaDB test credentials are local development values only. Production secrets belong in an uncommitted `.env` or the deployment platform's secret store.

## API and frontend

The versioned REST API contract is maintained in `docs/openapi.yaml`. Bearer tokens are stored only as hashes, carry per-account read/write grants, and are rate-limited per token. Account resources expose effective balance, income, and positive-magnitude expense as integer cents while retaining the original balance field for compatibility.

Blade is the default presentation layer. CSS is mobile-first. JavaScript should be progressive enhancement, with Vite used only during development and asset compilation.

## Quality gates

`composer verify` validates Composer metadata, checks PHP syntax and Pint style, runs Larastan at level 8, and executes the complete PHPUnit suite against both SQLite and MariaDB. Playwright is separate because it requires a running web service and browser image.
## Automatic-booking trigger architecture

All automatic bookings pass through `RecurringTransactionService::runDue()`. The scheduled Artisan command, protected `public/cron.php`, and terminable opportunistic HTTP middleware are only trigger adapters. Run rows and external transaction references have database uniqueness constraints, while MariaDB runners also lock the rule, so simultaneous triggers cannot create duplicate journal entries.

`cron.php` supports both normal and shared-root release layouts, rejects uninstalled or maintenance-mode applications without disclosure, defines an internal entry-point guard, and dispatches to a non-public Laravel route. Its per-installation key is 32 random bytes encoded URL-safely, encrypted in settings, compared in constant time, and rotatable without logging the plaintext.

The opportunistic trigger uses a local timestamp marker and non-blocking file lock. During the 60-second quiet period its fast path performs one file metadata lookup and no database query. Processing runs from terminable middleware after the response path and silently yields when another process owns the lock.

## Effective transaction state

Original transaction amount, note, timestamp, creator, and source remain immutable for normal writers. The transaction stores a single materialized effective amount/note plus a lock version. Writer corrections append ordered `transaction_revisions` and update effective state through compare-and-swap in one database transaction. A writer deletion is a revision whose effective amount is zero.

Balances, API responses, CSV exports, and the regular journal consume only effective state. Account statistics aggregate deposits and withdrawals separately from that same materialized state, so income minus expense always equals balance. Administrative direct editing atomically replaces both original and effective amount/note, clears the effective-deletion flag and revision count, deletes all related writer revision rows, and writes compact before/after metadata, reason, and the removed revision count to the central audit log. Existing audit rows are never deleted, so audit history survives while the normal transaction detail presents the new state as its basis.

Administrative direct deletion is a separate confirmed action with a required reason. It atomically locks the active row, sets the existing Eloquent soft-delete tombstone, and writes one `transaction.direct_deleted` audit record containing the complete relevant snapshot. It creates no writer revision and does not delete existing revision or audit rows. Eloquent's global soft-delete scope and explicit `deleted_at` filters in the recent-activity union remove the transaction from normal web/API/CSV reads and all effective aggregates; implicit route binding returns 404 afterwards. Locking the active row makes a repeated request a no-op at routing/service boundaries without duplicate audit. Recurring rules remain independent from their generated transaction rows.

Each account may define a nullable automatic-lock period in days. `TransactionLockService` measures it from immutable transaction creation time, persists due locks atomically, and is checked inside writer correction/deletion transactions even if no scheduler ran. Automatic, administrator-locked, and persistent administrator-unlocked-override states are locale-neutral database values. The existing Artisan, Web-Cron, and opportunistic adapters also pre-persist due locks. Lock actions are audit events; administrator direct editing remains available while writer revisions return 403.

`RecentTransactionService` unions original creation events with writer revision events, filters accounts by current read authorization before the union, excludes soft-deleted transactions from both branches, and paginates in descending event-time order. Corrections and writer deletions use revision timestamps. Administrative direct edits, direct deletions, and lock actions do not generate activity events; direct edits also do not move an existing creation event to the top.

Transaction lists obtain their effective lock indicator from `TransactionLockService`; presentation code does not duplicate deadline calculations. A shared Blade component emits the local closed-lock SVG only for effective locks. Laravel's central Tailwind pagination view is overridden with Pomobo classes so the committed application stylesheet controls icon and target sizes without a production Tailwind runtime.

Transaction details use a small Back component that invokes native browser history whenever a usable session-history entry exists, preserving the browser's query, filter, pagination, and scroll restoration without inspecting referrers or application routes. Its ordinary account URL remains the direct-visit fallback. Administrative account editing uses the same visual component as a controlled plain link to the account list.

## Presentation and operations

The Blade application uses shared CSS design tokens backed by `color_profiles`.
Administrators can create, duplicate, edit, and delete profiles; values are
restricted to HEX colors and validated through WCAG contrast ratios. The
immutable Blue system profile is the default and referential fallback. A nullable
user foreign key plus the retained legacy theme slug provides a non-destructive
upgrade path.

`user_account_preferences` stores positions by user and account, rather than a
global account sort column. Only accessible accounts participate; missing
preferences are appended and stale permissions are ignored. Money rendering is
centralized in `MoneyParser` and uses integer minor units throughout.

The dynamic manifest reads the configured application name, respects base-path installations, and disables caching. Versioned HTML links expose a real ICO favicon, an explicit 48-pixel PNG favicon, an opaque 180-pixel Apple touch icon, and the manifest. Stable manifest URLs reference separate opaque 192- and 512-pixel `any` and maskable PNGs derived from official project artwork; maskable artwork remains inside the central safe zone. Pomobo-owned browser assets live below the base-path-aware pomobo-assets/icons/ namespace so provider-level aliases for generic paths such as /icons/ cannot shadow them. The service worker uses a versioned shell cache, immediately activates updated workers, and removes prior caches so updated installation icons replace older release assets.

Operational services stay independent of shell access:

- SQLite backup uses `VACUUM INTO` for a consistent snapshot.
- MariaDB backup streams schema and rows through PDO into a portable SQL file.
- Transaction reset preserves master data but deletes revisions/runs and advances automatic bookings beyond today.
- Factory reset is offered only for browser-managed installations; SQLite removal is atomic and MariaDB tables are dropped before the installation marker is removed.

## Localization boundary

The config-driven `LocaleRegistry` is the only registry of supported languages.
`ApplySettings` loads the installation language and `ApplyLocale` then selects an
authenticated user's nullable locale, the installer session locale, or the system
fallback. English is the default and technical fallback for new or unconfigured states; stored installation and user choices are never overwritten. Translation files under `lang/de` and `lang/en` have recursively identical non-empty keys. Audit payloads, API codes, currency codes, and integer minor units
remain locale-neutral; only presentation is translated and formatted.

Release packages carry `pomobo-release.json` as the runtime version source, so
production does not depend on Git metadata. Development checkouts fall back to a
short commit-qualified version.

## Shared-root update boundary

The web updater exists only in browser-managed shared-root installations and is
protected by session authentication, administrator middleware, CSRF, an exclusive
file lock, and a short-lived random token retained only in the administrator session.
The protected state file stores only its SHA-256 digest. It never downloads packages or calls a shell.

Updating spans three requests:

1. validate the ZIP and matching root/internal manifests, extract to protected
   staging, check runtime limits, and create a database backup;
2. replace only package-owned public and internal code while preserving
   `_pomobo/storage` and `.env`, normalize package-owned public directories
   to `0755` and files to `0644` for separate static web-server processes, then
   immediately end the old PHP request;
3. enter through the newly deployed code, run additive migrations, clear caches,
   check the database and active version, audit success, and remove state/staging.

`BlockDuringUpdate` returns a localized 503 for non-updater traffic while update
state exists. File replacement is atomic per file, but the whole tree and MariaDB DDL
are not globally atomic on typical shared hosting. Recovery therefore uses the
retained protected database backup, the previous complete package, and the procedure
in `docs/UPDATING.md`.
