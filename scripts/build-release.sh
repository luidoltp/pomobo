#!/bin/sh
set -eu

repository_root="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
cd "${repository_root}"

commit="$(git rev-parse HEAD)"
short_commit="$(git rev-parse --short=12 HEAD)"
archive_version="${1:-dev-${short_commit}}"
case "${archive_version}" in
    *[!A-Za-z0-9._-]*|'') printf '%s\n' 'Release version contains unsupported characters.' >&2; exit 2 ;;
esac

runtime_version="${archive_version#v}"
case "${runtime_version}" in
    [0-9]*.[0-9]*.[0-9]*) ;;
    dev-[0-9a-f]*) ;;
    *) runtime_version="dev-${short_commit}" ;;
esac

if ! git diff --quiet; then
    printf '%s\n' 'Stage or revert all working-tree changes before building a release.' >&2
    exit 2
fi

temporary_root="$(mktemp -d "${TMPDIR:-/tmp}/pomobo-release.XXXXXX")"
standard="${temporary_root}/standard"
shared="${temporary_root}/shared"
dist="${repository_root}/dist"
epoch="$(git log -1 --format=%ct)"

cleanup() {
    case "${temporary_root}" in
        "${TMPDIR:-/tmp}"/pomobo-release.*) rm -rf -- "${temporary_root}" ;;
        *) printf '%s\n' "Refusing to remove unexpected path: ${temporary_root}" >&2 ;;
    esac
}
trap cleanup EXIT INT TERM

write_manifest() {
    destination="$1"
    package_type="$2"
    printf '%s\n' \
        '{' \
        '  "application": "pomobo",' \
        '  "manifest_format": 1,' \
        "  \"version\": \"${runtime_version}\"," \
        "  \"package_type\": \"${package_type}\"," \
        "  \"commit\": \"${commit}\"," \
        '  "minimum_updater_format": 1' \
        '}' > "${destination}"
}

mkdir -p "${standard}" "${shared}" "${dist}"
git checkout-index --all --prefix="${standard}/"
printf '%s\n' "${runtime_version}" > "${standard}/VERSION"
write_manifest "${standard}/pomobo-release.json" standard

docker compose run --rm --no-deps \
    --entrypoint composer \
    --volume "${standard}:/release" \
    app install \
    --working-dir=/release \
    --no-dev \
    --classmap-authoritative \
    --no-interaction \
    --prefer-dist \
    --no-progress \
    --no-scripts

docker compose run --rm --no-deps \
    --workdir /release \
    --volume "${standard}:/release" \
    node npm ci

docker compose run --rm --no-deps \
    --workdir /release \
    --volume "${standard}:/release" \
    node npm run build

rm -rf -- \
    "${standard}/.github" \
    "${standard}/docker" \
    "${standard}/node_modules" \
    "${standard}/tests" \
    "${standard}/resources/css" \
    "${standard}/resources/js" \
    "${standard}/resources/release"
rm -f -- \
    "${standard}/.dockerignore" \
    "${standard}/.env" \
    "${standard}/.npmrc" \
    "${standard}/AGENTS.md" \
    "${standard}/Dockerfile" \
    "${standard}/compose.yaml" \
    "${standard}/package.json" \
    "${standard}/package-lock.json" \
    "${standard}/phpstan.neon" \
    "${standard}/phpunit.xml" \
    "${standard}/phpunit.mariadb.xml" \
    "${standard}/playwright.config.ts" \
    "${standard}/vite.config.js"
find "${standard}/storage" "${standard}/bootstrap/cache" -type f ! -name '.gitignore' -delete
if find "${standard}" \( -name '.env' -o -name '*.sqlite' -o -name 'node_modules' \) -print -quit | grep -q .; then
    printf '%s\n' 'Forbidden runtime state remained in the release tree.' >&2
    exit 1
fi

mkdir -p "${shared}/_pomobo"
cp -a "${standard}/." "${shared}/_pomobo/"
cp -a "${standard}/public/." "${shared}/"
rm -rf -- "${shared}/_pomobo/public"
cp "${repository_root}/resources/release/shared-index.php" "${shared}/index.php"
cp "${repository_root}/resources/release/shared-root.htaccess" "${shared}/.htaccess"
cp "${repository_root}/resources/release/internal.htaccess" "${shared}/_pomobo/.htaccess"
write_manifest "${shared}/_pomobo/pomobo-release.json" shared-root
cp "${shared}/_pomobo/pomobo-release.json" "${shared}/pomobo-release.json"

standard_name="pomobo-${archive_version}.zip"
shared_name="pomobo-${archive_version}-shared-root.zip"

docker compose run --rm --no-deps \
    --entrypoint php \
    --volume "${temporary_root}:/release-work" \
    app /var/www/pomobo/scripts/create-release-zip.php \
    /release-work/standard \
    "/release-work/${standard_name}" \
    "${epoch}"

docker compose run --rm --no-deps \
    --entrypoint php \
    --volume "${temporary_root}:/release-work" \
    app /var/www/pomobo/scripts/create-release-zip.php \
    /release-work/shared \
    "/release-work/${shared_name}" \
    "${epoch}"

cp "${temporary_root}/${standard_name}" "${dist}/${standard_name}"
cp "${temporary_root}/${shared_name}" "${dist}/${shared_name}"
(
    cd "${dist}"
    sha256sum "${standard_name}" > "${standard_name}.sha256"
    sha256sum "${shared_name}" > "${shared_name}.sha256"
    sha256sum "${standard_name}" "${shared_name}" > SHA256SUMS.txt
)

printf '%s\n' "${dist}/${standard_name}"
printf '%s\n' "${dist}/${shared_name}"
