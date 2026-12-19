# Setting up Studio (SaaS-shopify) on another computer

Studio is a Laravel 13 multi-tenant site builder: owners make online stores and websites on
their own sub-address (`kora.localhost:8010`), PostgreSQL keeps one schema per site.

You need two things:

1. **The code**, from GitHub: `vsljoc/SaaS-shopify`, branch `vishal` (main, vishal and
   design-system-ui carry the same code).
2. **The setup files zip** (`SaaS-shopify-setup-files.zip`), only if you want the same sites,
   templates, products, orders and pictures as the computer it came from. Without it you start
   with fresh demo data from the seeders (step 7, option A).

```
SaaS-shopify-setup-files.zip
├── SETUP.md                      this file
├── env/.env.setup                settings of the original computer, every secret left blank
├── data/saas_shopify.sql         the whole database: platform tables and every site's schema
└── files/
    ├── storage-app-public/       uploaded pictures (sites/…/media, templates/…)  → storage/app/public
    └── public-build/             built CSS/JS (optional, `npm run build` makes it) → public/build
```

The zip holds no passwords or keys. Copy `DB_PASSWORD`, `APP_KEY` and the `DEV_*` passwords
yourself from the old computer's `.env` if you want them to stay the same (see step 4).

---

## 1. Install the tools

| Tool | Version | Notes |
|---|---|---|
| PHP | 8.3 or newer (tested 8.4) | XAMPP 8.3+/8.4 is fine on Windows |
| PHP extensions | `pdo_pgsql`, `pgsql`, `gd` (with WebP), `mbstring`, `intl`, `zip`, `bcmath`, `fileinfo`, `openssl`, `curl` | |
| Composer | 2.x | https://getcomposer.org |
| Node.js | 22 LTS (20.19+ works) | for Vite |
| PostgreSQL | 15 or newer (tested 18) | https://www.postgresql.org/download |
| Git | any | |
| Browser | Chrome or Edge | they open `*.localhost` addresses with no extra setup |

**Windows + XAMPP, PHP extensions:** open `C:\xampp\php\php.ini`, make sure these lines have no
`;` in front, then restart any open terminal:

```ini
extension=pgsql
extension=pdo_pgsql
extension=gd
extension=intl
extension=zip
extension=mbstring
extension=fileinfo
extension=openssl
extension=curl
```

Check: `php -m` must list `pdo_pgsql`, `pgsql` and `gd`.

## 2. Get the code

```powershell
cd C:\xampp\htdocs
git clone https://github.com/vsljoc/SaaS-shopify.git
cd SaaS-shopify
git checkout vishal
```

## 3. Create the database

Open **SQL Shell (psql)** or pgAdmin as the `postgres` superuser and run (choose your own
password):

```sql
CREATE ROLE saas_app LOGIN PASSWORD 'choose-a-strong-password';
CREATE DATABASE saas_shopify OWNER saas_app;
-- Only for running the automated tests (step 10):
CREATE DATABASE saas_shopify_test OWNER saas_app;
```

The app creates a schema per site inside `saas_shopify`, so `saas_app` must own the database.

## 4. Create `.env`

Copy the template from the zip (or `.env.example` from the code) to the project root as `.env`:

```powershell
copy <unzipped folder>\env\.env.setup .env
```

Then fill in:

| Key | Value |
|---|---|
| `APP_KEY` | run `php artisan key:generate` after step 5 (or paste the old computer's key) |
| `APP_URL` | `http://localhost:8010` (keep port 8010 unless you change step 8) |
| `PLATFORM_DOMAIN` | `localhost` (sites open at `<slug>.localhost:8010`) |
| `DB_HOST`, `DB_PORT` | `127.0.0.1`, `5432` (the original computer used `5433`) |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `saas_shopify`, `saas_app`, the password from step 3 |
| `DEV_OWNER_EMAIL`, `DEV_OWNER_PASSWORD` | a store owner account for local use |
| `DEV_SUPER_ADMIN_EMAIL`, `DEV_SUPER_ADMIN_PASSWORD` | the platform super admin (Platform console: plans, templates, Studio shipping rates) |
| `MAIL_*` | leave `MAIL_MAILER=log` locally (emails go to `storage/logs/laravel.log`) |

> **Keep the old `APP_KEY` if you restore the database** and a store had saved Razorpay, Stripe
> or PhonePe keys: they are stored encrypted with it. With a new key, re-enter them in
> Store → Payments.

## 5. Install PHP and JavaScript packages, build the assets

```powershell
composer install
npm ci
npm run build
php artisan key:generate   # only if APP_KEY is still empty
php artisan storage:link
```

(`files/public-build` from the zip can replace `npm run build` if you have no Node; copy it to
`public/build`. Build again after you pull new code.)

## 6. Create the tables

```powershell
php artisan migrate
```

## 7. Data: restore the old one (A) or start fresh (B)

### A. Restore the same sites, templates, products and pictures (from the zip)

Use an **empty** database: run this instead of step 6, or drop and re-create `saas_shopify`
(step 3) first.

```powershell
psql -h 127.0.0.1 -p 5432 -U saas_app -d saas_shopify -f <unzipped folder>\data\saas_shopify.sql
```

(`psql.exe` is in `C:\Program Files\PostgreSQL\<version>\bin`.) Notices like
`unrecognized configuration parameter "transaction_timeout"` on PostgreSQL older than 17 are
harmless.

Copy the pictures:

```powershell
xcopy /E /I /Y <unzipped folder>\files\storage-app-public storage\app\public
```

Then bring every site up to the code you pulled (safe to run any time):

```powershell
php artisan migrate
php artisan sites:migrate
```

Accounts and their passwords are the old computer's: sign in with the same email and password
as before (the `DEV_*` values of the old `.env`).

### B. Fresh demo data

```powershell
php artisan db:seed --class=DevAccountsSeeder
php artisan db:seed --class=DevDemoSitesSeeder
```

This creates the two `DEV_*` accounts and demo sites: kora, maison-lune, varnam (stores),
northline, ishaan (websites), owned by `DEV_OWNER_EMAIL`.

## 8. Run it (three terminals, from the project folder)

```powershell
php artisan serve --host=127.0.0.1 --port=8010
```

```powershell
php artisan queue:work
```

```powershell
php artisan schedule:work
```

- `serve`: the app.
- `queue:work`: sets up new sites (without it a new site stays "Setting up…").
- `schedule:work`: cancels online orders left unpaid for an hour and puts their stock back.

## 9. Open it

| What | Address |
|---|---|
| Studio (sign in, dashboard, site admin, editor) | http://localhost:8010 |
| Platform console (super admin) | http://localhost:8010/platform/templates |
| A site | http://kora.localhost:8010 (any `<slug>.localhost:8010`) |

Chrome and Edge resolve `*.localhost` by themselves. Firefox or other tools may not: add a line
per site to `C:\Windows\System32\drivers\etc\hosts` (as administrator), e.g.
`127.0.0.1 kora.localhost`.

## 10. Automated tests (optional)

The tests use the separate `saas_shopify_test` database (step 3):

```powershell
$env:DB_CONNECTION="pgsql"; $env:DB_HOST="127.0.0.1"; $env:DB_PORT="5432"
$env:DB_DATABASE="saas_shopify_test"; $env:DB_USERNAME="saas_app"; $env:DB_PASSWORD="<password from step 3>"
$env:PROVISIONING_TEST_DATABASE="saas_shopify_test"
php artisan test
```

## 11. After pulling new code

```powershell
git pull
composer install
npm ci
npm run build
php artisan migrate
php artisan sites:migrate
php artisan sites:convert-to-pages
```

`sites:convert-to-pages` moves legacy designs into the current page builder. It skips sites that
already have pages and keeps each old presentation for rollback. Run `npm start` again after
pulling so both the default and provisioning queue workers use the new code. A successful
`npm run build` clears a stale Vite hot marker, so Laravel uses the built styles.

## 12. Online payments and shipping

- Each store connects its own gateways in **Store → Payments**: Razorpay, Stripe and PhonePe
  (test or live keys), and cash on delivery (fee, maximum order).
- Webhooks confirm payments when a shopper closes the tab. They need a public HTTPS address: on
  a local computer use a tunnel (for example `cloudflared` or `ngrok`) and paste the store's
  webhook address shown on the Payments page into the gateway's dashboard. Without webhooks,
  payments still confirm when the shopper comes back to the store.
- Shipping charges are in **Store → Shipping** (own rates or Studio shipping); the Studio rate
  card is in **Platform console → Shipping**.

## 13. If something goes wrong

| Problem | Fix |
|---|---|
| `could not find driver` | enable `pdo_pgsql` / `pgsql` in `php.ini` (step 1) |
| `password authentication failed` | check `DB_*` in `.env` and the role from step 3 |
| A new site stays "Setting up…" | start `php artisan queue:work` |
| Pictures missing | `php artisan storage:link`, and copy `files/storage-app-public` (step 7A) |
| Page without styles | `npm run build` (or copy `files/public-build` to `public/build`) |
| `419 Page expired` | refresh the page and sign in again |
| Port 8010 busy | use another port in step 8 and the same port in `APP_URL` |
| `sites:migrate` reports a failed site | read `storage/logs/laravel.log`; run it again after fixing |

## Where to read more

- `IMPLEMENTATION_STATUS.md`: what is built, phase by phase.
- `design/README.md` and `design/index.html`: every page design with screenshots.
- `design/notes/*.md`: the contracts for the builder, store, templates, styles, payments and accounts.
