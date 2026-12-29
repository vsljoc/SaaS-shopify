#!/usr/bin/env bash
# Run as root. Back up ALL schemas, local uploads, and the encryption key (.env).
# For a consistent application snapshot: maintenance + stopped workers/scheduler.
set -Eeuo pipefail
umask 077
[[ $EUID -eq 0 ]] || { echo 'Run as root.' >&2; exit 1; }
exec 9>/run/lock/studio-backup.lock
flock -n 9 || { echo 'Backup already running.' >&2; exit 1; }
backup_dir="/var/backups/studio/$(date -u +%Y%m%dT%H%M%SZ)"
install -d -m 0700 "$backup_dir"
trap 'echo "Backup incomplete; do not use this directory for restore." >&2' ERR
runuser -u postgres -- pg_dump --format=custom --no-owner --no-acl studio > "$backup_dir/database.dump"
tar -C /srv/studio/app -czf "$backup_dir/files.tar.gz" .env storage
git -C /srv/studio/app rev-parse HEAD > "$backup_dir/revision.txt" 2>/dev/null || true
sha256sum "$backup_dir/database.dump" "$backup_dir/files.tar.gz" > "$backup_dir/SHA256SUMS"
touch "$backup_dir/COMPLETE"
echo "Backup saved: $backup_dir. Copy it off-server securely; it contains secrets."
