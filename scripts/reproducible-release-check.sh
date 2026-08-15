#!/bin/sh
set -eu

repository_root="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
cd "${repository_root}"
version="${1:-reproducible-check}"

./scripts/build-release.sh "${version}" >/dev/null
standard_first="$(sha256sum "dist/pomobo-${version}.zip" | cut -d ' ' -f 1)"
shared_first="$(sha256sum "dist/pomobo-${version}-shared-root.zip" | cut -d ' ' -f 1)"

./scripts/build-release.sh "${version}" >/dev/null
standard_second="$(sha256sum "dist/pomobo-${version}.zip" | cut -d ' ' -f 1)"
shared_second="$(sha256sum "dist/pomobo-${version}-shared-root.zip" | cut -d ' ' -f 1)"

test "${standard_first}" = "${standard_second}"
test "${shared_first}" = "${shared_second}"

printf '%s\n' "Reproducible standard archive: ${standard_second}"
printf '%s\n' "Reproducible shared-root archive: ${shared_second}"
