#!/bin/sh
set -eu

PORT="${PORT:-80}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/:80>/:\${PORT}>/" /etc/apache2/sites-available/000-default.conf

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php /usr/local/bin/smartxam-migrate
fi

php artisan optimize:clear
php artisan config:cache
php artisan view:cache
php artisan storage:link || true

exec apache2-foreground
