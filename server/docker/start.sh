#!/bin/sh
# Container entrypoint: migrate, load the catalog from config, cache config, then serve.
set -e
cd /app
# Hosts generate random secrets in different shapes. Laravel needs "base64:" + 32 bytes,
# so any other APP_KEY string is turned into one deterministically (same input, same key).
case "$APP_KEY" in
  base64:*) ;;
  "") echo "APP_KEY is not set" >&2; exit 1 ;;
  *) export APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_KEY"), true));')" ;;
esac
# Log where the database is (host only, never the password) to make setup problems visible.
php -r '$u = getenv("DB_URL") ?: getenv("DATABASE_URL"); echo $u ? "database host: ".parse_url($u, PHP_URL_HOST)."\n" : "WARNING: DB_URL / DATABASE_URL is not set\n";'
php artisan migrate --force
php artisan db:seed --class=CatalogSeeder --force
php artisan config:cache
php artisan route:cache
exec frankenphp php-server --root public --listen ":${PORT:-8080}"
