# Production email setup

Email verification and workspace invitation messages use Laravel's configured mailer. Local `.env` uses `MAIL_MAILER=log` so development links appear in `storage/logs/laravel.log`. Production startup requires an authenticated TLS SMTP connection and a public HTTPS `APP_URL`.

Put your provider's actual values in the **ignored** project `.env` on the production server:

```dotenv
APP_ENV=production
APP_URL=https://your-platform-domain.example
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=your-smtp-host.example
MAIL_PORT=587
MAIL_REQUIRE_TLS=true
MAIL_USERNAME=your-username
MAIL_PASSWORD=your-password
MAIL_FROM_ADDRESS=verified-sender@your-domain.example
MAIL_FROM_NAME="Your Platform"
```

Use `MAIL_SCHEME=smtps` and the provider's port (often 465) if the provider specifies implicit TLS. For STARTTLS, use `MAIL_SCHEME=smtp` and the provider's port (often 587); the transport requires TLS before authentication. Leave `MAIL_URL` unset so it does not override the separate values. The sender address must be verified with the SMTP provider. Set up the provider's SPF, DKIM and DMARC records for your sending domain.

After filling `.env`, run these commands on the production server:

```sh
php artisan config:clear
php artisan mail:check
php artisan config:cache
php artisan queue:restart
```

`mail:check` validates settings without sending a message or printing credentials. Once the SMTP account is available, register a dedicated test account and confirm that its verification email arrives, the signed HTTPS link opens, and a workspace invitation email arrives. Keep passwords and SMTP keys out of Git and chat. Do not set `MAIL_MAILER=failover` with a log fallback in production; it can silently log private verification links instead of delivering them.
