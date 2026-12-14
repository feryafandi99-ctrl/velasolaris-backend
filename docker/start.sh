#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/:80/:${PORT}/g" /etc/apache2/sites-available/000-default.conf

php artisan config:clear
php artisan storage:link || true

MIGRATED=0
for i in 1 2 3; do
  if php artisan migrate --force; then
    MIGRATED=1
    break
  fi
  echo "Database not ready yet, retrying migrate ($i/3)..."
  sleep 3
done

if [ "$MIGRATED" -ne 1 ]; then
  echo "Failed to run database migrations after 3 attempts."
  exit 1
fi

php /var/www/html/docker/bootstrap-data.php

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground
