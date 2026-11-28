#!/bin/sh
set -e

cd /var/www/html

if [ "${RUN_BOOTSTRAP:-false}" = "true" ]; then
    php artisan storage:link --force || true
    php artisan package:discover --ansi || true

    if [ "${APP_OPTIMIZE:-false}" = "true" ]; then
        php artisan config:cache
        php artisan route:cache
        php artisan view:cache
        php artisan event:cache
    fi
fi

exec "$@"
