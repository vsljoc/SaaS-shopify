# Local Docker setup for teammates

This Compose stack runs the same Laravel code, PHP 8.3, Node 22 asset build, PostgreSQL 14, database backed sessions/cache, and separate provisioning queue used by the local project. Each teammate gets a **new isolated PostgreSQL volume and encryption key**. Existing accounts and sites from another machine are not copied automatically.

## First run (Windows PowerShell)

From the repository root, with Docker Desktop running (`docker info` must show a server version):

```powershell
.\docker\setup-env.ps1
docker compose --env-file .env.docker config --quiet
docker compose --env-file .env.docker up --build -d
docker compose --env-file .env.docker ps
```

Open `http://localhost:8000/auth/register`. Register an owner, verify locally (mail is logged), choose one of the four existing templates, and create a site. A tenant such as `myshop.localhost` opens at `http://myshop.localhost:8000` after provisioning. If a browser does not resolve `*.localhost`, add the specific site hostname to your hosts file pointing at `127.0.0.1`.

The first `up` builds Composer dependencies and Vite assets, waits for PostgreSQL health, runs **central** migrations, then starts Apache, provisioning worker, default queue worker and scheduler. `docker/check-env.php` validates the required runtime values before Laravel boots. Compose also refuses to start if `APP_KEY`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ADMIN_PASSWORD` or `APP_URL` is empty. SMTP and payment provider keys are optional for this local setup because those integrations are deferred.

## Other platforms

Copy `.env.docker.example` to `.env.docker`, then set `APP_KEY=base64:<32 random bytes encoded as base64>` and a unique `DB_PASSWORD`. For example, on a shell with OpenSSL:

```sh
cp .env.docker.example .env.docker
openssl rand -base64 32
openssl rand -hex 24
```

Put `base64:` before the first generated value and paste it into `APP_KEY`; use two independently generated hex passwords for `DB_PASSWORD` (Laravel role) and `DB_ADMIN_PASSWORD` (PostgreSQL administrator). Run the same `docker compose --env-file .env.docker ...` commands. Keep `.env.docker` private; it is Git ignored. Do not share the original Windows/XAMPP `.env` or its credentials.

## Ports and database

Default web port is `8000`; PostgreSQL is available to host pgAdmin at `127.0.0.1:5433`. Inside containers, the database host is `db` and port `5432`. For pgAdmin use the `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in your own `.env.docker`. The Laravel role owns its database and can create tenant schemas; it is not the PostgreSQL administrator.

If port `8000` is already used by XAMPP or `php artisan serve`, change **both** `HOST_HTTP_PORT` and the port in `APP_URL` in `.env.docker` (for example `8001`). If host PostgreSQL port `5433` is taken, change `HOST_DB_PORT`. Keep `DB_HOST=db` and `DB_PORT=5432` unchanged.

## Daily use

```powershell
docker compose --env-file .env.docker up -d
docker compose --env-file .env.docker logs -f web worker
docker compose --env-file .env.docker exec web php artisan migrate:status
docker compose --env-file .env.docker down
```

Code is baked into the image for reproducibility. After pulling changes, run `docker compose --env-file .env.docker up --build -d`. Images and uploaded files are stored in named volumes. `down` keeps data; **`down -v` deletes the local database and uploads**, so only use it when you deliberately want a fresh install. Do not run `migrate:fresh` against shared or valuable data.

If startup fails, check `docker compose --env-file .env.docker logs init db` first. If you change `DB_PASSWORD` after PostgreSQL has already initialized its volume, the old password remains inside that volume; change it through PostgreSQL or create a fresh local volume only if its data is disposable.

If `docker info` reports a missing `docker_engine` pipe, open Docker Desktop interactively and wait until its engine is running. Starting the Windows Docker Desktop service alone does not necessarily start the engine.
