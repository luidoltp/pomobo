#!/bin/sh
set -eu

repository_root="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
cd "${repository_root}"

for forbidden in .env .env.production .env.backup; do
    if git ls-files --error-unmatch "${forbidden}" >/dev/null 2>&1; then
        printf '%s\n' "Tracked production secret file: ${forbidden}" >&2
        exit 1
    fi
done

git check-ignore -q .env
git check-ignore -q storage/app/pomobo/installed.php

secret_pattern='-----BEGIN (RSA |OPENSSH |EC |DSA )?PRIVATE KEY-----|AKIA[A-Z0-9]{16}|(gh[pousr]|github_pat)_[A-Za-z0-9_]{20,}|sk-[A-Za-z0-9]{32,}'
if git grep -IEn -e "${secret_pattern}" -- . >/dev/null; then
    printf '%s\n' 'A tracked file matches a high-confidence secret pattern.' >&2
    git grep -IlE -e "${secret_pattern}" -- . >&2
    exit 1
fi

environment="$(
    APP_ENV=production APP_DEBUG=false php artisan about --only=environment --no-ansi
)"
printf '%s' "${environment}" | grep -q 'Environment.*production'
printf '%s' "${environment}" | grep -q 'Debug Mode.*OFF'

routes="$(APP_ENV=production APP_DEBUG=false php artisan route:list --json)"
for forbidden_route in _e2e telescope horizon _ignition; do
    if printf '%s' "${routes}" | grep -q "${forbidden_route}"; then
        printf '%s\n' "Production route list contains ${forbidden_route}." >&2
        exit 1
    fi
done

grep -q "throttle:login" routes/web.php
grep -q "throttle:api-token" routes/api.php
grep -q "test_login_is_rate_limited" tests/Feature/AuthenticationTest.php
grep -q "test_api_requests_are_rate_limited_per_token" tests/Feature/ApiTest.php
grep -q "SESSION_SECURE_COOKIE=true" docs/PRODUCTION.md
grep -q "APP_DEBUG=false" docs/PRODUCTION.md

printf '%s\n' 'Release security checks passed.'
