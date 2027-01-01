#!/usr/bin/env bash
# Run as root. Proves that the newest backup can be restored: checks its checksums, restores the database into a
# database of its own, counts what is in it, and drops that database again. Never touches the live database.
set -Eeuo pipefail
[[ $EUID -eq 0 ]] || { echo 'Run as root.' >&2; exit 1; }
exec 9>/run/lock/studio-backup.lock
flock -w 3600 9 || { echo 'A backup is still running.' >&2; exit 1; }
check="studio_restore_check_$(date -u +%s)"
made=no
note() {
    install -d -m 0755 /var/lib/studio-backup
    printf '{"at":"%s","ok":%s}\n' "$(date -u +%FT%TZ)" "$1" > /var/lib/studio-backup/check.json.new
    chmod 0644 /var/lib/studio-backup/check.json.new
    mv -f /var/lib/studio-backup/check.json.new /var/lib/studio-backup/check.json
}
# Only the database created below, under the name made above.
clean() { if [[ $made == yes ]]; then (cd / && runuser -u postgres -- dropdb --if-exists "$check"); fi; }
trap clean EXIT
trap 'note false; echo "This backup could NOT be restored. Look at it now." >&2' ERR

latest=$(find /var/backups/studio -mindepth 2 -maxdepth 2 -name COMPLETE -printf '%h\n' | grep -E '/[0-9]{8}T[0-9]{6}Z$' | sort | tail -1)
[[ -n $latest ]] || { echo 'There is no complete backup.' >&2; false; }
echo "Checking $latest"
(cd "$latest" && sha256sum --quiet -c SHA256SUMS)
tar -tzf "$latest/files.tar.gz" .env > /dev/null
cd /
runuser -u postgres -- createdb --owner=studio "$check"
made=yes
runuser -u postgres -- pg_restore --exit-on-error --no-owner --no-acl --role=studio --dbname="$check" < "$latest/database.dump"
people=$(runuser -u postgres -- psql -d "$check" -Atc 'select count(*) from public.users')
sites=$(runuser -u postgres -- psql -d "$check" -Atc 'select count(*) from public.tenants')
[[ $people -gt 0 ]] || { echo 'The restored database has no users.' >&2; false; }
note true
echo "Restored without errors: $people people, $sites sites."
