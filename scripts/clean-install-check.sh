#!/bin/sh
set -eu

repository="${1:-$(git remote get-url origin)}"
ref="${2:-main}"
temporary_root="$(mktemp -d "${TMPDIR:-/tmp}/pomobo-clean.XXXXXX")"
checkout="${temporary_root}/repository"
project="pomobo-clean-$$"

cleanup() {
    if [ -f "${checkout}/compose.yaml" ]; then
        (
            cd "${checkout}"
            docker compose -p "${project}" --profile e2e down -v --remove-orphans
        ) >/dev/null 2>&1 || true
    fi

    case "${temporary_root}" in
        "${TMPDIR:-/tmp}"/pomobo-clean.*) rm -rf -- "${temporary_root}" ;;
        *) printf '%s\n' "Refusing to remove unexpected path: ${temporary_root}" >&2 ;;
    esac
}
trap cleanup EXIT INT TERM

printf '%s\n' "Cloning ${repository} at ${ref} into ${checkout}"
git clone --no-local --branch "${ref}" --single-branch "${repository}" "${checkout}"
cd "${checkout}"

test ! -e .env
test ! -e vendor
test ! -e node_modules
test ! -e database/database.sqlite
test -f .env.example
test -f composer.lock
test -f package-lock.json

export POMOBO_UID="$(id -u)"
export POMOBO_GID="$(id -g)"
export POMOBO_APP_PORT=0

docker compose -p "${project}" up -d --build --wait --wait-timeout 180

test -f .env
test -f vendor/autoload.php
test -f database/database.sqlite
docker compose -p "${project}" exec -T app php artisan migrate:status --no-ansi
docker compose -p "${project}" exec -T app php -r     "exit(@file_get_contents('http://127.0.0.1:8000/up') === false ? 1 : 0);"
docker compose -p "${project}" exec -T app composer verify

docker compose -p "${project}" run --rm node npm ci
test -d node_modules
docker compose -p "${project}" run --rm node npm run build

docker compose -p "${project}" --profile e2e up -d --build --wait --wait-timeout 180 e2e-app
docker compose -p "${project}" --profile e2e run --rm e2e

test -z "$(git status --short)"
printf '%s\n' "Clean-install verification passed for $(git rev-parse HEAD)."
