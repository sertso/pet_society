#!/bin/sh
# Container entrypoint: migrate, load the catalog from config, cache config, then serve.
set -e
cd /app
# Render generates APP_KEY as plain base64 of 32 bytes; Laravel expects the base64: prefix.
case "$APP_KEY" in
  base64:*) ;;
  "") echo "APP_KEY is not set" >&2; exit 1 ;;
  *) export APP_KEY="base64:$APP_KEY" ;;
esac
php artisan migrate --force
php artisan db:seed --class=CatalogSeeder --force
php artisan config:cache
php artisan route:cache
exec frankenphp php-server --root public --listen ":${PORT:-8080}"
