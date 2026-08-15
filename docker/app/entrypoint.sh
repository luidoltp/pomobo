#!/bin/sh
set -eu

if [ ! -f .env ]; then
    cp .env.example .env
fi

if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --prefer-dist
fi

mkdir -p database storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
if [ "${DB_CONNECTION:-}" = "sqlite" ]; then
    case "${DB_DATABASE:-}" in
        /*) mkdir -p "$(dirname "$DB_DATABASE")"
            touch "$DB_DATABASE" ;;
    esac
fi

touch database/database.sqlite

if ! grep -Eq '^APP_KEY=.+$' .env; then
    php artisan key:generate --force
fi

php artisan migrate --force

exec "$@"
