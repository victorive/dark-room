#!/bin/sh
set -eu

export SERVER_NAME=":${PORT:-8080}"

if [ -z "${APP_KEY:-}" ]; then
    if [ "${APP_ENV:-production}" = "production" ]; then
        echo "APP_KEY is required in production." >&2
        exit 1
    fi
    APP_KEY=$(php artisan key:generate --show)
    export APP_KEY
fi

php artisan migrate --force
php artisan optimize

# Idempotent: creates missing demo accounts only, never overwrites a password or role.
php artisan db:seed --force

# No cron or worker on free hosts: the scheduler runs inside the web container.
(while true; do php artisan schedule:work; sleep 5; done) &

exec "$@"
