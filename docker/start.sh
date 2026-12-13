#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Configure Apache to listen on Render's dynamic PORT
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/:80>/:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure Laravel APP_KEY is a valid 32-byte base64 key
if [ -z "${APP_KEY:-}" ]; then
    export APP_KEY="$(php artisan key:generate --show)"
elif [[ "${APP_KEY}" != base64:* ]]; then
    export APP_KEY="base64:$(printf '%s' "${APP_KEY}" | openssl dgst -sha256 -binary | base64)"
fi

# Automatically wire Render PostgreSQL DATABASE_URL into Laravel
if [ -n "${DATABASE_URL:-}" ]; then
    export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
    export DB_URL="${DATABASE_URL}"
fi

# Ensure writable upload & storage folders exist
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache public/uploads/avatars public/uploads/banners
chown -R www-data:www-data storage bootstrap/cache public/uploads

php artisan config:clear

# Wait up to 30s for database readiness on initial deploy, then run migrations + seed
for i in $(seq 1 10); do
    if php artisan migrate --force; then
        break
    fi
    echo "Waiting for database... attempt ${i}/10"
    sleep 3
done

php artisan db:seed --force
php artisan config:cache
php artisan route:cache

exec apache2-foreground
