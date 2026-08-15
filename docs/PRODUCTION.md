# Pomobo production deployment

Pomobo can run on classic PHP 8.5 hosting without Docker or Node.js. Docker
remains the supported development and verification environment. Production users
should deploy a verified release ZIP; source/Composer deployment remains available
for advanced operators.


## Installation paths

### A. Shared hosting: FTP and web installer

Use the verified `pomobo-VERSION-shared-root.zip` when the provider does not let
you change the document root:

1. Confirm PHP 8.5, HTTPS, Apache 2.4, `mod_rewrite`, honored `.htaccess` files,
   Cron, and the required extensions below.
2. Extract the ZIP locally and upload every file, including both `.htaccess`
   files, into the domain's document root.
3. Open the HTTPS URL. An uninstalled application redirects to `/install`.
4. Resolve mandatory system errors, choose the basic settings and SQLite or an
   empty MariaDB/MySQL database, and create the first administrator.
5. Save the exact Cron line shown on the completion page in the hosting control
   panel.

The installer creates a random application key before the first Laravel session,
uses CSRF protection, validates all stored values, tests the database, runs
migrations through Laravel APIs, creates settings and the administrator, and
atomically writes the completion marker. It never invokes a shell command or
writes remote input as free-form `.env` text.

The persistent browser-install configuration is
`_pomobo/storage/app/pomobo/installed.php`; SQLite is
`_pomobo/storage/app/pomobo/pomobo.sqlite`. Both are below the denied
`_pomobo/` URL space. The installer uses an exclusive file lock, refuses existing
SQLite files and non-empty MariaDB/MySQL schemas, and returns 404 for installer
write routes after completion.

The shared-root layout is safe only when Apache honors the shipped root
`.htaccess`. If `/_pomobo/composer.json` is not denied with 403/404, stop and ask
the provider to fix overrides; do not continue installation.

### B. Preferred document root and advanced shell installation

When the hosting control panel supports a custom document root, upload
`pomobo-VERSION.zip` outside the public directory and point the domain exactly at
`public/`. Opening the URL can still use the same browser installer without
Composer or npm. Advanced operators may instead follow the `.env`, Composer,
Artisan, and migration procedure later in this document.

See [RELEASES.md](RELEASES.md) for archive contents, checksums, and the
reproducible build.
## Requirements

- Linux or another supported PHP host with PHP 8.5 CLI and PHP-FPM or Apache
  `mod_php`
- PHP extensions matching the tested image: `bcmath`, `ctype`, `curl`, `dom`,
  `fileinfo`, `filter`, `hash`, `iconv`, `intl`, `json`, `libxml`,
  `mbstring`, `openssl`, `pcre`, `PDO`, `session`, `tokenizer`, `xml`,
  and `zip`
- `pdo_sqlite` and `sqlite3` for SQLite, or `pdo_mysql` for MariaDB/MySQL
- Composer 2 for source deployments, or a prepared release artifact that already
  contains `vendor/`
- SQLite 3 or MariaDB 11/MySQL 8
- Apache 2.4 with `mod_rewrite`, or Nginx with PHP-FPM
- HTTPS at the web server or a trusted reverse proxy
- Cron for the Laravel scheduler
- A dedicated, unprivileged deployment owner and web-server user

Node.js is not required in production. Runtime CSS, icons, the manifest, and the
service worker are shipped below `public/`. The reproducible Vite build remains a
release validation step.

Pomobo-specific PWA and PNG favicon assets use public/pomobo-assets/icons/. Deployments must not depend on a generic top-level /icons/ URL because shared-hosting providers may reserve or alias it.

## Release contents

A source deployment runs Composer on the server:

```sh
composer install --no-dev --classmap-authoritative --no-interaction --prefer-dist
composer check-platform-reqs --no-dev
```

A prepared release artifact may contain the same checked-out source plus `vendor/`.
It must not contain `.env`, database files, logs, caches, sessions,
`node_modules/`, Playwright artifacts, or development credentials. Keep
`composer.lock` in both forms so the installed dependency set is auditable.

## Filesystem layout and permissions

The examples use `/var/www/pomobo` as the release directory. Source files should be
read-only to the web-server user. Only these paths require write access:

- `storage/` recursively
- `bootstrap/cache/`
- for SQLite, the configured database file and its containing directory, because
  SQLite may create `-wal` and `-shm` companions

In a browser-managed shared-root installation, the updater keeps protected staging
and state private while normalizing package-owned public directories to `0755` and
public files to `0644`. This allows Apache to serve static assets when PHP and the
static web server use different operating-system users.

Example for a deployment owner named `deploy` and Debian web user `www-data`:

```sh
cd /var/www/pomobo
sudo chown -R deploy:www-data .
sudo find . -type d -exec chmod 0755 {} \;
sudo find . -type f -exec chmod 0644 {} \;
sudo chgrp -R www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
# SQLite only:
sudo chgrp -R www-data database
sudo chmod ug+rwx database
sudo chmod ug+rw database/pomobo.sqlite
```

Do not grant write access to the whole repository. For atomic deployments, keep
`.env`, `storage/`, and the SQLite database in protected shared locations and
link them into each release.

## Production environment

Copy `.env.example` to an untracked `.env`, restrict it to the deployment owner
and web-server group, then replace all development values. A representative
production configuration is:

```dotenv
APP_NAME=Pomobo
APP_ENV=production
APP_KEY=base64:GENERATE_A_UNIQUE_SECRET
APP_DEBUG=false
APP_URL=https://pomobo.example.com

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_TIMEZONE=Europe/Vienna

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning

DB_CONNECTION=sqlite
DB_DATABASE=/var/lib/pomobo/pomobo.sqlite
DB_FOREIGN_KEYS=true
DB_BUSY_TIMEOUT=5000
DB_JOURNAL_MODE=WAL
DB_SYNCHRONOUS=NORMAL

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_PATH=/
SESSION_DOMAIN=null

CACHE_STORE=file
QUEUE_CONNECTION=sync

POMOBO_DEFAULT_CURRENCY=EUR
POMOBO_PERSISTENT_LOGIN_DAYS=180
POMOBO_TRANSACTIONS_PER_PAGE=25
```

Generate `APP_KEY` once with `php artisan key:generate` after creating `.env`.
Store that key in the same secret-management and backup process as the environment
file. Do not rotate it during a routine update.

For MariaDB/MySQL, replace the database block:

```dotenv
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pomobo
DB_USERNAME=pomobo
DB_PASSWORD=USE_A_UNIQUE_DATABASE_SECRET
```

Use a database account limited to the Pomobo database. Set `SESSION_DOMAIN` only
when cross-subdomain cookies are intentionally required. HTTPS production must use
`SESSION_SECURE_COOKIE=true`; `SESSION_HTTP_ONLY=true` and a supported
`SESSION_SAME_SITE` value must remain enabled.

## Apache example

Enable `mod_rewrite` and configure the virtual host so no parent directory is
public:

```apache
<VirtualHost *:443>
    ServerName pomobo.example.com
    DocumentRoot /var/www/pomobo/public

    <Directory /var/www/pomobo/public>
        Options -Indexes
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/pomobo-error.log
    CustomLog ${APACHE_LOG_DIR}/pomobo-access.log combined

    SSLEngine on
    SSLCertificateFile /etc/letsencrypt/live/pomobo.example.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/pomobo.example.com/privkey.pem
</VirtualHost>
```

The tracked `public/.htaccess` performs Laravel routing. Never set
`DocumentRoot` to `/var/www/pomobo`.

## Nginx example

Adjust the PHP-FPM socket to the installed PHP 8.5 package:

```nginx
server {
    listen 443 ssl http2;
    server_name pomobo.example.com;
    root /var/www/pomobo/public;
    index index.php;

    ssl_certificate /etc/letsencrypt/live/pomobo.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/pomobo.example.com/privkey.pem;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

## Advanced shell installation

1. Place the selected release in `/var/www/pomobo`.
2. Install locked Composer dependencies or unpack the prepared artifact.
3. Create and secure `.env`, set production values, and generate `APP_KEY`.
4. Create the SQLite file and permissions, or create the MariaDB database and user.
5. Run migrations and create the first administrator interactively.
6. Build Laravel caches, reload PHP-FPM, and verify the health endpoint.

```sh
cd /var/www/pomobo
composer install --no-dev --classmap-authoritative --no-interaction --prefer-dist
cp .env.example .env
# Edit .env before continuing.
php artisan key:generate
# SQLite only:
install -m 0660 -o deploy -g www-data /dev/null /var/lib/pomobo/pomobo.sqlite
php artisan migrate --force
php artisan pomobo:create-admin admin --name="Administrator"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo systemctl reload php8.5-fpm
curl --fail --silent --show-error https://pomobo.example.com/up
```

The administrator command prompts for a non-echoed password; Pomobo ships no
production account or default production password.

## Scheduler

Run Laravel's scheduler every minute as the web-server user:

```cron
* * * * * cd /var/www/pomobo && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Pomobo schedules `pomobo:run-recurring` every five minutes and catches up missed
dates. As an alternative, invoke that command directly at least every five minutes.

## Updates

Use a maintenance window for schema changes:

1. Verify the target commit/tag and CI result.
2. Create and verify a fresh backup as described in
   [BACKUP.md](BACKUP.md).
3. Run `php artisan down --retry=60`.
4. Deploy the new source or release artifact without overwriting `.env`,
   `storage/`, or the database.
5. Run `composer install --no-dev --classmap-authoritative --no-interaction
   --prefer-dist` for source deployments.
6. Run `php artisan optimize:clear`, then `php artisan migrate --force`.
7. Rebuild `config`, route, and view caches.
8. Reload PHP-FPM, run the health check, and execute `php artisan up`.

Do not run `migrate:fresh` in production.

## Rollback boundaries

Application code can be rolled back to a previously tested release. Database
migrations are forward operations and may not have a lossless automatic `down`
path. If a release has migrated production data, a complete rollback means:

1. put Pomobo into maintenance mode,
2. restore the matching pre-update database and application-data backup,
3. restore the matching code release and Composer dependencies,
4. rebuild Laravel caches and reload PHP-FPM,
5. verify `/up` before leaving maintenance mode.

Never attempt a code-only rollback across an incompatible schema, and never use
`git reset --hard` as a production deployment strategy.

## Production security checks

Before opening access:

- confirm `APP_ENV=production`, `APP_DEBUG=false`, and the canonical HTTPS
  `APP_URL`;
- confirm `.env` is untracked and unreadable by other system users;
- confirm the web root is exactly `public/` and directory listing is disabled;
- confirm secure, HTTP-only, SameSite session and persistent-device cookies;
- confirm login and API rate limit middleware is registered;
- confirm test-only `_e2e` routes and developer tools are absent;
- confirm API and device tokens are stored only as hashes and are not logged;
- run `composer security` from a trusted source checkout;
- retain production logs according to local policy without treating them as the
  primary database backup.

See [BACKUP.md](BACKUP.md) before the first production deployment.

## Browser-installed configuration and hosting boundaries

A browser-installed release does not use `.env`. Its generated
`storage/app/pomobo/installation.php` contains the initial random key and
`storage/app/pomobo/installed.php` atomically records the final application name,
URL, locale, timezone, currency, database connection, cookie security, and the
same application key. Protect and back up both configuration and database data;
never edit the PHP file through a browser or publish it.

The PHP/web-server account needs recursive write access only to `storage/` and
`bootstrap/cache/`. In the shared-root archive those paths are
`_pomobo/storage/` and `_pomobo/bootstrap/cache/`. All other application files
should remain read-only after upload. SQLite additionally requires write access
to its containing `storage/app/pomobo/` directory for WAL/SHM files.

The first-run installer starts with language selection. Pomobo `1.0.0` includes the
integrated web updater. A clean `1.0.0` installation is recommended for older
prerelease or private test installations unless their persistent data must be
retained. For future releases, administrators should normally upload newer trusted
shared-root ZIPs through **Settings → Update**. The authenticated
**Finalize a manual FTP update** action remains available for the documented FTP
fallback and runs pending migrations through Laravel without shell access; see
[UPDATING.md](UPDATING.md). Never overwrite storage or the generated installation
configuration.

The installer can display the real application directory in its Cron command, but
it cannot create a control-panel Cron job. Confirm the provider's PHP CLI path and
configure the displayed command once per minute.
## Shared-hosting Web-Cron and fallback execution

The Artisan schedule remains the preferred trigger when PHP CLI is available. A hosting control panel that accepts only URLs can call the exact secret URL shown under **Administration → Einstellungen → Automatische Buchungen / Cron**:

```text
https://pomobo.example.com/cron.php?key=INSTALLATIONSSCHLUESSEL
```

Missing or invalid keys receive an uninformative 404. The key is installation-specific and can be regenerated by an administrator, immediately invalidating the old URL. Treat it like a password: a hosting provider may retain full request URLs in access logs, so rotate it after suspected disclosure.

Even with neither external trigger configured, the first later normal web or API request catches up due dates. A one-minute file marker and a non-blocking lock keep ordinary requests on a no-database fast path. Running all three triggers together is supported.

## Web backup and destructive maintenance

Administrators can download a ZIP from the settings page. SQLite is captured through a consistent snapshot rather than a WAL-unsafe file copy. MariaDB/MySQL is exported through PDO and therefore needs no shell dump utility. The archive contains a database payload and `manifest.json`; it is created outside the web root and deleted after transfer. Restore remains an operator procedure documented in [BACKUP.md](BACKUP.md).

The same page exposes two password- and phrase-confirmed POST actions:

- **Alle Buchungen löschen** preserves users, accounts, permissions, tokens, themes, settings, and automatic-booking definitions. It removes transaction-related state and advances active definitions to their next future occurrence.
- **Factory Reset** removes the complete schema/database and installation status, invalidates file sessions, and returns the browser to the installer. It is available in the UI only for browser-managed installations; `.env` deployments require server-side administration.

Always create and validate a backup first. These actions are intentionally irreversible.

## Branding, PWA, and updates

Release archives include the optimized official logo, separate opaque 192/512 `any` and maskable icons, an opaque Apple touch icon, favicon, JavaScript enhancements, dynamic manifest controller, `cron.php`, and additive transaction/theme migration. The shared-root build copies `cron.php` beside `index.php` while the protected Laravel core remains below `/_pomobo/`.

Updating an existing installation retains original transaction values and backfills identical effective values, so balances do not change merely because the migration ran. After deploying, run pending migrations before traffic resumes.

## Session cookies, HTTPS proxies, and Firefox

Normal login uses Laravel's CSRF-protected session form. Session cookie path remains
`/`, HTTP-only remains enabled, and SameSite remains `lax`; CSRF is not bypassed.
For direct HTTPS, browser installation records secure-cookie use. When TLS terminates
at a reverse proxy, configure only the known proxy addresses in the comma-separated
`TRUSTED_PROXIES` environment value so Laravel can trust
`X-Forwarded-Proto` without trusting arbitrary clients. Keep `APP_URL` aligned with
the externally visible HTTPS base URL and ensure the configured session storage is
writable.

Current feature tests preserve Laravel's session/CSRF defaults, and the retained
Firefox test covers failed and successful
login, session reload, logout, and repeated login. A desktop Firefox engine does not
reproduce every Android storage, privacy, reverse-proxy, or hosting condition. Before
production rollout, repeat login on a real Firefox-for-Android device through the
actual HTTPS proxy and inspect GET/POST cookies plus server-side session write access
if a 419 remains.
