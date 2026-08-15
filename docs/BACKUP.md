# Pomobo backup and restore

A usable Pomobo backup must pair the database with the configuration secret that
contains `APP_KEY`: either advanced-installation `.env` or browser-installation
`storage/app/pomobo/installed.php`. Store backups outside the web root, encrypt them at rest, limit
access, and test restores regularly. Take a verified backup immediately before
every update that includes migrations.

## What to back up

Back up:

- the SQLite database, or a MariaDB/MySQL logical dump;
- the production `.env` values for an advanced installation, or both
  `storage/app/pomobo/installation.php` and
  `storage/app/pomobo/installed.php` for a browser installation, especially
  `APP_KEY`, database credentials, URL, locale, timezone, and cookie settings;
- `storage/app/` if the installation contains locally persisted application data;
- the deployed release/tag identifier and any local web-server or PHP-FPM
  configuration maintained outside configuration management.

Pomobo's users, accounts, permissions, journal, recurring rules, API-token hashes,
device-token hashes, settings, audit data, and database sessions are all stored in
the database.

## SQLite: consistent online backup

Do not copy only the main `.sqlite` file while Pomobo is running in WAL mode. A
plain copy can miss committed data still present in the `-wal` file.

Use SQLite's online backup API through the `sqlite3` CLI. Replace paths with the
configured `DB_DATABASE` and a protected, timestamped destination:

```sh
install -d -m 0700 /srv/backups/pomobo
sqlite3 /var/lib/pomobo/pomobo.sqlite \
  ".timeout 5000" \
  ".backup '/srv/backups/pomobo/pomobo-$(date +%Y%m%d-%H%M%S).sqlite'"
```

The backup API creates a transactionally consistent snapshot while reads and
writes continue. Verify the created file before rotating older backups:

```sh
sqlite3 /srv/backups/pomobo/pomobo-YYYYMMDD-HHMMSS.sqlite \
  "PRAGMA integrity_check;"
```

The expected result is `ok`. Also record a checksum and copy the backup to a
separate failure domain.

If the online backup API is unavailable, put Pomobo in maintenance mode, stop all
PHP workers and scheduler invocations, checkpoint WAL, then copy the database. Do
not resume traffic until the copy is complete:

```sh
cd /var/www/pomobo
php artisan down
sqlite3 /var/lib/pomobo/pomobo.sqlite "PRAGMA wal_checkpoint(FULL);"
sudo systemctl stop php8.5-fpm
cp --preserve=mode,ownership,timestamps \
  /var/lib/pomobo/pomobo.sqlite \
  /srv/backups/pomobo/pomobo-offline-YYYYMMDD-HHMMSS.sqlite
sudo systemctl start php8.5-fpm
php artisan up
```

## SQLite restore

1. Put Pomobo into maintenance mode and stop PHP-FPM and the scheduler.
2. Preserve the failed database separately for investigation.
3. Restore the verified snapshot to the exact configured `DB_DATABASE` path.
4. Restore ownership and write permissions on both the file and its directory.
5. Remove stale `-wal` and `-shm` files only while all SQLite users are stopped.
6. Start PHP-FPM, run `php artisan migrate:status`, and verify `/up`.
7. Leave maintenance mode only after an authenticated functional check.

Never combine a database snapshot with older WAL/SHM companion files.

## MariaDB/MySQL backup

Use a dedicated backup account or suitably protected administrative credentials.
A logical dump with a consistent InnoDB snapshot can be created without blocking
normal reads and writes:

```sh
install -d -m 0700 /srv/backups/pomobo
mariadb-dump \
  --host=127.0.0.1 \
  --user=pomobo_backup \
  --password \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  --hex-blob \
  pomobo | gzip -9 > /srv/backups/pomobo/pomobo-YYYYMMDD-HHMMSS.sql.gz
```

The `--password` option prompts instead of exposing the secret in the process
list or shell history. Check that the pipeline succeeds, record a checksum, and
periodically restore the dump into a separate database:

```sh
gzip --test /srv/backups/pomobo/pomobo-YYYYMMDD-HHMMSS.sql.gz
gzip --decompress --stdout /srv/backups/pomobo/pomobo-YYYYMMDD-HHMMSS.sql.gz \
  | mariadb --host=127.0.0.1 --user=pomobo_restore --password pomobo_restore_test
```

For very large installations, use the database platform's supported physical
backup tooling and documented point-in-time recovery procedure.

## MariaDB/MySQL restore

1. Put Pomobo into maintenance mode and stop scheduler invocations.
2. Create an empty database with the expected character set and collation.
3. Import the verified dump using credentials supplied interactively or from a
   protected client configuration file.
4. Restore the matching `.env` or browser-installation configuration and code release.
5. Run `php artisan migrate:status`, rebuild Laravel caches, and verify `/up`.
6. Perform an authenticated functional check before `php artisan up`.

## Files that do not need backup

These are reproducible or ephemeral and do not belong in the primary backup:

- `vendor/` and `node_modules/`;
- `public/build/` and other reproducible build output;
- `bootstrap/cache/`;
- `storage/framework/cache/`, `storage/framework/sessions/`, and
  `storage/framework/views/`;
- Playwright reports, test results, local development databases, and Docker
  volumes used only for tests;
- the Git working tree when the exact release tag is retained in a protected
  remote repository.

Application logs are not required to restore Pomobo, but retain them separately if
security, audit, or regulatory policy requires it.

## Retention and restore testing

Use a retention policy appropriate to the family or organization, for example
daily, weekly, and monthly generations. At least one copy must be offline or in a
separate account. Monitor backup jobs, fail on non-zero dump/checksum results, and
perform a documented restore drill before the first real deployment and
periodically afterward.
## Administrator download

**Administration → Einstellungen → Backup herunterladen** creates an on-demand ZIP without requiring CLI access. For SQLite it uses `VACUUM INTO`; for MariaDB/MySQL it writes quoted schema and row statements through PDO. `manifest.json` records Pomobo version, creation time, database type, applied migrations, and configured application name.

The temporary payload is outside the public web root and deleted after the response. Only administrators may call the CSRF-protected POST endpoint. The ZIP contains database state and must therefore be handled as sensitive even though the manifest itself contains no passwords.

This download complements, but does not replace, the configuration backup described above. Restore is deliberately not exposed in the web UI.
