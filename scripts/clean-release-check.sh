#!/bin/sh
set -eu

repository_root="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
archive="${1:-}"
locale="${2:-de}"
expected_version="${3:-}"

if [ -z "${archive}" ] || [ ! -f "${archive}" ]; then
    printf '%s\n' 'Usage: clean-release-check.sh SHARED-ROOT-ARCHIVE [de|en] [EXPECTED_VERSION]' >&2
    exit 2
fi
case "${locale}" in de|en) ;; *) printf '%s\n' 'Locale must be de or en.' >&2; exit 2 ;; esac

archive="$(CDPATH= cd -- "$(dirname -- "${archive}")" && pwd)/$(basename -- "${archive}")"
temporary_root="$(mktemp -d "${TMPDIR:-/tmp}/pomobo-release-test.XXXXXX")"
document_root="${temporary_root}/www"
project="pomobo-release-test-$$"

cleanup() {
    if [ -d "${document_root}" ]; then
        POMOBO_RELEASE_ROOT="${document_root}" docker compose -p "${project}" --profile release down -v --remove-orphans >/dev/null 2>&1 || true
    fi
    case "${temporary_root}" in
        "${TMPDIR:-/tmp}"/pomobo-release-test.*) rm -rf -- "${temporary_root}" ;;
        *) printf '%s\n' "Refusing to remove unexpected path: ${temporary_root}" >&2 ;;
    esac
}
trap cleanup EXIT INT TERM

mkdir -p "${document_root}"
docker compose run --rm --no-deps \
    --entrypoint unzip \
    --volume "$(dirname -- "${archive}"):/release-archive:ro" \
    --volume "${document_root}:/release-root" \
    app -q "/release-archive/$(basename -- "${archive}")" -d /release-root

test ! -e "${document_root}/.env"
test ! -e "${document_root}/_pomobo/.env"
test -f "${document_root}/cron.php"
test -s "${document_root}/favicon.ico"
test -f "${document_root}/pomobo-assets/icons/favicon-48.png"
test -f "${document_root}/pomobo-assets/icons/icon-192.png"
test -f "${document_root}/pomobo-assets/icons/icon-512.png"
test -f "${document_root}/pomobo-assets/icons/maskable-192.png"
test -f "${document_root}/pomobo-assets/icons/maskable-512.png"
test ! -e "${document_root}/icons" # reserved-path-regression
test -f "${document_root}/apple-touch-icon.png"
test -f "${document_root}/images/pomobo-logo.png"
test -f "${document_root}/pomobo-release.json"
test -f "${document_root}/_pomobo/pomobo-release.json"
test -f "${document_root}/_pomobo/VERSION"
test ! -e "${document_root}/_pomobo/node_modules"
test ! -e "${document_root}/_pomobo/tests"
test ! -e "${document_root}/_pomobo/database/database.sqlite"
test -f "${document_root}/_pomobo/vendor/autoload.php"
test -f "${document_root}/_pomobo/public/build/manifest.json" || test -f "${document_root}/build/manifest.json"
test -f "${document_root}/.htaccess"
test -f "${document_root}/_pomobo/.htaccess"

if [ ! -d "${repository_root}/node_modules/@playwright/test" ]; then
    docker compose run --rm --no-deps node npm ci
fi

export POMOBO_RELEASE_ROOT="${document_root}"
docker compose -p "${project}" --profile release up -d --build --wait --wait-timeout 180 release-app
if [ "${locale}" = en ]; then
    docker compose -p "${project}" --profile release run --rm \
        -e POMOBO_RELEASE_PHASE=install-en \
        -e POMOBO_EXPECTED_VERSION="${expected_version}" \
        release-e2e
else
    docker compose -p "${project}" --profile release run --rm \
        -e POMOBO_RELEASE_PHASE=install \
        -e POMOBO_EXPECTED_VERSION="${expected_version}" \
        release-e2e
    docker compose -p "${project}" --profile release restart release-app
    docker compose -p "${project}" --profile release up -d --wait --wait-timeout 180 release-app
    docker compose -p "${project}" --profile release run --rm \
        -e POMOBO_RELEASE_PHASE=persist \
        -e POMOBO_EXPECTED_VERSION="${expected_version}" \
        release-e2e
fi

test -f "${document_root}/_pomobo/storage/app/pomobo/installed.php"
test -f "${document_root}/_pomobo/storage/app/pomobo/pomobo.sqlite"
printf '%s\n' "Clean ${locale} release verification passed for $(basename -- "${archive}")."
