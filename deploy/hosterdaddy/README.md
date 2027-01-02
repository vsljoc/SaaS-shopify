# HosterDaddy VPS4 deployment (Ubuntu 24.04, 4 GB RAM)

This profile runs Studio with Nginx, PHP 8.3 FPM, PostgreSQL, a private Redis
instance, two queue workers and one scheduler. It leaves the local Docker setup
unchanged. It is a small-production starting point, not a capacity guarantee.
Start with Studio and at most a few lightweight projects; monitor before adding more.
LLM calls use external APIs. Do not run an LLM or a LiveKit media server on this VPS.

The files are prepared locally; no server has been purchased or deployed. You need
SSH access, a domain, SMTP credentials, and your production payment/AI credentials.
Use an Ubuntu 24.04 Linux image, without a paid hosting panel. The instructions
below assume a fresh VPS and use `studio.example.com` as a placeholder.

## 1. Connect and prepare the fresh VPS

From PowerShell on your computer:

```powershell
ssh root@YOUR_SERVER_IP
```

Commands below are Linux Bash commands on the VPS unless marked otherwise.
Use the provider console if SSH has not been enabled. Configure an SSH key and
test a second login before disabling password login. Keep recovery-console access.

```bash
apt update
apt upgrade -y
apt install -y nginx postgresql postgresql-contrib redis-server git unzip acl \
  composer php8.3-cli php8.3-fpm php8.3-pgsql php8.3-xml php8.3-mbstring \
  php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath php8.3-redis \
  certbot python3-certbot-dns-cloudflare ufw
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw enable
useradd --create-home --home-dir /srv/studio --shell /bin/bash studio
chmod 750 /srv/studio
setfacl -m u:www-data:--x /srv/studio
install -d -o studio -g studio -m 700 /srv/studio/tmp
```

Do not open ports 5432, 6379, 6380, or PHP-FPM to the internet. If SSH uses a
nonstandard port, allow that port before enabling UFW. Apply equivalent rules in
the provider firewall, if available. Reboot if the OS update requests it.

Optional 2 GB emergency swap, only if `swapon --show` reports no existing swap
and `/swapfile` does not already exist:

```bash
fallocate -l 2G /swapfile
chmod 600 /swapfile
mkswap /swapfile
swapon /swapfile
printf '/swapfile none swap sw 0 0\n' >> /etc/fstab
```

Swap helps absorb short spikes; sustained swap use means reduce load or upgrade.

## 2. Upload the code and built frontend

Commit/review these deployment files and push them to your intended deployment
branch first. Do not commit `.env` or credentials. On the VPS:

```bash
sudo -u studio -H git clone --branch main https://github.com/vsljoc/SaaS-shopify.git /srv/studio/app
sudo -u studio -H git -C /srv/studio/app config core.fileMode false
```

The second line stops the permission changes below from counting as local edits,
which would otherwise make the automatic deploy (section 10) refuse to run. The
repository is public, so HTTPS needs no key; if you make it private, use the
deploy key below and the `git@github.com:` URL instead.

For a private repository, first create a key for the `studio` user and add its
public half in GitHub → repository → Settings → Deploy keys (read-only, no write):

```bash
install -d -o studio -g studio -m 700 /srv/studio/.ssh
sudo -u studio -H ssh-keygen -t ed25519 -N '' -f /srv/studio/.ssh/id_ed25519 -C studio-vps
sudo -u studio -H cat /srv/studio/.ssh/id_ed25519.pub
sudo -u studio -H ssh -o StrictHostKeyChecking=accept-new -T git@github.com
```

The last command should greet the repository and exit; then run the clone. Do not put an access token in the clone URL or shell history.

Build the frontend on your computer, keeping the 4 GB server free for requests.
Use Node 22.12+ (22 LTS) or another version supported by the project's Vite release.
In PowerShell, from the project folder at the same commit as the server:

```powershell
npm ci
npm run build
tar -czf studio-build.tar.gz -C public build
scp studio-build.tar.gz root@YOUR_SERVER_IP:/tmp/studio-build.tar.gz
```

On the VPS:

```bash
tar -xzf /tmp/studio-build.tar.gz -C /srv/studio/app/public
chown -R studio:www-data /srv/studio/app
find /srv/studio/app -type d -exec chmod 750 {} +
find /srv/studio/app -type f -exec chmod 640 {} +
install -d -o studio -g www-data -m 2770 /srv/studio/app/storage /srv/studio/app/bootstrap/cache
cp /srv/studio/app/deploy/hosterdaddy/.env.example /srv/studio/app/.env
chown studio:studio /srv/studio/app/.env
chmod 600 /srv/studio/app/.env
```

Never copy local `vendor`, `node_modules`, `public/hot`, or your development `.env`
to production. The build tar contains public assets only. For updates, do not
repeat the `.env` copy: preserve the existing production key and settings.

## 3. Create the PostgreSQL application database

```bash
sudo -u postgres createuser --pwprompt --no-superuser --no-createdb --no-createrole studio
sudo -u postgres createdb --owner=studio studio
sudo -u postgres psql -d studio -c 'REVOKE ALL ON DATABASE studio FROM PUBLIC; GRANT CONNECT, TEMPORARY ON DATABASE studio TO studio;'
sudo -u postgres psql -d studio -c 'REVOKE CREATE ON SCHEMA public FROM PUBLIC; GRANT ALL ON SCHEMA public TO studio;'
```

Enter a unique database password at the prompt and store it in `.env`.
The application owns this database so it can create tenant schemas; it does not
need PostgreSQL superuser or permission to create other databases. Keep PostgreSQL
listening on localhost (Ubuntu default). Use `ss -lntp` to verify.

For this small server, create `/etc/postgresql/16/main/conf.d/studio-small.conf`
(check the actual version with `pg_lsclusters` first):

```ini
shared_buffers = 128MB
work_mem = 4MB
maintenance_work_mem = 64MB
max_connections = 40
```

Restart PostgreSQL after adding the file. These are conservative starting values,
not hard total-memory limits. Changes to the shared database server affect all apps.

## 4. Configure the private Redis instance and environment

```bash
cp /srv/studio/app/deploy/hosterdaddy/redis.conf /etc/redis/studio.conf
chown root:redis /etc/redis/studio.conf
chmod 640 /etc/redis/studio.conf
nano /etc/redis/studio.conf
```

Replace `REPLACE_WITH_REDIS_PASSWORD` with a long random password (a password
manager can generate one). Enter the same password in `.env`; never paste it into
chat or commit it. This instance listens on localhost port 6380 and is Studio-only.

```bash
cp /srv/studio/app/deploy/hosterdaddy/studio-redis.service /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now studio-redis
nano /srv/studio/app/.env
```

Set the real `APP_URL`, `PLATFORM_DOMAIN`, database and Redis passwords, and all
SMTP fields. Use authenticated TLS SMTP on 587, or `MAIL_SCHEME=smtps` on 465 if
required by your provider. The sender must be verified by that mail provider.
Production deliberately refuses to boot with the log mailer or placeholder sender.
`mail:check` checks configuration, not actual delivery; test real email later.

Keep `APP_DEBUG=false`, host-only `SESSION_DOMAIN=null`, secure cookies and
`DB_QUEUE_RETRY_AFTER=180`. Redis cache tags are needed by tenancy. Both queue
connections use the central database; the retry interval exceeds the 120-second
AI answer job and the 150-second worker timeout.

Install PHP dependencies and generate the key for a **fresh installation only**:

```bash
sudo -u studio -H bash -c 'cd /srv/studio/app && composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader --no-scripts'
sudo -u studio -H bash -c 'cd /srv/studio/app && php8.3 artisan key:generate'
```

If migrating existing data, preserve its original `APP_KEY` instead. Existing
encrypted provider keys and other encrypted data cannot be read with a new key.
Never regenerate this key during updates. Keep an encrypted off-server copy.

## 5. Point your domain and issue wildcard HTTPS

Recommended layout:

| Address | Destination |
|---|---|
| `studio.yourdomain.com` | This platform |
| `*.studio.yourdomain.com` | Customer sites created by the platform |
| `project2.yourdomain.com` | Another independent project |

For automated wildcard certificates, this guide uses Cloudflare DNS. Add the
domain to Cloudflare and use its nameservers at your registrar. Add **DNS-only**
records, both pointing to the VPS IPv4: `A studio` and `A *.studio`.
Remove stale AAAA records unless IPv6 is correctly configured on your server.
Keep DNS-only initially: Nginx terminates TLS directly, so proxy trust changes
are unnecessary. Do not enable Cloudflare proxying without configuring trusted
proxy ranges and testing HTTPS/IP handling separately.

Create a Cloudflare API token limited to **Zone / DNS / Edit** for this zone.
Store it root-only:

```bash
install -d -m 700 /root/.secrets
install -m 600 /dev/null /root/.secrets/cloudflare.ini
nano /root/.secrets/cloudflare.ini
```

File contents:

```ini
dns_cloudflare_api_token = YOUR_RESTRICTED_TOKEN
```

Issue a certificate (substitute your real host and email):

```bash
certbot certonly --dns-cloudflare \
  --dns-cloudflare-credentials /root/.secrets/cloudflare.ini \
  --dns-cloudflare-propagation-seconds 60 \
  --cert-name studio -d studio.yourdomain.com -d '*.studio.yourdomain.com' \
  --email YOU@YOURDOMAIN.COM --agree-tos
install -d /etc/letsencrypt/renewal-hooks/deploy
printf '#!/bin/sh\n/usr/sbin/nginx -t && /bin/systemctl reload nginx\n' > /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
chmod 750 /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
systemctl enable --now certbot.timer
certbot renew --dry-run
```

The restricted token must remain available for renewal. A wildcard covers one
subdomain level only. Customers' own domains get their certificates from section 11. Another DNS provider needs its corresponding Certbot
DNS plugin; HTTP challenges cannot issue wildcard certificates.

## 6. Install services and perform the first release

```bash
cp /srv/studio/app/deploy/hosterdaddy/php-fpm.conf /etc/php/8.3/fpm/pool.d/studio.conf
php-fpm8.3 -t
systemctl reload php8.3-fpm
cp /srv/studio/app/deploy/hosterdaddy/studio-worker@.service /etc/systemd/system/
cp /srv/studio/app/deploy/hosterdaddy/studio-scheduler.service /etc/systemd/system/
systemctl daemon-reload
sudo -u studio -H bash /srv/studio/app/deploy/hosterdaddy/release.sh
```

The script installs locked dependencies, checks SMTP configuration, migrates the
central database **and existing active tenant schemas**, links uploads, adds template
packs that are not in the gallery yet (`templates:import --missing`) and caches
configuration/views. It deliberately leaves maintenance mode on. It does not seed
development users or overwrite your production environment. If it fails, fix the
reported error and rerun before starting services.

Ensure Nginx can read assets and public uploads while other project users cannot
read Studio secrets. Runtime storage directories inherit the web-readable group:

```bash
chown -R studio:www-data /srv/studio/app/storage /srv/studio/app/bootstrap/cache
find /srv/studio/app/storage /srv/studio/app/bootstrap/cache -type d -exec chmod 2770 {} +
chmod 600 /srv/studio/app/.env
sudo -u studio -H bash -c 'cd /srv/studio/app && php8.3 artisan platform:bootstrap-admin YOU@YOURDOMAIN.COM'
```

The administrator command prompts for a name and hidden password, asks for
confirmation and creates a verified first super admin. It refuses an existing
email or an existing super admin. Run it only for a fresh installation; when
restoring data, use the existing account. Do not run `DatabaseSeeder` or
`DevAccountsSeeder` in production.

Enable the Nginx site only after the certificate exists:

```bash
cp /srv/studio/app/deploy/hosterdaddy/nginx.conf /etc/nginx/sites-available/studio
nano /etc/nginx/sites-available/studio
# Replace both occurrences of studio.example.com and its wildcard with your host.
ln -s /etc/nginx/sites-available/studio /etc/nginx/sites-enabled/studio
nginx -t
systemctl reload nginx
systemctl enable --now studio-worker@database studio-worker@provisioning studio-scheduler
sudo -u studio -H bash -c 'cd /srv/studio/app && php8.3 artisan up'
```

### Sign-in for AI apps

AI apps read under `/.well-known/` where to sign in. A server set up before this was added blocks that address, and a
deploy does not change nginx. Add this line to `/etc/nginx/sites-available/studio`, above `location ~ /\. { deny all; }`:

```nginx
location ^~ /.well-known/ { try_files $uri /index.php?$query_string; }
```

Then run `nginx -t` and `systemctl reload nginx`. To check, `curl https://YOUR_HOST/.well-known/oauth-authorization-server`
answers with JSON while *Connect AI* is switched on, and never with 403.

Nginx serves only `public/` and only executes `index.php`; uploaded PHP files are
not executable. Keep the dedicated FPM pool user `studio`; do not add other app
users to the `studio` or `www-data` groups. The existing default Nginx site can
remain for unmatched hosts; disable it if desired on a fresh server.

## 7. Verify before inviting users

```bash
curl --fail --show-error https://studio.yourdomain.com/up
systemctl status studio-redis studio-worker@database studio-worker@provisioning studio-scheduler --no-pager
sudo -u studio -H bash -c 'cd /srv/studio/app && php8.3 artisan migrate:status && php8.3 artisan schedule:list && php8.3 artisan queue:failed'
free -h
df -h
```

Then test in a browser:

1. Log in as the super admin, configure plans/templates and the LLM provider key.
2. Register a normal user and verify actual verification/password-reset delivery.
3. Create and publish a site; verify its subdomain, image upload and editor save.
4. Test knowledge upload, publication, playground and embedded chat from a different
   allowed website domain. Verify credit deduction and usage history.
5. Test payment webhooks with provider test credentials before accepting money.
6. Check knowledge extraction, reminders and pending queues actually complete.

`/up` proves Laravel boots; it does not verify SMTP, payments, AI or every database
operation. TLS/SMTP/API delivery cannot be verified locally without your server
and credentials. Configure external uptime monitoring and inspect failed jobs.

Logs and troubleshooting:

```bash
journalctl -u studio-worker@database -u studio-worker@provisioning -u studio-scheduler --since '30 minutes ago'
tail -n 100 /var/log/nginx/studio.error.log
ls /srv/studio/app/storage/logs
```

If cache writes fail, inspect `journalctl -u studio-redis`: the 128 MB cache limit
rejects writes instead of evicting locks. Investigate usage before increasing it.
The queue workers also have memory limits and restart automatically. Don't run
another cron scheduler or duplicate these workers through a hosting panel.

## 8. Back up, update and recover

Before updates, create a consistent backup with traffic paused and background
services stopped. This creates a brief maintenance window:

```bash
sudo -u studio -H bash -c 'cd /srv/studio/app && php8.3 artisan down --retry=60'
systemctl stop studio-scheduler studio-worker@database studio-worker@provisioning
# Allow in-flight HTTP requests to finish (up to 180 seconds) before the backup.
bash /srv/studio/app/deploy/hosterdaddy/backup.sh
```

The root-only backup contains a PostgreSQL custom dump of **all tenant schemas**,
the storage directory, and `.env` including APP_KEY. Only directories with a
`COMPLETE` marker represent successful backups. Copy the backup off-server over
SSH to protected/encrypted storage, or let the script do it (below). Backups on the same VPS do not protect against
server loss. Monitor disk space: without `KEEP` (below) no backup is ever deleted.

### Every night, by itself

```bash
install -m 750 -o root -g root /srv/studio/app/deploy/hosterdaddy/backup.sh /usr/local/sbin/studio-backup
install -m 750 -o root -g root /srv/studio/app/deploy/hosterdaddy/restore-check.sh /usr/local/sbin/studio-restore-check
cp /srv/studio/app/deploy/hosterdaddy/studio-{backup,restore-check}.{service,timer} /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now studio-backup.timer studio-restore-check.timer
systemctl start studio-backup && studio-restore-check
```

The backup runs at 21:30 UTC while the site stays open: the database is one consistent
moment, uploads are copied a moment later. Every Saturday the newest backup is restored
into a database of its own, counted and dropped again; it needs free disk space of the
size of your database. Both results are shown in Studio under *Activity* of the platform.

Settings are in `/etc/studio-backup.conf` (owner root, mode 600), all optional:

```bash
KEEP=14                                  # older complete backups are deleted for good
OFFSITE_HOST=backup@other-server         # copy each backup to another server
OFFSITE_DIR=/backups/studio              # a folder that exists there
OFFSITE_KEY_FILE=/root/.secrets/studio-backup.key
```

For the copy, install `gpg`, put a long random password in the key file (mode 600) and
**keep it somewhere else too**: without it nobody can open the copy. Root's SSH key must be
allowed on the other server, and its host key accepted once. To open a copy:
`gpg --decrypt studio-DATE.tar.gpg | tar -x`. Old copies over there are yours to remove.

Update code while maintenance is on and workers are stopped:

```bash
sudo -u studio -H bash -c 'cd /srv/studio/app && git pull --ff-only'
# Upload/extract public/build from this SAME commit, as in step 2.
chown -R studio:www-data /srv/studio/app/public/build
sudo -u studio -H bash /srv/studio/app/deploy/hosterdaddy/release.sh
systemctl reload php8.3-fpm
systemctl start studio-worker@database studio-worker@provisioning studio-scheduler
sudo -u studio -H bash -c 'cd /srv/studio/app && php8.3 artisan up'
```

For a backup without an update, restart these services and run `artisan up` after
copying the backup. If release fails, leave services stopped and maintenance on.
Do not use `migrate:fresh`, `db:wipe`, or blind migration rollback on real data.

Rehearse restoration on an isolated server, without live mail/payment/AI keys.
Verify checksums (`sha256sum -c SHA256SUMS`), create a **new empty** database owned
by `studio`, and restore with:

```bash
sudo -u postgres createdb --owner=studio studio_restore
sudo -u postgres pg_restore --exit-on-error --no-owner --no-acl --role=studio \
  --dbname=studio_restore /PATH/TO/database.dump
```

The postgres user must be able to read that dump; for root-only backup folders,
pipe it instead: `cat /PATH/TO/database.dump | sudo -u postgres pg_restore
--exit-on-error --no-owner --no-acl --role=studio --dbname=studio_restore`.
Restore `files.tar.gz` into the matching code version, correct ownership and `.env`
permissions, and point `DB_DATABASE` at the restored database. Keep the original
APP_KEY. Rebuild cached config before restarting. Do not run an isolated rehearsal
against real production webhooks or users. Code rollback alone is insufficient
after incompatible schema changes; recover the matching database, files and code.

### Moving existing local sites instead of starting empty

Export the whole local PostgreSQL application database with `pg_dump -Fc`, not
only its `public` schema. Transfer all `storage/` content (including tenant
directories) and preserve APP_KEY. Restore into the empty VPS database **before**
the first release, then run migrations. Update the production host in `.env`.
Existing domain mappings/payment callback URLs may require review. Never upload
your development `.env` wholesale or copy local dev credentials into production.
Keep the original local data until the deployed migration has been validated.

## 9. Run your other projects on the same server

Use one Nginx installation on ports 80/443. Each project gets its own Unix user,
folder, database role/database, runtime process, domain and certificate. Do not
give another project Studio's database credentials, storage directory or APP_KEY.

### Another PHP/Laravel project

1. Create `project2` with home `/srv/project2` and code `/srv/project2/app`, following
   the same user/permissions pattern. Grant Nginx traversal with ACL, not membership
   in the project group. Keep `.env` mode 600. Use that app's required PHP version.
2. Create a PostgreSQL role/database `project2`, without superuser/CREATEDB/CREATEROLE.
   Revoke PUBLIC database access as in step 3. Never reuse the `studio` role.
3. Copy the FPM pool with `[project2]`, user/group `project2`, socket
   `/run/php/php8.3-fpm-project2.sock`, and private temp `/srv/project2/tmp`.
   Start with `pm.max_children=1` and 128–256 MB PHP memory for a lightweight app.
4. Add an Nginx site with `project2.yourdomain.com`, root
   `/srv/project2/app/public`, its FPM socket and its own certificate path.
   Issue a certificate using `--cert-name project2 -d project2.yourdomain.com`.
   Remove the Studio wildcard from this project's server blocks.
5. Give it its own worker/scheduler services only if needed. Do not copy Studio's
   `provisioning` connection into an unrelated app. Use unique cookie/cache names.
   If it needs Redis, use another private instance/port/password and memory limit;
   merely changing Redis key prefixes is not isolation from another app's flush.
6. Run `php-fpm8.3 -t` and `nginx -t`, reload services, and test both projects.

### A Node.js or Python app

Run it as `project2` under systemd on **127.0.0.1:3001**, not a public interface.
Install its locked dependencies and build as its own user. Use a service file
like the provided `project2.service.example`, adjusting the executable/start
command to that framework. Nginx can reverse proxy the domain using
`project2.nginx.example`; replace the host, issue its certificate, enable the
site, test Nginx and reload. For a third app use port 3002 and a different user.
Configure the framework to trust only this local proxy when needed.

The example is HTTP-only upstream; add the framework's required WebSocket proxy
settings if it uses WebSockets. Never expose a development server/debugger.
Static sites need only a separate Nginx document root and certificate, no worker.

### Capacity and isolation limits

Studio is configured for three concurrent PHP requests, two queue processes and
one scheduler. AI requests may occupy a PHP process while waiting for a provider.
The database, OS, Redis and PHP opcode cache also consume RAM. Other projects
share the same CPU/disk, so one busy app can still slow the others. Separate users
help isolate files, but this is not a hostile multi-tenant sandbox. Do not give
untrusted customers server access. Use separate VPSs/containers for untrusted code.

Watch RAM, swap, queue latency, disk, and HTTP response time. Build assets on your
computer/CI, build one project at a time, and upgrade to 8 GB if memory stays above
roughly 80%, swap remains busy, or jobs/requests queue up. Backups and system-wide
PHP/PostgreSQL upgrades need maintenance planning across all projects.

## 10. Automatic deploys from `main` (GitHub Actions)

After the first manual release works (sections 1–7), every push or merge to `main`
runs `.github/workflows/deploy.yml`. It first runs every test on PHP 8.3 and PostgreSQL
(`tests.yml`, which also runs for other branches and pull requests); when one fails,
nothing is deployed. Then it builds the frontend on GitHub, uploads it,
and runs `auto-deploy.sh` on the VPS, which: turns maintenance on, stops workers,
takes a backup, fast-forwards to the pushed commit, runs `release.sh`, restarts
services and turns maintenance off. If it fails before migrating, the previous
release comes back up; if it fails during release, the site stays in maintenance
for you to fix (see section 8). Each deploy adds a backup in `/var/backups/studio`;
the deploy refuses to run with under 5 GB free, so set `KEEP` (section 8) or prune old copies.

On the VPS, as root:

```bash
install -m 750 -o root -g root /srv/studio/app/deploy/hosterdaddy/backup.sh /usr/local/sbin/studio-backup
install -m 440 /srv/studio/app/deploy/hosterdaddy/studio-deploy.sudoers /etc/sudoers.d/studio-deploy
visudo -c
```

Re-run the first line whenever `backup.sh` changes. The sudo rule only allows the
exact service commands and that root-owned copy, never a file `studio` can edit.

Create a separate key that GitHub uses to log in as `studio` (on your computer,
PowerShell):

```powershell
ssh-keygen -t ed25519 -N '""' -f "$HOME\.ssh\studio_github_deploy" -C github-actions-deploy
```

Append the **.pub** file's line to `/srv/studio/.ssh/authorized_keys` on the VPS,
prefixed with `no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty `
(owner `studio`, mode 600, folder mode 700). Then, still on your computer:

```powershell
ssh-keyscan -t ed25519 YOUR_SERVER_IP
```

In GitHub → repository → Settings → Environments, create `production` (optionally
require your approval), and add these environment secrets:

| Secret | Value |
|---|---|
| `VPS_HOST` | Server IP or hostname |
| `VPS_SSH_KEY` | Full contents of the private `studio_github_deploy` file |
| `VPS_KNOWN_HOSTS` | The line printed by `ssh-keyscan` (check its fingerprint against the server's own `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub`) |
| `VPS_PORT` | Only if SSH is not on port 22 |

Optionally add an environment **variable** `APP_URL` (e.g. `https://studio.yourdomain.com`)
so the workflow checks `/up` after deploying. Then delete the private key file from
your computer, and test with Actions → Deploy to VPS → Run workflow.

## 11. Customers' own addresses

Customers can bring a domain (*Domains*, or *Address and publishing* of a site). They prove
it once with a TXT record; A records for `*` and `@` lead it here. Each address under it can
then open a site, a store or a booking page. The script below gets a certificate for every
address in use and tells Nginx to answer; booking pages need nothing extra. Set `SITE_SERVER_IPS` in `.env`
to the public IPv4 of this server, and rebuild the config cache. As root:

```bash
install -m 644 -o root -g root /srv/studio/app/deploy/hosterdaddy/studio-app.snippet.conf /etc/nginx/snippets/studio-app.conf
install -m 750 -o root -g root /srv/studio/app/deploy/hosterdaddy/site-domains.sh /usr/local/sbin/studio-domains
install -d -m 755 /etc/nginx/studio-domains
echo 'include /etc/nginx/studio-domains/*.conf;' > /etc/nginx/conf.d/studio-domains.conf
nginx -t && systemctl reload nginx
cp /srv/studio/app/deploy/hosterdaddy/studio-domains.{service,timer} /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now studio-domains.timer
journalctl -u studio-domains --since '10 minutes ago'
```

Certbot needs an account first; section 5 made one. Test with one domain of your own before
you offer this to customers. An address that another project in `sites-enabled` answers is
never taken over. When a domain no longer leads here, its file moves to
`/etc/nginx/studio-domains-off` and its renewal to `/var/lib/studio-domains/renewal-off`;
both come back with the domain.
Run the two `install` lines again whenever those files change: a deploy does not replace
the copies root runs.

The number of domains has no limit. One run asks for up to 40 new certificates, and the next
run five minutes later goes on. What goes wrong with one domain is written down for that
domain and shown to its owner under *Domains*; the others go on. To see what happens:

| Look at | For |
|---|---|
| `journalctl -u studio-domains --since today` | what each run did |
| `/var/lib/studio-domains/NAME.failed` | a domain that waits 1, 2, 4, then 6 hours; delete the file to try at once |
| `/var/lib/studio-domains/paused` | Let's Encrypt is away or asked us to wait; all go on after an hour |
| `/var/lib/studio-domains/nginx.log` | why Nginx refused its settings |

## References

- [Laravel production deployment](https://laravel.com/docs/13.x/deployment)
- [Certbot Cloudflare DNS plugin and token permissions](https://certbot-dns-cloudflare.readthedocs.io/en/stable/)
- [Node.js downloads](https://nodejs.org/en/download)
- [HosterDaddy monthly plans](https://www.hosterdaddy.in/)
