# AI platform foundations

## Local setup

The two AI migrations were applied locally on 2026-12-23 and production frontend assets built. Deployment must run migrations before serving the new code, then `npm run build` and `php artisan view:cache`.

1. Sign in as a verified super admin; open **Platform → AI providers & credits** (`/platform/ai`).
2. Add an OpenAI or Anthropic API key. Keys are encrypted, write-only, and never included in HTML. A ChatGPT subscription does not supply API billing. Existing editor keys can be imported without exposing them; import stays disabled.
3. Add the exact model ID supported by that account. Set input, cached-input and output rates in **credits per million tokens**, maximum output, priority, optional supported reasoning effort, and model group. Set processing consent. Run the explicit provider test before enabling the credential/model. The test is billed by the provider and records token usage in the audit; no user credits are charged.
4. Add other credentials/model routes for fallback. Lower priority runs first, up to three attempts with 5–20 second per-attempt deadlines. Transient errors may fall back; refusals/invalid responses do not bypass policy. All-provider failure returns a clear message. No provider can promise zero failures.
5. Grant a workspace credits, or configure the wallet purchase exchange rate and enable purchases after approving customer terms. No purchase rate or real model price is automatically enabled.
6. Create a plan version with `ai.admin_assistant` for editor requests and the desired new AI limits. `ai.assistants` controls active assistants; `ai.monthly_credits` requires a finite allowance. Existing plan versions retain disabled values for new features. Super admins can test the editor without a subscription, but still need workspace credits unless prices are intentionally zero.
7. Customers open **AI assistants** to configure assistants, **Manage knowledge** to upload/review/publish sources, and **AI credits & usage** to inspect balances/history. See [knowledge operations](OKF_KNOWLEDGE.md). Visitor chat and script widgets are later phases.

## Accounting behavior

One credit is one million integer microcredits. Prices are snapshotted per request. User-model overrides take precedence over model defaults. No floating-point monetary calculations are used for AI ledger settlement. Cached input is counted within input totals; reasoning tokens already included in output are not added twice.

Each new editor request reserves a conservative maximum across eligible fallback routes. A single worker claims the logical request. A validated completed suggestion is saved and charged once; replay with the same identity and message returns that suggestion. Browser network failures retain the request ID so retries can recover it. Failed, incomplete, invalid, or missing-usage responses release customer charges. There is no streaming in this initial editor gateway.

Included grants expire at their monthly window/subscription end; purchases/admin grants do not expire. Reservations identify funding grants and do not make expired credits available again. The first enabled allowance in a window is retained through plan changes; no mid-window proration. Assistant downgrades suspend excess resources immediately without deletion.

Wallet purchases are owner-only and atomic with issuing credits. The entered INR amount and exchange rate must be confirmed. Pricing changes require a fresh review. Security holds cannot fund purchases; pending closure blocks them; existing withdrawal reservations already reduce wallet balance. Retries use a unique reference and cannot debit twice.

The wallet sidebar shows spendable INR after the hold, not total deposited cash. AI credits in the header are a separate service balance.

## Maintenance and verification

Run Laravel's scheduler every minute. It invokes:

```text
php artisan ai:recover-reservations
php artisan ai:sync-plans
```

Recovery releases requests older than five minutes. All configured attempts finish within sixty seconds under normal HTTP deadlines. Investigate repeated abandoned requests before enabling paid traffic. Ledger entries are append-only; do not fix financial issues by editing balances manually.

Focused checks:

```text
php -d extension=pdo_sqlite vendor/bin/phpunit tests/Feature/AiPlatformTest.php
php -d extension=pdo_sqlite vendor/bin/phpunit --testsuite Unit
npm run build
php artisan view:cache
```

Tests use isolated in-memory databases and fake providers. Run PostgreSQL concurrency/worker-crash drills in a dedicated test database before paid deployment. Never run destructive tests against the live database.

Before rollback, disable provider/model routes and drain/reconcile requests. Preserve credit/ledger tables. Use a forward fix for accounting changes; database rollback would discard financial evidence.

## Current limitations

Provider spend budgets, provider invoice reconciliation, arbitrary routing profiles, reauthentication for sensitive admin writes, advanced operational alerts, and the full commercial pricing hierarchy remain future hardening. The model registry accepts explicit IDs and relies on the admin connection test to verify support; it does not automatically discover provider models. Header values require JavaScript and show stale/unavailable states on fetch failure. Visual browser tests and live provider tests have not run in this environment.

Provider references consulted: [OpenAI Responses](https://developers.openai.com/api/reference/resources/responses/methods/create), [Anthropic Messages](https://platform.claude.com/docs/en/api/messages). Confirm provider capabilities/model IDs when configuring an account.
