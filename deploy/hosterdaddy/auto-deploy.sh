#!/usr/bin/env bash
# Called by .github/workflows/deploy.yml over SSH as the studio user:
#   bash auto-deploy.sh <commit-sha>
# Expects the built frontend at /srv/studio/tmp/studio-build.tar.gz.
# Needs the sudo rule in studio-deploy.sudoers and /usr/local/sbin/studio-backup.
set -Eeuo pipefail
app=/srv/studio/app
build=/srv/studio/tmp/studio-build.tar.gz
services=(studio-worker@database studio-worker@provisioning studio-scheduler)
sha=${1:-}

[[ $(id -un) == studio ]] || { echo 'Run as the studio user.' >&2; exit 1; }
[[ $sha =~ ^[0-9a-f]{40}$ ]] || { echo 'Usage: auto-deploy.sh <40-char commit sha>' >&2; exit 1; }
test -s "$build" || { echo "Missing $build" >&2; exit 1; }

exec 8>/srv/studio/auto-deploy.lock
flock -n 8 || { echo 'Another deploy is running.' >&2; exit 1; }

cd "$app"
free_kb=$(df --output=avail -k /var/backups /srv/studio | tail -n +2 | sort -n | head -1)
(( free_kb > 5 * 1024 * 1024 )) || { echo 'Less than 5 GB free; clean old backups first.' >&2; exit 1; }

git fetch --quiet origin main
if [[ $(git rev-parse origin/main) != "$sha" ]]; then
    echo "origin/main has moved past $sha; the newer push will deploy it. Skipping."
    exit 0
fi
[[ $(git rev-parse --abbrev-ref HEAD) == main ]] || { echo 'Server checkout is not on main.' >&2; exit 1; }
git diff --quiet && git diff --cached --quiet || { echo 'Server checkout has local changes.' >&2; exit 1; }

phase=prepare
restore() {
    if [[ $phase == prepare ]]; then
        echo 'Deploy failed before migrating: restoring the previous release.' >&2
        sudo /usr/bin/systemctl start "${services[@]}" || true
        php8.3 artisan up || true
    else
        echo 'Deploy failed during release. Maintenance stays ON and workers stay stopped.' >&2
        echo 'Fix the error on the server, rerun release.sh, then start services and artisan up.' >&2
    fi
}
trap restore ERR

php8.3 artisan down --retry=60
sudo /usr/bin/systemctl stop "${services[@]}"
sleep 5
sudo /usr/local/sbin/studio-backup

phase=release
git merge --ff-only --quiet "$sha"
rm -rf public/build
tar -xzf "$build" -C public
rm -f "$build"
bash deploy/hosterdaddy/release.sh

sudo /usr/bin/systemctl reload php8.3-fpm
sudo /usr/bin/systemctl start "${services[@]}"
php8.3 artisan up
trap - ERR
echo "Deployed $sha"
