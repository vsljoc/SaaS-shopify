#!/usr/bin/env bash
# Run as root, by studio-domains.timer. Customers bring their own address; Studio checks that it is theirs and that it
# leads here. This script then gets a certificate for it and tells Nginx to answer.
# Installed as a root-owned copy: root never runs a file the studio user can change, and takes only names from the app.
set -Eeuo pipefail
umask 022
[[ $EUID -eq 0 ]] || { echo 'Run as root.' >&2; exit 1; }
exec 9>/run/lock/studio-domains.lock
flock -n 9 || exit 0

snippet=/etc/nginx/snippets/studio-app.conf
most=300
[[ -f $snippet ]] || { echo "Install $snippet first (README, section 11)." >&2; exit 1; }
install -d -m 0755 /var/www/studio-acme /etc/nginx/studio-domains /etc/nginx/studio-domains-off /var/lib/studio-domains

# When the app cannot answer, nothing changes.
cd /
names=$(runuser -u studio -- /usr/bin/php8.3 /srv/studio/app/artisan domains:leading-here --no-ansi) || { echo 'Studio did not answer; nothing was changed.' >&2; exit 1; }
# Plain host names only: this text ends up in an Nginx file and in a command.
is_host() { [[ ${#1} -le 253 && $1 =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])$ ]]; }
declare -A wanted=()
while IFS= read -r name; do
    if [[ -z $name ]]; then continue; fi
    if ! is_host "$name"; then echo 'Skipped a name that is not a plain host name.' >&2; continue; fi
    if (( ${#wanted[@]} < most )); then wanted[$name]=1; fi
done <<< "$names"

reload() {
    if nginx -t 2> /var/lib/studio-domains/nginx.log; then systemctl reload nginx; return 0; fi
    cat /var/lib/studio-domains/nginx.log >&2
    return 1
}
# Puts new.conf in place for one name, and the former file back when Nginx does not accept it.
# A file that is switched off is moved to studio-domains-off, never deleted.
put() {
    local name=${1:?} file
    file="/etc/nginx/studio-domains/$name.conf"
    if [[ -f $file ]] && cmp -s "$file" /var/lib/studio-domains/new.conf; then return 0; fi
    local had=no
    if [[ -f $file ]]; then cp "$file" /var/lib/studio-domains/old.conf; had=yes; fi
    cp /var/lib/studio-domains/new.conf "$file"
    if reload; then return 0; fi
    if [[ $had == yes ]]; then cp /var/lib/studio-domains/old.conf "$file"; else mv -f "$file" "/etc/nginx/studio-domains-off/$name.conf"; fi
    return 1
}
plain() {
    cat > /var/lib/studio-domains/new.conf <<CONF
server {
    listen 80;
    listen [::]:80;
    server_name $1;
    location ^~ /.well-known/acme-challenge/ { root /var/www/studio-acme; default_type text/plain; }
    location / { return 301 https://\$host\$request_uri; }
}
CONF
}

for name in "${!wanted[@]}"; do
    # An address another project on this server already answers is never taken over.
    if grep -rqwsF -- "$name" /etc/nginx/sites-enabled; then echo "$name is used in sites-enabled; skipped." >&2; continue; fi
    cert="/etc/letsencrypt/live/studio-site-$name"
    if [[ ! -s $cert/fullchain.pem ]]; then
        # A name that failed is tried again after an hour; the certificate authority limits attempts.
        if [[ -n $(find /var/lib/studio-domains -maxdepth 1 -name "$name.failed" -mmin -60) ]]; then continue; fi
        plain "$name"
        put "$name" || continue
        if ! certbot certonly --webroot -w /var/www/studio-acme --cert-name "studio-site-$name" -d "$name" --non-interactive --quiet; then
            touch "/var/lib/studio-domains/$name.failed"
            echo "No certificate for $name yet." >&2
            continue
        fi
    fi
    plain "$name"
    cat >> /var/lib/studio-domains/new.conf <<CONF
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    server_name $name;
    ssl_certificate $cert/fullchain.pem;
    ssl_certificate_key $cert/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    include $snippet;
}
CONF
    put "$name" || echo "Nginx refused the file of $name; the former one stays." >&2
done

# A name that no longer leads here stops being answered. Its certificate stays; README section 11 says how to remove it.
changed=no
for file in /etc/nginx/studio-domains/*.conf; do
    if [[ ! -e $file ]]; then continue; fi
    name=$(basename "$file" .conf)
    if [[ -z ${wanted[$name]:-} ]]; then
        mv -f "$file" "/etc/nginx/studio-domains-off/$name.conf"
        changed=yes
        echo "$name is no longer answered."
    fi
done
if [[ $changed == yes ]]; then reload; fi
