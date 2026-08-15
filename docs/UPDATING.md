# Updating Pomobo

Pomobo supports two explicit update paths. Always download release archives and their SHA-256 files from the official GitHub release page. The application validates package structure and version metadata, but release packages are not cryptographically authenticated by the browser updater.

## Before every update

1. Read the release notes and confirm the required PHP version and extensions.
2. Download a fresh database backup from **Administration → Settings → Backup** and store it outside the web space.
3. Keep a copy of the currently installed release package.
4. Verify the downloaded archive against its published SHA-256 file on a trusted local computer.
5. Plan a short maintenance window.

Never upload the standard archive into the browser updater. It accepts only the shared-root package layout.

## Browser update for shared-root installations

Pomobo `1.0.0` includes the integrated web updater. For future releases,
browser-managed shared-root installations can open **Administration → Settings →
Update** as an administrator and upload the newer shared-root ZIP. This is the
preferred update path.

Before changing application files, Pomobo:

- enforces configured upload, entry-count, expanded-size, and free-space limits;
- rejects absolute paths, parent traversal, duplicate paths, backslashes, and symbolic links;
- requires matching public and internal manifests;
- requires a newer semantic version and the shared-root package type;
- checks PHP, extensions, and writable target directories;
- obtains an exclusive update lock;
- extracts into protected staging storage;
- creates a database backup under _pomobo/storage/app/pomobo/updates/backups;
- places the application in maintenance mode.

Pomobo then atomically replaces individual package files, preserves _pomobo/storage, the browser-managed installation configuration and database, runs database migrations, clears caches, and leaves maintenance mode. A successful update records an audit event.

Package-owned public directories and files are normalized to server-readable
permissions during deployment and finalization; protected application data keeps
its separate private permissions. PWA and PNG favicon assets are deployed below pomobo-assets/icons/. Older files below a generic icons/ directory are not removed during an update, but current Pomobo code no longer references that path.

The updater intentionally does not fetch arbitrary URLs, execute package-provided scripts, accept downgrades, or overwrite persistent storage.

Normal future updates preserve users, accounts, permissions, API tokens, automatic
transactions, journal transactions and revisions, audit records, settings, themes,
personal account ordering, and the database. Additive migrations also preserve explicitly selected installation and user locales. New account lock policies default to disabled and existing transactions gain no lock state during migration. Release packages must never replace
installation-specific persistent storage.

## Upload-limit or FTP fallback

If the package exceeds upload_max_filesize or post_max_size, use FTP/SFTP or the hosting file manager:

1. Enable a hosting maintenance page or otherwise block writes.
2. Create and download a current Pomobo backup.
3. Extract the newer shared-root archive locally.
4. Upload all public-root files from the archive.
5. Upload _pomobo application files, but preserve the existing _pomobo/storage directory and any server-managed .env file.
6. Ensure _pomobo/storage and _pomobo/bootstrap/cache are writable by PHP.
7. With server access, run `php artisan migrate --force` and `php artisan optimize:clear` inside `_pomobo`. Without shell access, sign in as an administrator and choose **Settings → Update → Finalize a manual FTP update**; then verify `/up`, sign-in, dashboard, and a read-only account view.
8. Remove the maintenance page.

Do not mix files from standard and shared-root packages.

## Recovery and rollback

If validation fails, no application files are changed. If deployment or migration fails, the protected pre-update backup and staging directory are retained under `_pomobo/storage/app/pomobo/updates`. The failed state blocks ordinary traffic for its short validity window while the authenticated update page remains reachable. Because some application files or database migrations may already have changed, Pomobo does not claim an automatic whole-release rollback.

To recover:

1. Block application writes.
2. Reinstall the complete previous shared-root release package while preserving _pomobo/storage.
3. Restore the pre-update database backup according to [BACKUP.md](BACKUP.md).
4. Clear caches and verify /up, sign-in, balances, automatic transactions, and the displayed version.
5. Keep the failed package and logs for diagnosis, but never place backup contents in a public issue.

Database migrations may be irreversible. A code-only downgrade after migrations is not a safe rollback.

The automated update-preservation scenario removes the current additive migration,
retains users, accounts, grants, tokens, recurring rules, effective transactions,
revisions, audit rows, themes, personal ordering, and mixed English/German locale
preferences, then reapplies the migration and verifies the same records and balances.

## Verification after updating

Confirm the version on **About Pomobo**, inspect the audit log, test sign-in and sign-out, open every account, and verify that the scheduler or web-cron URL still runs. Review storage/logs/laravel.log if the hosting platform exposes it.

## Older prerelease and private test installations

The first public stable release is `1.0.0`. There is no required special migration
path from an older prerelease or private test installation. A clean `1.0.0`
installation is recommended when data from such an installation does not need to be
retained.

If an operator intentionally retains existing data, use the documented manual
shared-root/FTP fallback: upload the complete `1.0.0` or later package while
preserving `_pomobo/storage` and any server-managed `.env` file, then sign in as an
administrator and choose **Settings → Update → Finalize a manual FTP update**. Do
not use the finalizer before every application file from the new package has been
uploaded.

Once `1.0.0` or a later updater-capable version is installed, use the normal browser
update path for subsequent releases whenever hosting upload limits permit it.
