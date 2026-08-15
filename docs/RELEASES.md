# Pomobo release artifacts

Pomobo publishes two reproducible ZIP layouts. Both contain locked production
Composer dependencies in `vendor/`, built production assets, and all PHP runtime
files. Neither archive contains `.env`, secrets, a database, `node_modules/`,
development dependencies, tests, or Playwright output.

## Build

Builds run entirely through Docker Compose:

```sh
git add -A
./scripts/build-release.sh VERSION
```

The script refuses unstaged working-tree changes and exports the exact Git index.
It installs Composer dependencies from `composer.lock` with `--no-dev`, installs
Node dependencies with `npm ci`, builds Vite assets, removes development-only
files, normalizes ZIP timestamps to the source commit time, sorts entries, and
writes SHA-256 files beside the archives in ignored `dist/`.

Run the same command twice with the same Git index, version, lockfiles, container
images, and source commit timestamp to obtain byte-identical archives. Container
image digests and third-party distribution archives remain external build inputs;
release CI records the resulting checksums.

The automated reproducibility check builds both layouts twice and compares their
SHA-256 values:

```sh
./scripts/reproducible-release-check.sh VERSION
```

The build writes portable per-archive `.sha256` files and an aggregate
`SHA256SUMS.txt`. A pushed semantic `v*` tag triggers the dedicated Release workflow,
which derives the archive/runtime version from that immutable tag, builds twice,
validates and clean-installs the shared-root archive in German and English, and only
then creates the GitHub prerelease or release. A manual workflow dispatch can package
an already existing tag from its exact source commit; it never builds release assets
from a newer `main` checkout and refuses to modify an existing GitHub Release.

## Layouts

`pomobo-VERSION.zip` is the preferred server layout. Upload it outside the
public webroot and configure the domain's document root as its `public/`
directory.

`pomobo-VERSION-shared-root.zip` supports Apache shared hosting where the
document root cannot be changed. Its public `index.php`, assets, and routing
`.htaccess` are at archive root. All application code, `vendor/`, `storage/`,
configuration, and SQLite data live below `_pomobo/`. Both the root rewrite rules
and `_pomobo/.htaccess` deny HTTP access to that directory. This layout requires
Apache 2.4, `mod_rewrite`, and honored `.htaccess` files. Do not use it on a host
that ignores overrides.

## Verification

Verify an archive checksum before upload:

```sh
sha256sum --check pomobo-VERSION-shared-root.zip.sha256
```

The clean release test never installs dependencies inside the extracted artifact:

```sh
./scripts/clean-release-check.sh dist/pomobo-VERSION-shared-root.zip
```

It extracts into a new temporary directory, asserts the absence of runtime state
and development files, starts PHP against only that directory, denies direct
internal-file access, completes the browser installer, logs in with the new
administrator, creates an account and booking, restarts PHP, logs in again, and
verifies persisted data. Containers and temporary files are removed afterward.

GitHub Actions performs the same build and clean-release test and retains both ZIP
layouts plus checksums as workflow artifacts.
Each archive additionally contains `VERSION`, the official optimized logo and PWA icon set, the dynamic manifest route, the opportunistic scheduler code, and public `cron.php`. The shared-root layout places `cron.php` at archive root and resolves the application through `_pomobo/`.

The clean-release scenario verifies:

- `/_pomobo/composer.json` remains 404;
- HTML exposes ICO, PNG, Apple-touch, and manifest links whose targets return 200 with matching MIME type, file signature, and pixel dimensions;
- the manifest exposes valid name, short name, ID, start URL, scope, display, colors, and reachable opaque 192- and 512-pixel `any` and maskable icon resources with verified dimensions and visible content;
- the browser installer and minimum eight-character password flow;
- login, booking, restart, and persisted data;
- missing Web-Cron keys are rejected and the configured URL succeeds;
- no Composer or Node.js execution occurs inside the extracted artifact.

## Runtime manifest and update compatibility

Every archive contains a machine-readable `pomobo-release.json` with application,
manifest format, normalized runtime version, package type, source commit, and minimum
updater format. The shared-root archive contains byte-equivalent metadata at archive
root and in `_pomobo/`. `VERSION` remains as a compatibility fallback. Tagged or
explicit semantic builds remove a leading `v`; non-release builds display
`dev-SHORTCOMMIT`, never the generic label `ci`.

The browser updater accepts only a newer semantic `shared-root` package with matching
manifests. This structural validation is not a signature and does not prove
authenticity; operators must obtain the ZIP and published SHA-256 file from the
trusted release source.

Pomobo `1.0.0` is the first public stable release and includes the integrated web
updater. For future releases, the browser updater is the preferred update path for
browser-managed shared-root installations; the documented manual
shared-hosting/FTP procedure remains a fallback. A clean `1.0.0` installation is
recommended for older prerelease or private test installations when their data does
not need to be retained. There is no required special prerelease-to-`1.0.0`
migration path.

Run `scripts/self-update-check.sh` against the built shared-root archive to exercise
a complete synthetic updater-to-updater transition. Passing an installed version,
target version, and a separate target archive exercises an exact transition between
two built packages. The check deliberately begins the update with restrictive
permissions on a package-owned public asset directory and requires the updater to
restore web-server-readable modes and byte-identical target icons. The separate
clean-release check runs the first-language installer in both German and English.
The shared-root release server uses Apache with a provider-owned /icons/ alias: the legacy Pomobo path is intentionally unavailable while all namespaced manifest assets remain anonymously reachable.
