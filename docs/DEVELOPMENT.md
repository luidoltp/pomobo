# Pomobo development

## Prerequisites

Install only Git, Docker, and Docker Compose on the host. PHP, Composer, databases, Node.js, npm, and browsers are supplied by containers.

## First start

From the repository root:

```sh
docker compose up -d --build
docker compose exec app composer verify
```

The app becomes available at <http://localhost:8000>. On first start the entrypoint copies `.env.example` to the ignored `.env`, installs Composer dependencies, creates the ignored SQLite database, generates an application key, and runs migrations.

If your host user does not use UID/GID 1000, set `POMOBO_UID` and `POMOBO_GID` for Compose so generated files remain writable.

## Common commands

```sh
# Full PHP verification, including both databases
docker compose exec app composer verify

# Individual checks
docker compose exec app composer lint
docker compose exec app composer style
docker compose exec app composer analyse
docker compose exec app composer test:sqlite
docker compose exec app composer test:mariadb

# Apply pending migrations
docker compose exec app php artisan migrate

# Create the first administrator (password is prompted without echo)
docker compose exec app php artisan pomobo:create-admin admin --name="Administrator"

# Inspect registered routes
docker compose exec app php artisan route:list

# Inspect services
docker compose ps
docker compose logs app
```

MariaDB is an always-on development service because `composer verify` includes its compatibility suite.

## Assets

Install locked Node dependencies and build assets without installing Node.js on the host:

```sh
docker compose run --rm node npm ci
docker compose run --rm node npm run build
```

For the Vite development server:

```sh
docker compose --profile assets up node
```

Production deployment builds assets once in CI or a tool container. The deployed PHP application does not require Node.js.

## Browser tests

Install Node dependencies, then run the complete isolated Playwright suite:

```sh
docker compose run --rm node npm ci
docker compose --profile e2e run --rm e2e
```

The `e2e` profile starts its own testing-only application with a disposable SQLite
database at `/tmp/pomobo-e2e.sqlite`. The family journey resets that database,
creates all users and permissions through the UI, and passes an explicit date to
the recurring runner, so it does not depend on existing development data or the
current weekday.

Run either Chromium viewport separately when diagnosing a failure:

```sh
docker compose --profile e2e run --rm e2e npm run e2e -- --project=chromium
docker compose --profile e2e run --rm e2e npm run e2e -- --project=mobile-chromium
```

HTML reports, screenshots, videos, and traces are retained on failure and ignored
by Git.

## Clean checkout verification

The release check deliberately clones the selected ref into a new temporary
directory and verifies that `.env`, `vendor/`, `node_modules/`, and the SQLite
database are absent before setup:

```sh
./scripts/clean-install-check.sh https://github.com/luidoltp/pomobo.git main
```

The script uses an isolated Compose project and disposable MariaDB volume. It then
follows the documented setup path:

1. `docker compose up -d --build` starts PHP 8.5 and MariaDB.
2. The application entrypoint copies `.env.example` to the ignored `.env`.
3. Composer installs exclusively from `composer.lock`.
4. The entrypoint generates `APP_KEY`, creates the SQLite database, and runs all
   migrations.
5. The script verifies the application health endpoint and migration status.
6. `composer verify` runs both database suites and all quality gates.
7. `npm ci` installs exclusively from `package-lock.json` and builds production
   assets.
8. The complete desktop and mobile Playwright suite runs against a separate E2E
   database.

The temporary checkout, containers, and test volume are removed afterward. Any
undocumented setup dependency therefore fails this check instead of borrowing
state from the normal development directory.

## Environment and databases

Pomobo defaults to English, Europe/Vienna, and EUR. Override `APP_LOCALE`,
`APP_TIMEZONE`, `POMOBO_CURRENCY`, and the persistent-device lifetime through
the uncommitted environment file. Set `SESSION_SECURE_COOKIE=true` behind HTTPS
in production.

SQLite is the default at `/var/www/pomobo/database/database.sqlite` inside the container. The file, its WAL/SHM companions, `.env`, logs, caches, reports, dependencies, and secrets are ignored.

The local MariaDB compatibility database is `pomobo_test` on service host `mariadb`. Credentials in Compose and `phpunit.mariadb.xml` are intentionally disposable local-test values.

The SQLite suite explicitly verifies the idempotency and recurring-run unique
constraints plus the transactional application paths. SQLite serializes competing
writes at file level, so the fork-based race tests are skipped there with an
explanation. The MariaDB suite uses two `pcntl` child processes released by an IPC
barrier to send the same idempotent booking concurrently and to run the same due
recurring rule concurrently. Those tests exercise the production controller and
service and assert that exactly one journal transaction is created.

For a classic production web server, deploy to `/var/www/pomobo`, point the document root to `/var/www/pomobo/public`, install Composer dependencies with `--no-dev --optimize-autoloader`, provide an uncommitted production `.env`, and run migrations. PHP must provide PDO SQLite and PDO MySQL even when SQLite remains primary.

## Shutdown

```sh
docker compose down
```

Use `docker compose down -v` only when intentionally discarding the local MariaDB test volume.

## Production operation

Run the Laravel scheduler every minute; Pomobo's recurring command itself is due every
five minutes and safely catches up missed dates:

```cron
* * * * * cd /var/www/pomobo && php artisan schedule:run >> /dev/null 2>&1
```

Alternatively invoke `php artisan pomobo:run-recurring` at least every five minutes.
Repeated runs are safe because both scheduled runs and journal external references are
uniquely constrained.

Terminate TLS at the web server or reverse proxy, set `APP_ENV=production`,
`APP_DEBUG=false`, `APP_URL`, `SESSION_SECURE_COOKIE=true`, and keep `APP_KEY`
and database files outside public access. Back up the SQLite database consistently
(with its WAL state) or use the database engine's supported backup tooling. Run
`php artisan migrate --force` during deployment before serving the new release.

Administrators manage settings, API tokens, recurring rules, CSV exports, and the
audit log in the protected web interface. API tokens are displayed once; store them
in a secret manager and revoke them when no longer needed.

Classic PHP 8.5 deployment, Apache/Nginx examples, file permissions, production
environment values, updates, and rollback boundaries are documented in
[PRODUCTION.md](PRODUCTION.md). Database and application-data procedures are in
[BACKUP.md](BACKUP.md).

## Release archives and browser installer

Stage the exact candidate tree, then build both production ZIP layouts:

```sh
git add -A
./scripts/build-release.sh VERSION
```

The builder exports the Git index, installs `vendor/` from `composer.lock` with
`--no-dev`, runs `npm ci` and the production asset build in containers, removes
development-only files, normalizes ZIP metadata, and writes archives plus SHA-256
files to ignored `dist/`. No host PHP, Composer, Node.js, or npm is used.

Verify the FTP/shared-root artifact from an empty extraction:

```sh
./scripts/clean-release-check.sh dist/pomobo-VERSION-shared-root.zip
```

This starts only the extracted PHP artifact, while Playwright remains an external
test driver. It completes the web installer, signs in with the generated admin,
creates an account and transaction, restarts PHP, signs in again, and checks
persistence. It also follows every browser favicon, Apple-touch, and manifest icon reference in the extracted package and validates HTTP status, MIME type, binary signature, and exact dimensions. Composer and npm are never executed in the extracted release tree.
See [RELEASES.md](RELEASES.md) for layout and reproducibility details.
## Demo installation and screenshots

The committed demo seeder is guarded to `local` and `testing` environments. Recreate a disposable local demo explicitly:

```sh
docker compose exec app php artisan migrate:fresh --force
docker compose exec \
  -e POMOBO_DEMO_ADMIN_PASSWORD="$POMOBO_DEMO_ADMIN_PASSWORD" \
  -e POMOBO_DEMO_WRITER_PASSWORD="$POMOBO_DEMO_WRITER_PASSWORD" \
  -e POMOBO_DEMO_READER_PASSWORD="$POMOBO_DEMO_READER_PASSWORD" \
  app php artisan db:seed --class=Database\\Seeders\\DemoSeeder --force
```

It creates only neutral test users, three accounts, varied permissions, positive and negative balances, and at least one transaction on each of the latest 30 calendar days. John uses a seven-day lock period, Jane uses fourteen days, and Shared activities has automatic locking disabled. The scenarios include young open entries, multiple automatic locks, a manual lock, a persistent administrator-unlocked override, a young correction, a correction later locked from its unchanged original creation time, a writer deletion, and an unlocked entry named `Direct delete test` for exercising the administrator action. Shared activities and the recent-transaction stream span multiple pages. Dates are relative in local use and deterministic under a frozen test clock. Local passwords are supplied only through the three environment variables above. Production setup, installation, updates, and release archives never execute the seeder.

The Playwright screenshot scenario seeds the isolated E2E database and writes genuine desktop/mobile captures to `docs/screenshots/`:

```sh
docker compose --profile e2e run --rm e2e \
  npx playwright test tests/e2e/screenshots.spec.ts
```

## Scheduler checks

Automatic bookings may be triggered by:

1. `php artisan schedule:run` or `pomobo:run-recurring`;
2. the installation-specific `/cron.php?key=...` URL;
3. terminable middleware after ordinary web and API requests.

All use the same recurring service and database idempotency. The opportunistic marker directory defaults to `storage/framework/cache` and can be overridden with `POMOBO_SCHEDULER_STATE_PATH`.

The `SchedulerTriggersTest` verifies that the warm fast path performs no recurring-service call, and therefore no scheduler database scan.

## Money, account order, and color profiles

All normal UI amounts go through `MoneyParser::format()` or
`MoneyParser::signed()`. Callers pass integer minor units; JavaScript live
booking previews parse the decimal string into integer cents before calculating.
The API exposes ISO currency codes and integer cents. Account resources include backward-compatible balance data plus effective income and positive-magnitude expense totals.

Personal account order is managed by `AccountOrderService` and
`user_account_preferences`. The submitted sequence is intersected with the
current user's accessible accounts. Newly granted accounts are appended and
revoked accounts are removed from the effective sequence.

Color profiles are database records containing validated `#RRGGBB` tokens.
`ColorContrastService` rejects profiles below these thresholds:

- normal text, primary buttons, and positive amounts: 4.5:1;
- focus indication against the background: 3:1.

Blue is seeded as an immutable system profile. New users and missing or deleted
profile references resolve to Blue. The other initial profiles are regular
administrator-managed records.

The focused browser suite includes dedicated 320, 360, and 390 pixel projects.
The 360×800 scenario verifies that the complete normal booking form remains in
the initial viewport, while every mobile project asserts the absence of
horizontal overflow:

`docker compose --profile e2e run --rm e2e npx playwright test tests/e2e/feedback-ux.spec.ts`

## Localization, Firefox, and update verification

The complete Playwright command covers Chromium desktop, Chromium mobile, Firefox
desktop, and the focused 320/360/390 pixel projects. Target Firefox directly with:

```sh
docker compose --profile e2e run --rm e2e npx playwright test tests/e2e/firefox-login.spec.ts --project=firefox
```

The Firefox scenario verifies CSRF-preserving failed login, successful login, session
reload, logout, and repeated login. Playwright's desktop Firefox engine is a useful
regression guard, not a real Firefox for Android device test.

Release candidates additionally run both installer languages and the real self-update
flow:

```sh
./scripts/clean-release-check.sh dist/pomobo-VERSION-shared-root.zip de
./scripts/clean-release-check.sh dist/pomobo-VERSION-shared-root.zip en
./scripts/self-update-check.sh dist/pomobo-VERSION-shared-root.zip
```

The self-update check derives two synthetic semantic test versions from one verified
artifact, installs the first in an empty shared root, creates persistent data, uploads
the second through the browser updater, and checks backup, staging, migration,
version, health, lock cleanup, and preserved data. PHPUnit separately checks recursive
translation-key parity, rendered bilingual UI coverage, and synthetic pre-release SQLite/MariaDB migration preservation.
A separate test trusts only `127.0.0.1` as an HTTPS proxy and verifies secure,
HTTP-only, SameSite-Lax session-cookie behavior.
