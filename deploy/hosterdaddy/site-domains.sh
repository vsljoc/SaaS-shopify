#!/usr/bin/env bash
# Run as root, by studio-domains.timer. Customers bring their own address; Studio checks that it is theirs and that it
# leads here. This script then gets a certificate for it and tells Nginx to answer.
# Installed as a root-owned copy: root never runs a file the studio user can change, and takes only names from the app.
#
# Made for many names: what goes wrong with one name is written down for that name, and the others go on.
set -Eeuo pipefail
umask 022
# Empty on a server. tests/Feature/SiteDomainsScriptTest.php puts a folder of its own here.
root=${STUDIO_DOMAINS_ROOT:-}
[[ $EUID -eq 0 || -n $root ]] || { echo 'Run as root.' >&2; exit 1; }
state=$root/var/lib/studio-domains
sites=$root/etc/nginx/studio-domains
off=$root/etc/nginx/studio-domains-off
certs=$root/etc/letsencrypt
webroot=$root/var/www/studio-acme
snippet=/etc/nginx/snippets/studio-app.conf
mkdir -p "$root/run/lock"
exec 9> "$root/run/lock/studio-domains.lock"
flock -n 9 || exit 0

most_new=${STUDIO_DOMAINS_NEW:-40} # New certificates in one run; the next run, five minutes later, goes on.
most_seconds=1200                  # No new request after this; studio-domains.service ends a run after 30 minutes.
[[ -f $root$snippet ]] || { echo "Install $snippet first (README, section 11)." >&2; exit 1; }
install -d -m 0755 "$webroot" "$sites" "$off" "$state" "$state/renewal-off"
rm -rf "$state/staged" "$state/old"
install -d -m 0755 "$state/staged" "$state/old"
: > "$state/report"

artisan() { runuser -u studio -- timeout -k 10 300 /usr/bin/php8.3 /srv/studio/app/artisan "$@" --no-ansi; }

# When the app cannot answer, or its list is cut short, nothing changes.
cd /
unchanged() { echo "$1; nothing was changed." >&2; exit 1; }
artisan domains:leading-here --count > "$state/names" || unchanged 'Studio did not answer'
total=$(sed -n 's/^total \([0-9]\{1,\}\)$/\1/p' "$state/names" | tail -n 1)
[[ -n $total && $(grep -cvE '^(total [0-9]+)?$' "$state/names" || true) -eq $total ]] || unchanged 'The list of Studio is not complete'

# Plain host names only: this text ends up in an Nginx file and in a command.
is_host() { [[ ${#1} -le 253 && $1 =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])$ ]]; }
declare -A wanted=()
while IFS= read -r name; do
    if [[ -z $name || $name == total\ * ]]; then continue; fi
    if is_host "$name"; then wanted[$name]=1; else echo 'Skipped a name that is not a plain host name.' >&2; fi
done < "$state/names"

# Written without starting a program for each name: there can be thousands.
plain() {
    echo "server {
    listen 80;
    listen [::]:80;
    server_name $1;
    location ^~ /.well-known/acme-challenge/ { root /var/www/studio-acme; default_type text/plain; }
    location / { return 301 https://\$host\$request_uri; }
}"
}
full() {
    plain "$1"
    echo "server {
    listen 443 ssl;
    listen [::]:443 ssl;
    server_name $1;
    ssl_certificate /etc/letsencrypt/live/studio-site-$1/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/studio-site-$1/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    include $snippet;
}"
}
has_cert() { [[ -s $certs/live/studio-site-$1/fullchain.pem && -s $certs/live/studio-site-$1/privkey.pem ]]; }
# Renewed 30 days ahead by Certbot. One that is about to end was not, so it is asked for here.
# Only those made more than 50 days ago are opened.
declare -A aged=()
while IFS= read -r file; do name=${file%/fullchain.pem}; aged[${name##*/studio-site-}]=1; done < <(find -L "$certs/live" -mindepth 2 -maxdepth 2 -path '*/studio-site-*/fullchain.pem' -mtime +50 2> /dev/null || true)
lasts() { [[ -z ${aged[$1]:-} ]] || openssl x509 -checkend 86400 -noout -in "$certs/live/studio-site-$1/fullchain.pem" > /dev/null 2>&1; }
# What happened to a name, for its owner to read in Studio (App\Services\SiteDomains::PROBLEMS).
tell() { echo "$1 $2" >> "$state/report"; }

accepts() { nginx -t 2> "$state/nginx.log"; }
reload() { systemctl reload nginx || { echo 'Nginx could not reload.' >&2; return 1; }; }

# One file whose certificate is gone stops all of Nginx from loading. Such a file waits for a new certificate.
for file in "$sites"/*.conf; do
    if [[ ! -e $file ]]; then continue; fi
    name=${file##*/} name=${name%.conf}
    if ! has_cert "$name" && [[ $(< "$file") == *'ssl_certificate '* ]]; then
        echo "The certificate of $name is gone; asking for a new one." >&2
        plain "$name" > "$file"
    fi
done
# Long names and many names need more room than Nginx takes by itself.
room=$root/etc/nginx/conf.d/studio-domains-room.conf
if [[ ! -e $room ]] && ! grep -rqsE '^[[:space:]]*server_names_hash_' "$root/etc/nginx/nginx.conf" "$root/etc/nginx/conf.d"; then
    install -d -m 0755 "$root/etc/nginx/conf.d"
    printf 'server_names_hash_max_size 16384;\nserver_names_hash_bucket_size 512;\n' > "$room"
    accepts || rm -f "$room"
fi
# Trouble in the file of another project is not the fault of these names.
accepts || { cat "$state/nginx.log" >&2; unchanged 'Nginx does not accept its settings as they are now'; }

# Puts the files in staged/ in place with one reload. When Nginx refuses them together, each is tried by itself: a refused
# one goes back to what it was, and the others stay.
undo() {
    if [[ -f $state/old/$1 ]]; then cp "$state/old/$1" "$sites/$1"; else rm -f "$sites/$1"; fi
}
apply() {
    local file base changed=()
    for file in "$state"/staged/*.conf; do
        if [[ ! -e $file ]]; then continue; fi
        base=${file##*/}
        if [[ -f $sites/$base && $(< "$file") == "$(< "$sites/$base")" ]]; then continue; fi
        if [[ -f $sites/$base ]]; then cp "$sites/$base" "$state/old/$base"; elif [[ -e $state/old/$base ]]; then rm -f "$state/old/$base"; fi
        changed+=("$base")
    done
    if (( ${#changed[@]} > 0 )); then
        printf '%s\0' "${changed[@]/#/$state/staged/}" | xargs -0 cp -t "$sites" --
        if ! accepts; then
            for base in "${changed[@]}"; do undo "$base"; done
            for base in "${changed[@]}"; do
                cp "$state/staged/$base" "$sites/$base"
                if ! accepts; then
                    cat "$state/nginx.log" >&2
                    echo "Nginx refused the file of ${base%.conf}." >&2
                    tell "${base%.conf}" refused
                    undo "$base"
                fi
            done
        fi
        reload || true
    fi
    find "$state/staged" -name '*.conf' -delete
}

# Names other projects on this server answer, also those with a wildcard. They are never taken over.
declare -A others=()
while IFS= read -r name; do others[$name]=1; done < <(
    find -L "$root/etc/nginx/sites-enabled" "$root/etc/nginx/conf.d" -type f ! -name 'studio-domains*' -exec sed 's/#.*//' {} + 2> /dev/null \
        | tr '\n;{}' ' \n\n\n' | sed -n 's/^[[:space:]]*server_name[[:space:]]\{1,\}//p' | tr -s '[:space:]"' '\n' | tr '[:upper:]' '[:lower:]' | sed '/^$/d' || true)
is_other() {
    local rest=$1
    if [[ -n ${others[$1]:-} || -n ${others[.$1]:-} ]]; then return 0; fi
    while [[ $rest == *.* ]]; do
        rest=${rest#*.}
        if [[ -n ${others[*.$rest]:-} || -n ${others[.$rest]:-} ]]; then return 0; fi
    done
    return 1
}

# A name that failed is tried again after 1, 2, 4 and then every 6 hours; the certificate authority limits attempts.
waits() {
    local file=$state/$1.failed times minutes
    if [[ ! -e $file ]]; then return 1; fi
    times=$(head -c 3 "$file" | tr -cd '0-9')
    times=$((10#${times:-1}))
    minutes=360
    if (( times < 4 )); then minutes=$((60 << (times > 0 ? times - 1 : 0))); fi
    [[ -n $(find "$file" -mmin "-$minutes") ]]
}
failed() {
    local file=$state/$1.failed times=0
    if [[ -e $file ]]; then times=$(head -c 3 "$file" | tr -cd '0-9'); times=$((10#${times:-1})); fi
    echo $(( times < 99 ? times + 1 : 99 )) > "$file"
    tell "$1" "$2"
    echo "No certificate for $1 yet ($2)." >&2
}

# First everything that has its certificate. Names without one only answer the question of the certificate authority.
ask=()
for name in "${!wanted[@]}"; do
    if is_other "$name"; then
        echo "$name is used by another project here; skipped." >&2
        tell "$name" used
        continue
    fi
    # It came back: Certbot renews it again.
    if [[ -f $state/renewal-off/studio-site-$name.conf && ! -e $certs/renewal/studio-site-$name.conf ]]; then
        mv "$state/renewal-off/studio-site-$name.conf" "$certs/renewal/studio-site-$name.conf"
    fi
    if has_cert "$name"; then full "$name" > "$state/staged/$name.conf"; else plain "$name" > "$state/staged/$name.conf"; fi
    if has_cert "$name" && lasts "$name"; then continue; fi
    if ! waits "$name"; then ask+=("$name"); fi
done
apply

# Names that never failed come first, so those that always fail cannot hold up a new one.
if (( ${#ask[@]} > 0 )); then
    mapfile -t ask < <(for name in "${ask[@]}"; do
        if [[ -e $state/$name.failed ]]; then echo "1 $name"; else echo "0 $name"; fi
    done | sort | cut -d' ' -f2)
fi
done_now=0
for name in ${ask[@]+"${ask[@]}"}; do
    if [[ -n $(find "$state" -maxdepth 1 -name paused -mmin -60) ]]; then echo 'The certificate authority asked us to wait; going on within the hour.' >&2; break; fi
    if (( done_now >= most_new || SECONDS > most_seconds )); then echo 'More names wait; the next run goes on.'; break; fi
    if [[ ! -f $sites/$name.conf ]]; then continue; fi # Nginx refused it above.
    done_now=$((done_now + 1))
    if timeout -k 10 180 certbot certonly --webroot -w "$webroot" --cert-name "studio-site-$name" -d "$name" --non-interactive --keep-until-expiring > "$state/certbot.log" 2>&1 < /dev/null && has_cert "$name"; then
        rm -f "$state/$name.failed"
        tell "$name" ok
        full "$name" > "$state/staged/$name.conf"
        # Not one reload for each name, and the first ones need not wait for the last.
        if (( done_now % 10 == 0 )); then apply; fi
        continue
    fi
    tail -n 5 "$state/certbot.log" >&2
    if grep -qi 'another instance of certbot' "$state/certbot.log"; then
        echo 'Certbot is busy; the next run goes on.' >&2
        break
    elif grep -qiE 'too many new orders|too many requests|service busy|rate limit.*(account|ip address)|max retries exceeded|failed to establish a new connection|temporary failure in name resolution|internal server error|no space left' "$state/certbot.log"; then
        # Not the fault of this name: all wait, and none is counted as failed.
        touch "$state/paused"
    elif grep -qiE 'too many|ratelimited' "$state/certbot.log"; then
        failed "$name" limited
    elif grep -qw 'CAA' "$state/certbot.log"; then
        failed "$name" caa
    elif grep -qiE 'dns problem|nxdomain|servfail|no valid (a|aaaa|ip)' "$state/certbot.log"; then
        failed "$name" dns
    elif grep -qiE 'unauthorized|invalid response|timeout|connection refused|error getting validation|connection reset' "$state/certbot.log"; then
        failed "$name" unreachable
    else
        failed "$name" failed
    fi
done
apply

# A name that no longer leads here stops being answered. Its certificate stays, and is not renewed until it comes back.
changed=no
for file in "$sites"/*.conf; do
    if [[ ! -e $file ]]; then continue; fi
    name=${file##*/} name=${name%.conf}
    if [[ -z ${wanted[$name]:-} ]]; then
        mv -f "$file" "$off/$name.conf"
        if [[ -f $certs/renewal/studio-site-$name.conf ]]; then mv -f "$certs/renewal/studio-site-$name.conf" "$state/renewal-off/"; fi
        rm -f "$state/$name.failed"
        changed=yes
        echo "$name is no longer answered."
    fi
done
if [[ $changed == yes ]] && accepts; then reload || true; fi

if [[ -s $state/report ]]; then artisan domains:certificates < "$state/report" || echo 'Studio did not take the report.' >&2; fi
