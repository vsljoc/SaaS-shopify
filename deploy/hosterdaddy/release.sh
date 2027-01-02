#!/usr/bin/env bash
# Run as studio, AFTER stopping its background services. Keep traffic in maintenance
# while uploading an update. Does not pull branches or modify your .env secrets.
set -Eeuo pipefail
cd /srv/studio/app
if [[ $(id -un) != studio ]]; then
    echo 'Run as the studio user, not root.' >&2
    exit 1
fi
exec 9>/srv/studio/deploy.lock
flock -n 9 || { echo 'Another release is running.' >&2; exit 1; }
test -s .env || { echo 'Configure .env first.' >&2; exit 1; }
test -f public/build/manifest.json || { echo 'Upload locally built public/build first.' >&2; exit 1; }
test ! -f public/hot || { echo 'Remove the development public/hot file.' >&2; exit 1; }
mkdir -p storage/app/public storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader --no-scripts
composer check-platform-reqs --no-dev
php8.3 artisan config:clear
php8.3 artisan package:discover --ansi
# Production must have real SMTP. A bare-IP staging test (APP_ENV=staging) logs mail instead.
if grep -qx 'APP_ENV=production' .env; then
    php8.3 artisan mail:check
else
    echo 'Not production: skipping the SMTP check.'
fi
php8.3 artisan down --retry=60
trap 'echo "Release failed. Maintenance stays ON. Fix the error and rerun; do not restart workers yet." >&2' ERR
php8.3 artisan migrate --force
php8.3 artisan sites:migrate
# Everybody has one account: what somebody still has in several old places is brought together. The site is in
# maintenance and was backed up just before. Who cannot be joined stays as they were, and the release goes on.
# Names stay out of the public log: the details are in the file.
if php8.3 artisan accounts:merge --really --force >storage/logs/accounts-merge.log 2>&1; then
    echo "::notice::Accounts joined: $(tail -n 1 storage/logs/accounts-merge.log)"
else
    echo "::warning::Accounts not all joined: $(tail -n 1 storage/logs/accounts-merge.log). See storage/logs/accounts-merge.log on the server."
fi
if [[ ! -L public/storage ]]; then
    php8.3 artisan storage:link
fi
# Template packs that came with this release go into the gallery. Templates already here stay as they are, hidden
# ones too. A pack that cannot be added does not stop the release.
if php8.3 artisan templates:import --missing >storage/logs/templates-import.log 2>&1; then
    echo "::notice::Templates: $(tail -n 1 storage/logs/templates-import.log)"
else
    echo "::warning::Not every template was added: $(tail -n 1 storage/logs/templates-import.log). See storage/logs/templates-import.log on the server."
fi
php8.3 artisan config:cache
php8.3 artisan view:cache
# Intentionally do not route:cache: this application has closure-based routes.
echo 'Release prepared. Restart its services, then run: php8.3 artisan up'
