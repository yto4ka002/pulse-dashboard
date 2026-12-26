#!/bin/sh
set -e
cd /var/www/html

mkdir -p storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache database

[ -f .env ] || cp .env.example .env
[ -f database/database.sqlite ] || touch database/database.sqlite

if [ -z "${APP_KEY:-}" ] && ! grep -q "^APP_KEY=base64:" .env; then
  php artisan key:generate --force
fi

php artisan package:discover --ansi || true
php artisan migrate --force
[ "${DB_SEED:-false}" = "true" ] && php artisan db:seed --force

exec "$@"