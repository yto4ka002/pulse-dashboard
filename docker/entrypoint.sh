#!/bin/sh
set -eu
cd /var/www/html
umask 077

# The scheduler starts only after the web container has initialized this volume.
key=/var/lib/pulse/app-key
if [ ! -s "$key" ]; then
    php -r 'echo "base64:", base64_encode(random_bytes(32));' > "$key.tmp"
    mv "$key.tmp" "$key"
fi
APP_KEY=$(cat "$key")
export APP_KEY
php artisan package:discover --no-interaction

if [ "${3:-}" = "serve" ]; then
    touch "$DB_DATABASE"
    php artisan migrate --force --no-interaction
    if [ "${DASHBOARD_DEMO:-false}" = true ] && [ ! -f /var/lib/pulse/demo-seeded ]; then
        php artisan db:seed --force --no-interaction
        touch /var/lib/pulse/demo-seeded
    fi
fi
exec "$@"
