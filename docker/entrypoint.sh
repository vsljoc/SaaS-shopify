#!/bin/sh
set -eu

php /var/www/html/docker/check-env.php

# The named storage volume is empty on first boot.
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ "${1:-}" = 'apache2-foreground' ]; then
    exec "$@"
fi

exec gosu www-data "$@"
