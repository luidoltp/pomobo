#!/bin/sh
set -eu

repository_root="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
source_archive="${1:-}"
if [ -z "${source_archive}" ] || [ ! -f "${source_archive}" ]; then
    printf '%s\n' 'Usage: self-update-check.sh SOURCE_ARCHIVE [INSTALLED_VERSION TARGET_VERSION [TARGET_ARCHIVE]]' >&2
    exit 2
fi
source_archive="$(CDPATH= cd -- "$(dirname -- "${source_archive}")" && pwd)/$(basename -- "${source_archive}")"
installed_version="${2:-1.0.0-test.1}"
target_version="${3:-1.0.0-test.2}"
target_archive="${4:-}"
case "${installed_version}${target_version}" in
    *[!A-Za-z0-9._-]*) printf '%s\n' 'Update versions contain unsupported characters.' >&2; exit 2 ;;
esac
if [ -n "${target_archive}" ]; then
    if [ ! -f "${target_archive}" ]; then
        printf '%s\n' 'The target archive does not exist.' >&2
        exit 2
    fi
    target_archive="$(CDPATH= cd -- "$(dirname -- "${target_archive}")" && pwd)/$(basename -- "${target_archive}")"
fi
temporary_root="$(mktemp -d "${TMPDIR:-/tmp}/pomobo-self-update.XXXXXX")"
document_root="${temporary_root}/www"
next_root="${temporary_root}/next"
next_archive="${target_archive:-${temporary_root}/pomobo-${target_version}-shared-root.zip}"
project="pomobo-self-update-$$"
epoch="$(git -C "${repository_root}" log -1 --format=%ct)"

cleanup() {
    if [ -d "${document_root}" ]; then
        POMOBO_RELEASE_ROOT="${document_root}" docker compose -p "${project}" --profile release down -v --remove-orphans >/dev/null 2>&1 || true
    fi
    case "${temporary_root}" in
        "${TMPDIR:-/tmp}"/pomobo-self-update.*) rm -rf -- "${temporary_root}" ;;
        *) printf '%s\n' "Refusing to remove unexpected path: ${temporary_root}" >&2 ;;
    esac
}
trap cleanup EXIT INT TERM

mkdir -p "${document_root}" "${next_root}"
docker compose run --rm --no-deps --entrypoint unzip \
    --volume "$(dirname -- "${source_archive}"):/release-archive:ro" \
    --volume "${document_root}:/release-root" \
    app -q "/release-archive/$(basename -- "${source_archive}")" -d /release-root
for manifest in "${document_root}/pomobo-release.json" "${document_root}/_pomobo/pomobo-release.json"; do
    sed -i -E "s/\"version\": \"[^\"]+\"/\"version\": \"${installed_version}\"/" "${manifest}"
done
printf '%s\n' "${installed_version}" > "${document_root}/_pomobo/VERSION"

if [ -z "${target_archive}" ]; then
    cp -a "${document_root}/." "${next_root}/"
    for manifest in "${next_root}/pomobo-release.json" "${next_root}/_pomobo/pomobo-release.json"; do
        sed -i -E "s/\"version\": \"[^\"]+\"/\"version\": \"${target_version}\"/" "${manifest}"
    done
    printf '%s\n' "${target_version}" > "${next_root}/_pomobo/VERSION"

    docker compose run --rm --no-deps \
        --entrypoint php \
        --volume "${temporary_root}:/release-work" \
        app /var/www/pomobo/scripts/create-release-zip.php \
        /release-work/next \
        /release-work/pomobo-${target_version}-shared-root.zip \
        "${epoch}"
fi

export POMOBO_RELEASE_ROOT="${document_root}"
docker compose -p "${project}" --profile release up -d --build --wait --wait-timeout 180 release-app
export POMOBO_UPDATE_FROM_VERSION="${installed_version}"
docker compose -p "${project}" --profile release run --rm -e POMOBO_RELEASE_PHASE=install release-e2e
docker compose -p "${project}" --profile release run --rm -e POMOBO_RELEASE_PHASE=persist release-e2e
legacy_icon_present=false
if [ -f "${document_root}/icons/icon-192.png" ]; then # reserved-path-regression
    legacy_icon_present=true
    chmod 0700 "${document_root}/icons" # reserved-path-regression
fi
docker compose -p "${project}" --profile release run --rm \
    --volume "${next_archive}:/tmp/pomobo-update.zip:ro" \
    -e POMOBO_RELEASE_PHASE=update \
    -e POMOBO_UPDATE_FROM_VERSION="${installed_version}" \
    -e POMOBO_UPDATE_TO_VERSION="${target_version}" \
    -e POMOBO_UPDATE_ARCHIVE=/tmp/pomobo-update.zip \
    release-e2e

docker compose run --rm --no-deps \
    --entrypoint sh \
    --volume "${next_archive}:/release-archive.zip:ro" \
    --volume "${document_root}:/release-root:ro" \
    app -eu -c '
        test "$(stat -c %a /release-root/pomobo-assets/icons)" = 755
        for asset in pomobo-assets/icons/icon-192.png pomobo-assets/icons/icon-512.png pomobo-assets/icons/maskable-192.png pomobo-assets/icons/maskable-512.png; do
            test "$(stat -c %a "/release-root/${asset}")" = 644
            expected="$(unzip -p /release-archive.zip "${asset}" | sha256sum | cut -d " " -f 1)"
            actual="$(sha256sum "/release-root/${asset}" | cut -d " " -f 1)"
            test "${expected}" = "${actual}"
        done
    '

grep -q "\"version\": \"${target_version}\"" "${document_root}/pomobo-release.json"
test -f "${document_root}/pomobo-assets/icons/icon-192.png"
if [ "${legacy_icon_present}" = true ]; then
    test -f "${document_root}/icons/icon-192.png" # reserved-path-regression
fi
test -f "${document_root}/_pomobo/storage/app/pomobo/installed.php"
test -f "${document_root}/_pomobo/storage/app/pomobo/pomobo.sqlite"
find "${document_root}/_pomobo/storage/app/pomobo/updates/backups" -type f -name 'pomobo-backup-*.zip' -print -quit | grep -q .
test ! -f "${document_root}/_pomobo/storage/app/pomobo/updates/state.json"
printf '%s\n' 'Shared-root self-update verification passed.'
