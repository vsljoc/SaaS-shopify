#!/usr/bin/env bash
# Run as root. Back up ALL schemas, local uploads, and the encryption key (.env).
# For a consistent application snapshot: maintenance + stopped workers/scheduler.
# The nightly run works while the site is open: the database is one consistent moment, uploads are a moment later.
#
# Optional /etc/studio-backup.conf (root only). Without it every backup is kept and nothing leaves this server:
#   KEEP=14                                     how many complete backups to keep; older ones are DELETED
#   OFFSITE_HOST=backup@other-server            copy every backup there, over SSH with root's key
#   OFFSITE_DIR=/backups/studio                 the folder there, which must exist
#   OFFSITE_KEY_FILE=/root/.secrets/studio-backup.key   a long password; the copy is locked with it
set -Eeuo pipefail
umask 077
[[ $EUID -eq 0 ]] || { echo 'Run as root.' >&2; exit 1; }
exec 9>/run/lock/studio-backup.lock
flock -n 9 || { echo 'Backup already running.' >&2; exit 1; }

KEEP='' OFFSITE_HOST='' OFFSITE_DIR='' OFFSITE_KEY_FILE=/root/.secrets/studio-backup.key
if [[ -f /etc/studio-backup.conf ]]; then . /etc/studio-backup.conf; fi
[[ $KEEP =~ ^([1-9][0-9]{0,3})?$ ]] || { echo 'KEEP in /etc/studio-backup.conf must be a number from 1.' >&2; exit 1; }
[[ $OFFSITE_DIR =~ ^(/[A-Za-z0-9._/-]+)?$ ]] || { echo 'OFFSITE_DIR must be a plain absolute folder.' >&2; exit 1; }

stamp=$(date -u +%Y%m%dT%H%M%SZ)
backup_dir="/var/backups/studio/$stamp"
size=0 copied=off
# Only what the platform owner sees on Platform, Activity. No secrets.
note() {
    install -d -m 0755 /var/lib/studio-backup
    printf '{"at":"%s","ok":%s,"bytes":%s,"offsite":"%s"}\n' "$(date -u +%FT%TZ)" "$1" "$size" "$copied" > /var/lib/studio-backup/last.json.new
    chmod 0644 /var/lib/studio-backup/last.json.new
    mv -f /var/lib/studio-backup/last.json.new /var/lib/studio-backup/last.json
}
trap 'note false; echo "Backup incomplete; do not use this directory for restore." >&2' ERR

install -d -m 0700 "$backup_dir"
runuser -u postgres -- pg_dump --format=custom --no-owner --no-acl studio > "$backup_dir/database.dump"
# While the site is open a file may change during the copy. tar says so with 1; anything above is a real error.
tar -C /srv/studio/app -czf "$backup_dir/files.tar.gz" .env storage || [[ $? -eq 1 ]]
runuser -u studio -- git -C /srv/studio/app rev-parse HEAD > "$backup_dir/revision.txt" 2>/dev/null || true
(cd "$backup_dir" && sha256sum database.dump files.tar.gz > SHA256SUMS)
touch "$backup_dir/COMPLETE"
size=$(du -sb "$backup_dir" | cut -f1)
echo "Backup saved: $backup_dir. It contains secrets."

# A failed copy does not fail the backup itself, but the platform owner sees it.
if [[ -n $OFFSITE_HOST && -n $OFFSITE_DIR ]]; then
    copied=failed
    if [[ ! -s $OFFSITE_KEY_FILE ]]; then
        echo "Put a long password in $OFFSITE_KEY_FILE first. Nothing was copied." >&2
    elif tar -C /var/backups/studio -cf - "$stamp" \
        | gpg --batch --quiet --symmetric --cipher-algo AES256 --pinentry-mode loopback --passphrase-file "$OFFSITE_KEY_FILE" -o - \
        | ssh -o BatchMode=yes -o ConnectTimeout=20 "$OFFSITE_HOST" "umask 077; cat > '$OFFSITE_DIR/studio-$stamp.part' && mv '$OFFSITE_DIR/studio-$stamp.part' '$OFFSITE_DIR/studio-$stamp.tar.gpg'"; then
        copied=ok
    else
        echo "The copy to $OFFSITE_HOST failed." >&2
    fi
fi

# Only when KEEP is set, and only complete backups with a name this script gives. Incomplete ones stay for you to look at.
if [[ -n $KEEP ]]; then
    while IFS= read -r old; do
        [[ $old =~ ^[0-9]{8}T[0-9]{6}Z$ ]] || continue
        rm -rf -- "/var/backups/studio/${old:?}"
        echo "Removed the old backup $old."
    done < <(find /var/backups/studio -mindepth 2 -maxdepth 2 -name COMPLETE -printf '%h\n' | sed 's|.*/||' | grep -E '^[0-9]{8}T[0-9]{6}Z$' | sort -r | tail -n "+$((KEEP + 1))")
fi
note true
