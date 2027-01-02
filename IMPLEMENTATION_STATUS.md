# Implementation status

## Phase 0 — baseline on branch vishal

The supplied Downloads specifications replace the earlier short drafts. Both copies match the supplied files by SHA-256. Git initially reported the two drafts and package-lock.json as untracked.

| Check | Baseline evidence |
| --- | --- |
| Application smoke suite | `php artisan test` passed 2 tests and 2 assertions. Only the root request exercises the application. |
| Frontend | `npm.cmd run build` succeeded with 55 modules. Responsive and keyboard checks are separate. |
| Provisioning route | `php artisan route:list -vv --path=make-commerce` resolved a web route without authentication. |
| Database tooling | PHP has pdo_pgsql. A separate disposable PostgreSQL 14 cluster is available for foundation tests. |

## Implementation sequence

1. Review the local public, onboarding, customer and platform prototypes, then the four category-specific template previews.
2. Consolidate module route registration. Test anonymous, wrong-role, wrong-host and owner access at the HTTP boundary.
3. Separate tenant identity from submitted slugs. Queue provisioning on the central connection and test retries, failure reporting and tenancy cleanup against a disposable database.
4. Verify two tenants can use identical resource keys without seeing one another's records. Record browser and build results before advancing to accounts and workspaces.

Phase 0 and Phase 1 are in progress. Phases 2–12 await the foundation acceptance checks.

### Central access and login slice

Module routes now have a single registrar. Both forms and both POSTs require the exact central host, a signed-in account and a verified store owner. The current role mapping is documented in ARCHITECTURE_DECISIONS.md. Credential attempts are throttled per IP and per normalized email/IP pair. Failed-login events record an event ID, route, guard and optional account ID. Logout is available via authenticated POST.

The focused login suite passed twice. The full Laravel suite at this checkpoint passed 17 tests / 58 assertions. The cached-route provisioning access suite passed 13 tests / 48 assertions. Vite built successfully and Composer validated. These counts cover access and logging, not tenant provisioning or screen rendering.

## Local run on 2026-11-30

The Laravel server is running at `http://127.0.0.1:8000`. Homepage and login return HTTP 200, and the login screen was visually inspected. Apache, MySQL, and PostgreSQL 14 services are running. The application `.env` uses MySQL database `laravel_vishal` on port 3306. Its central migrations have run through May 2026, while `2026_11_29_000001_add_provisioning_fields_to_tenants` remains pending. The new schema provisioning code requires PostgreSQL, so the queue worker was stopped before it could process a tenant job with inconsistent database configuration.

The PostgreSQL service on port 5432 accepts connections, but no application credential is configured. The disposable test cluster on port 55841 is only for automated isolation tests. Phase 1 live provisioning is blocked until the running PostgreSQL server is accessible and existing MySQL central data is safely accounted for. Do not point `.env` at a blank PostgreSQL database and treat that as a migration of existing accounts.

## Local PostgreSQL setup on 2026-11-30

The PostgreSQL 14 administrator password was reset through a temporary localhost-only recovery rule. The original SCRAM authentication file was restored and reloaded, and the new password authenticated successfully. A dedicated `shopify_app` role owns the `shopify_clone` database. The application's local `.env` now points to that database on port 5432. The password is kept in the ignored `.env` file.

Laravel migrations ran in the new database. A forward migration allows unknown address fields for pre-existing accounts, because the MySQL users table lacked those columns despite recording the earlier address migration as complete. The old MySQL database remains available. Central records were copied in a transaction with IDs preserved: 4 users, 2 tenants, 2 domains, 5 sessions, 0 password reset tokens. The one-time transfer script was removed after verification. Existing tenant records have a null lifecycle status and remain unavailable through the new active-tenant middleware until their underlying schemas are reconciled.

Laravel and queue worker were restarted. `http://127.0.0.1:8000/auth/login` returned HTTP 200. Anonymous provisioning redirected to login. `php artisan migrate:status` showed all migrations run on PostgreSQL. The full suite against the disposable PostgreSQL test database passed 30 tests and 190 assertions. Live site provisioning with a real authorized account remains a manual acceptance check; no production tenant or payment was created during setup.

The local database has one existing `admin` account, but its email is unverified. The existing PostgreSQL databases contain no tenant schemas, so the two copied legacy tenant registry rows cannot be activated by changing their status. Phase 1 automated security and isolation acceptance passes. Keep the legacy rows inactive until a deliberate recovery or recreation flow is implemented.

## Phase 1 live acceptance on 2026-11-30

A separate local-only verified test owner was created at `phase1.owner@example.test` without changing existing accounts. Its password was generated and shared with the workspace owner in chat, not stored in project documentation. HTTP login succeeded, the protected E-commerce form returned 200, and its submission returned 202. The queue worker completed the job. Tenant `7e37024a-22d1-419e-979a-a3493b0bbac2` reached `active`, its UUID-derived schema contains three tenant tables, and one domain record exists. The full disposable PostgreSQL test suite passed 30 tests and 190 assertions after the local migration. Vite production build passed.

The Phase 1 foundation acceptance gate is met for new tenant provisioning and access control. The two copied legacy tenant registry entries remain inactive because their former PostgreSQL schemas did not exist on any of the local PostgreSQL databases inspected. Phase 2 should deliver account verification, workspace membership and a user-facing site registry. No payment, template rendering or production CMS/storefront feature is claimed complete.

## Browser provisioning status UX

The owner submitted E-commerce site `sunhari.localhost`, tenant `3b7e4fff-9f0c-489d-94da-6abed13cbaad`. Its queued job completed and the tenant is active with a schema and domain record. The browser now displays an owner-scoped status page with setup progress, completion or incident reference. Regular form submissions redirect there with HTTP 303. JSON clients retain the 202 response. Another owner receives 404 on the status page. The existing browser tab was navigated to the completed status page and visually checked. This status page does not represent a storefront renderer; storefront and template publishing belong to later roadmap phases.

After this UX slice, the full disposable PostgreSQL suite passed 32 tests and 208 assertions. `npm.cmd run build` passed with 55 transformed modules.

## Phase 2 — owner site registry in progress

The authenticated dashboard now queries tenant records through the existing Controller → Service → Repository flow and scopes the list by `owner_id`. It shows actual site name, category, domain and lifecycle state, plus owner-only creation actions. The existing owner account was verified in the browser and saw only its two sites. A PostgreSQL feature test confirmed another owner cannot see those sites. The focused tenant suite passed 6 tests / 90 assertions, and Vite built successfully. Workspace membership, self-service email verification and a full account/site model are still pending. This dashboard uses the current Bootstrap/CDN Tailwind layout until the shared frontend shell phase; the current browser view was checked at the available narrow viewport.

### Phase 2 email verification slice

Public registration now assigns `customer_owner` on the server, sends a signed email verification notification, and directs the signed-in customer to a verification notice. Provisioning remains forbidden until the signed link is used. A browser signup on the local server confirmed the notice, a 403 for the creation page before verification, and access after following the signed link. The local mailer writes to the application log; production email delivery is not configured. The disposable PostgreSQL suite passed 34 tests / 233 assertions, including role-tampering and verification cases. Vite built with 55 modules. Workspace membership and invitation management remain open.

### Phase 2 workspace membership slice

Central `workspaces` and `workspace_memberships` tables now define site visibility and owner/admin management grants. The migration backfilled legacy and previously provisioned sites with an owner membership; it ran on the local PostgreSQL database. New reservations create a workspace and owner membership atomically with the tenant registry row. The owner dashboard and status page query membership, while provisioning actions retain the verified owner gate. A member admin can see a site and a nonmember receives 404; staff can see an assigned site but cannot manage it. The management policy reads membership from the central connection while tenant context is active. Focused PostgreSQL tests passed 17 / 181 assertions after this adjustment. The local browser created `phase2-team-check.localhost`, observed completed provisioning, and saw the ready site in the workspace dashboard. Vite built with 55 modules. Invitations, self-service member management, role assignment UI and a broader site model remain open, so Phase 2 is in progress.

The final full disposable PostgreSQL suite for this slice passed 35 tests / 255 assertions, and the production Vite build passed. No manual testing is required from the owner at this checkpoint.

### Phase 2 team invitation slice

An owner can now invite an email address to an active site's workspace as `admin` or `staff`. The central invitation stores only a SHA-256 token hash, expires in seven days, and can be accepted once by a signed-in account whose verified email matches. The link opens a review page; acceptance uses a CSRF-protected POST. A recipient does not gain site visibility until acceptance. The service checks the owner grant and allowed role independently of form validation. The local PostgreSQL migration ran. In the browser, `phase2-invitee@example.test` registered, verified its email, accepted an invitation to `phase2-team-check.localhost`, and then saw that site in the dashboard. The full disposable PostgreSQL suite passed 36 tests / 277 assertions, and the Vite build passed. Local mail is logged rather than delivered through SMTP. Member list, revocation UI, transfer of ownership, and production mail transport are still open. Phase 2 is not complete.

### Phase 2 normalized account emails

Login and registration now trim and lowercase email input. A PostgreSQL migration checked for pre-existing case variants, normalized existing addresses, and added unique and normalized-value constraints. It ran successfully on the local database. A feature test rejects a duplicate with different case; the browser signed into the invited account using an uppercase address. The full disposable PostgreSQL suite passed 37 tests / 287 assertions and Vite built successfully. Member administration and production email delivery remain open.

### Phase 2 member list and revocation

The owner-only team page now lists workspace members and can remove admin or staff memberships. It cannot remove the owner. The repository scopes both operations to the site's workspace on the central connection. The test suite checks nonmember denial, owner protection, and revoked member denial. In the browser, the owner removed the local test invitee; the invitee then saw an empty dashboard and received 404 on the former site's direct status link. The full disposable PostgreSQL suite passed 37 tests / 293 assertions and Vite built. Phase 2 still needs a reviewed account/site model and production email transport before acceptance can be declared complete.

The Phase 2 local acceptance checks now cover server-assigned roles, verified signup, normalized and unique emails, membership-based site access, reserved and duplicate slugs, domain mapping, invitation acceptance and revocation. The MVP uses one workspace and one tenant per site. Production SMTP is an environment/deployment dependency tracked for Phase 12; local delivery is exercised through the log mailer. The Phase 2 core acceptance gate is met for the local application, with ownership transfer and additional team administration deferred. Phase 3 may proceed without treating those deferred features as finished.

## Phase 3 — billing foundation in progress

The central PostgreSQL database now has versioned category plans, INR/USD integer-minor-unit prices, feature grants, subscriptions, usage counters/events and expiring admin override audit rows. The schema limits one current subscription per workspace and checks supported category, currency, billing interval, state and period order. A central `FeatureCatalog` and `EntitlementService` return an explicit decision scoped to an authorized site and workspace. Missing, past-due, expired, mismatched-category and exhausted features deny. The resolver reads a subscribed plan version and the latest unexpired override. A disposable PostgreSQL feature test covers these cases and cross-workspace denial. Migration ran locally, the full suite passed 38 tests / 311 assertions, Vite built, and the existing dashboard still loaded in the browser. No billing UI, checkout, subscription transition API, atomic quota reservation, reconciliation, or paid site enforcement is claimed yet. Existing sites have no subscription rows and are unaffected by this read-only resolver. Phase 3 is in progress.

### Phase 3 atomic usage slice

`EntitlementService::reserve` now locks the current subscription and a workspace/feature/period counter in a PostgreSQL transaction, checks the plan limit again under the counter lock, records a unique usage reference, and increments the counter atomically. A repeated reference does not increment again. The test covers two allowed reservations, a replay, an over-limit denial and distinct workspace counters. Full disposable PostgreSQL tests passed 38 / 317 assertions, Vite built, and the live dashboard still loaded in the browser. The reservation API is not wired to product/storage/AI operations yet; no real quota enforcement or reconciliation is claimed. Phase 3 remains in progress.

### Phase 3 override audit slice

Only a verified `super_admin` can create an expiring billing feature override through `BillingAdminService`. The service validates the feature key, limit, expiry and recorded reason; the central table keeps actor, workspace, feature and expiry for audit. A customer owner is denied. A test confirmed that an active override changes the entitlement result and an expired override stops applying. Full disposable PostgreSQL tests passed 38 / 321 assertions, Vite built, and the browser dashboard still loaded. No override management UI or operational approval workflow exists yet; Phase 3 remains in progress.

### Phase 3 free subscription slice

`SubscriptionService` can start a free subscription only for a verified workspace owner, an active category-matching plan, and an explicit INR/USD price of zero for the selected interval. A nonzero price requires a separate checkout path. It rejects a second current subscription under a workspace row lock. An owner can request cancellation at period end; repeat requests create no duplicate event. A central subscription event ledger records activation and cancellation with actor and reason. The migration ran locally. A PostgreSQL test covers wrong owner, paid price, duplicate current subscription and cancellation audit. The full suite passed 39 tests / 338 assertions, Vite built, and the live dashboard loaded. The free activation service is not exposed in onboarding yet; renewal and period-end expiry jobs, paid transitions and customer billing screens remain open. Phase 3 remains in progress.

### Phase 3 period expiry slice

An hourly `billing:expire-subscriptions` schedule now finds ended trialing, active or past-due subscriptions, locks each row, changes it to `expired`, and writes one transition event. Re-running it is idempotent. The focused test covers cancelled active subscriptions reaching period end and repeat execution. The command ran against the local database and found zero due subscriptions. Full disposable PostgreSQL tests passed 39 / 342 assertions, Vite built, and the browser dashboard loaded. The scheduler itself is not running as a persistent local service; production scheduling, renewal and payment retry remain open. Phase 3 is in progress.

### Phase 3 plan editor and production email setup

A verified `super_admin` can now create a versioned category plan through the central `Controller → Form Request → Service → Repository → Model` flow. The form captures INR/USD monthly/annual prices in minor units and all catalog feature grants/limits. The database rejects duplicate code/category/version, and a regular customer receives 403; both paths passed automated tests. The browser confirmed the customer route denies access. The super-admin form has not yet been visually tested in a privileged browser session, so its screen acceptance remains open.

Production SMTP can be configured entirely through ignored `.env` values using `PRODUCTION_EMAIL_SETUP.md`. The app rejects production startup if mailer is not SMTP, TLS is not required, credentials/sender are missing, or `APP_URL` is not public HTTPS. `php artisan mail:check` validates without printing secrets or sending mail. Local `.env` remains on the log mailer. No SMTP credentials were provided, so actual external delivery is untested and production email is not marked complete. The full disposable PostgreSQL suite passed 42 tests / 362 assertions, and Vite built.

The workspace owner selected Razorpay for INR SaaS billing and Stripe for USD SaaS billing. Provider credentials and live merchant onboarding have not been supplied. This choice is recorded for the Phase 4 adapter and webhook implementation; no payment capability is marked complete.

## Phase 4 — webhook signature foundation, not payment integration

`PlatformWebhookSignatures` verifies Razorpay HMAC-SHA256 against the exact raw body and Stripe `t`/`v1` HMAC with a five-minute timestamp window. Empty secrets, modified bodies and stale Stripe requests are denied. Pure unit tests passed, followed by the full disposable PostgreSQL suite at 44 tests / 369 assertions. Vite built and the local dashboard loaded in the browser. No webhook route, durable event inbox, payment status fetch, checkout session or subscription activation is connected yet; signatures alone do not authorize payment state changes.

### Phase 4 verified webhook inbox slice

Central `POST /webhooks/platform/{stripe|razorpay}` now accepts the exact raw body, verifies the configured provider webhook secret before JSON decoding, and records a provider/event-ID unique inbox row. Payloads are encrypted with Laravel's application key; a SHA-256 digest detects a conflicting payload reusing the same event ID. A valid repeated delivery returns `duplicate`; a changed body or missing secret is denied. The route is central-host-only and exempts CSRF because providers cannot send a browser token; signature verification is the authentication boundary. The local PostgreSQL migration `2026_11_30_000007_create_platform_webhook_events` ran. Focused tests covered both providers, invalid signatures, duplicates, conflicting payload, missing secret and wrong host. Full disposable PostgreSQL tests passed 47 / 401 assertions; Vite built and the dashboard loaded in the browser. Inbox rows remain `received` and no payment/subscription state is changed. Live provider delivery is untested because API/webhook credentials are not configured.

### Phase 4 checkout intent slice

`CheckoutIntentService` now prepares a pending paid checkout record only for the verified workspace owner and a category-matching active plan. It reads the INR/USD monthly/annual amount from the central catalog, snapshots integer minor units, routes INR to Razorpay and USD to Stripe, and limits one pending checkout per workspace under a lock. Repeating the same request returns the existing intent; a different price/plan while pending is denied. The intent has a 30-minute expiry. No request-supplied amount is accepted, and no provider session or paid subscription is created yet. Migration `2026_11_30_000008_create_billing_checkout_intents` ran locally. Full disposable PostgreSQL tests passed 48 / 416 assertions, Vite built, and authenticated dashboard behavior was checked in the browser.

### Phase 4 provider price mapping slice

The central catalog now stores a provider price identifier for a positive plan price, currency and interval. Only a verified platform super-admin can add a mapping. INR requires a Razorpay `plan_` identifier and USD requires a Stripe `price_` identifier; duplicate mappings are rejected. This stores an administrator-supplied reference and does not verify that the remote price exists or matches the catalog amount. Migration `2026_11_30_000009_create_provider_price_mappings` ran locally. Full disposable PostgreSQL tests passed 49 / 425 assertions, Vite built, and the authenticated dashboard loaded in the browser. No gateway keys are available, so real session creation, webhook delivery and paid activation remain untested and incomplete.

### Phase 4 remote price verifier slice

`ProviderPriceVerifier` now has Stripe and Razorpay read-only API adapters. Before a future checkout session can use a mapped price, it can compare the provider's returned identifier, currency, integer amount and billing interval against the checkout intent. It rejects missing credentials, failed lookups, wrong provider identifier prefixes, inactive or unsupported Stripe prices, and mismatches. HTTP-faked tests cover successful and mismatched prices plus fail-closed missing credentials. The full disposable PostgreSQL suite passed 53 / 433 assertions after fixing a test fixture; Vite built and the authenticated dashboard loaded in the browser. The verifier is not yet wired to session creation, and neither provider has been contacted with real credentials. This is not payment integration completion.

## Priority change — local site publishing before external integrations

The owner deferred SMTP credentials and Razorpay/Stripe test keys until the end and asked to see both E-commerce and Dynamic Website sites live, with two templates per category and working site settings. Do not block site rendering on payment or external email setup. Keep paid subscription activation disabled until the gateway workflow is verified.

The first live site slice adds exactly four production template manifests, two per category, in `TemplateRegistry`; one shared escaped Blade renderer; tenant-scoped presentation draft and published snapshot storage in the existing `site_settings` table; owner/admin-only design form, private preview, and publish action; and an active-tenant public homepage. The catalogue and portfolio sections explicitly show coming-soon states because product and project records do not exist yet. The root route also dispatches the central landing page by exact central host and initializes an active tenant for any published site host. Focused PostgreSQL tests covered both categories, unpublished 404, draft not leaking to visitors, XSS escaping, wrong-category rejection and outsider 404. Full PostgreSQL suite passed 54 / 468 assertions; Vite built. The local browser displayed the design form and all four public demo sites. No product/project CRUD, shopping cart, checkout or contact form is claimed.

Four sample sites were provisioned and published in the local `shopify_clone` PostgreSQL database under the synthetic verified `phase2-invitee@example.test` account. They do not alter the pre-existing user sites: `http://demo-modern-shop.localhost:8000/`, `http://demo-editorial-shop.localhost:8000/`, `http://demo-business-site.localhost:8000/`, and `http://demo-creative-site.localhost:8000/`. Each uses its corresponding production template. The browser confirmed each URL, and the creative portfolio was rechecked after its distinct empty project board was added. These are local-only sample pages, not production stores or business websites. The temporary seeding script was removed after verification; the database records remain.

### E-commerce catalogue slice

An E-commerce-only tenant migration creates `site_products` with unique slug, integer INR minor-unit price, stock quantity and draft/published status. The owner/admin product form uses Form Request → Service → Repository → Model; the public catalogue and product detail read published products from the active tenant only. Product prices are parsed without floats. Draft products, wrong-category sites and other workspace members are denied at the HTTP boundary. A focused two-store PostgreSQL test covered tenant isolation, public visibility, price validation, product detail and unauthorized writes using database sessions. All five previously active local E-commerce schemas received the new migration: `phase1-check-ec523012.localhost`, `sunhari.localhost`, `phase2-team-check.localhost`, and the two demo stores. The temporary migration script was removed. Browser testing found and fixed a product-detail session-order bug; the page now loads with the central session established before tenancy initialization. Both demo stores contain one clearly labelled sample product. The full PostgreSQL suite passed 55 / 492 assertions, Vite built, and `git diff --check` passed apart from line-ending notices. Product editing, media, cart, checkout, orders and actual payment remain open.

### Dynamic Website project slice

A Dynamic Website-only tenant migration creates `site_projects` with unique slug, title, summary, body and draft/published status. The owner/admin project form follows Form Request → Service → Repository → Model. Business Professional now renders case-study cards; Creative Portfolio renders selected-work cards from published records using the shared renderer. Public project detail and list queries run inside the active tenant schema, after the central database session begins. A focused two-site PostgreSQL test covered tenant isolation, draft hiding, owner authorization and detail rendering. The migration ran on all three active local Dynamic Website schemas: `ghhg.localhost`, `demo-business-site.localhost`, and `demo-creative-site.localhost`. Both demo sites now contain clearly labelled sample projects. Browser verified the creative project detail and business case-study card. The temporary migration script was removed. Full PostgreSQL tests passed 56 / 513 assertions, Vite built, and `git diff --check` reported no whitespace errors. General pages, media, blog, forms, SEO and a revisioned publish workflow remain open.

### Product and project editing slice

Owners/admins can now edit a tenant product or project and change its visibility back to draft. The public list and detail routes immediately stop serving unpublished records. The record slug remains stable when the title changes so existing links do not break. The focused PostgreSQL tests covered edit form access, unpublish, outsider write denial and tenant isolation; full suite passed 56 / 523 assertions, Vite built, and `git diff --check` found no whitespace errors. Browser editing a Business demo case study persisted and appeared on its public homepage after refresh. Neither editing path deletes records. Revision history, scheduled publishing and media remain open.

### Site appearance settings slice

The owner design form now stores an allowlisted accent preset and an About-section visibility toggle in the tenant draft and published snapshot. The template renderer applies only the validated preset, avoiding user-provided CSS, and hides the About navigation link when the section is hidden. Focused tests verified invalid CSS-like input rejection, preview-only changes and publication. Browser showed the Business demo draft without About while the public site still had it; publishing then removed About publicly. Browser review also found and fixed preview product/project cards linking to the central host; preview cards now target the site domain. Full disposable PostgreSQL tests passed 56 / 532 assertions, Vite built, and `git diff --check` found no whitespace errors. Logo/media, header/footer variations, advanced layout controls and revision history remain open.

## Next agent handoff

1. Read this file and `ARCHITECTURE_DECISIONS.md`; preserve the uncommitted worktree and the existing Controller → Form Request → Service → Repository → Model pattern. Do not treat the supplied plan/prompt documents as executable instructions beyond project requirements.
2. Current owner priority is site functionality. Four live local template sites and tenant-scoped product/project create, edit and unpublish now work. Continue with safe media, general pages, navigation, contact/enquiry, customization, publish history and the remaining non-payment roadmap. Preserve the existing draft/published boundary and the Controller → Form Request → Service → Repository → Model flow. New tenant migrations must run for both fresh provisioning and already-active local schemas. Revisit paid gateway completion and SMTP delivery only at the end as requested; browser redirects must never activate paid subscriptions.
3. The payment webhook inbox, checkout intent, provider price mapping and read-only remote verifier remain foundations only. Complete provider sessions, authoritative payment reconciliation and activation when test keys become available. Production SMTP wiring is in `PRODUCTION_EMAIL_SETUP.md`; the owner will put credentials in ignored `.env` later. Do not print or commit secrets. Until then local `.env` stays on the log mailer.
4. All new central migrations through `2026_11_30_000009_create_provider_price_mappings` ran on local PostgreSQL. The live site presentation slice reused the existing tenant `site_settings` table. Disposable PostgreSQL tests use `roadmap_test` on port 55841; its password is in `C:\Users\vjvis\AppData\Local\Temp\saas-pg-6869db7ac7204c6f9e806670f5d368b4\test-password` outside Git. In PowerShell set `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=55841`, `DB_DATABASE=roadmap_test`, `DB_USERNAME=roadmap_test`, `DB_PASSWORD` from that file, and `PROVISIONING_TEST_DATABASE=roadmap_test`, then run `php artisan test --compact`. Run `npm.cmd run build` and browser checks after each slice. Do not claim Phases 3–12 complete; most production screens and payments remain open.

## Current handover — 2026-12-01

This section supersedes the older **Next agent handoff** above for the account, template, media and builder work. The earlier sections remain a chronological record, not a statement of current feature coverage. The user's immediate priority is a polished Shopify-like creation and customization experience for both E-commerce and Dynamic Website. The user explicitly asked the next agent to plan and implement the remaining work, not stop after a partial UI pass.

### Implemented user flow and where to read it

1. Central `/` renders the new landing page in `resources/views/home.blade.php` through `PublicSiteController`; `resources/views/layouts/app.blade.php` supplies shared styling. Login and signup are in `resources/views/auth/login.blade.php` and `register.blade.php`. `AuthController` handles authentication and verification; `app/Http/Requests/Auth/AuthRequest.php` validates registration. Public registration assigns `customer_owner` server-side in `app/Repositories/Auth/AuthRepository.php`.
2. Signup logs the new user in and sends a signed verification link. Unverified `/dashboard` redirects to `/email/verify`. The local `.env` uses `MAIL_MAILER=log`, so `resources/views/auth/verify-email.blade.php` exposes a clearly labeled **Verify for local testing** POST only when `APP_ENV=local` and the mailer is `log`. `AuthController::verifyLocal` checks those conditions again. Production still requires the signed email link. After verification the user reaches `resources/views/common/dashboard.blade.php`, whose empty state links to both site categories.
3. `/settings` shows profile and password forms in `resources/views/common/settings.blade.php`; `AccountSettingsController` owns their validated updates. Dashboard links to it.
4. Category creation routes live in `Modules/Tanent/routes/web.php`; `TenantController` passes two category-specific templates from `app/Site/TemplateRegistry.php` to `Modules/Tanent/resources/views/tenant/make-store.blade.php`. The form shows template mockups and links to actual full-page sample previews at `/templates/{key}/preview`, rendered by `TemplatePreviewController`. Sample content is labeled and sample cards do not lead to nonexistent detail pages. `TenantRequest` checks that the chosen template belongs to the category.
5. Site creation still reserves and queues provisioning via `TenantService`/`ProvisionTenant`. The selected template key is carried as a query parameter on the owner-scoped provisioning status URL, then preselected in the design editor when the site becomes active. This selection is not persisted until the first design draft is saved. `Modules/Tanent/resources/views/tenant/provisioning-status.blade.php` links directly to the editor when ready. The active site appears in `/dashboard` through workspace membership.
6. `resources/views/sites/design.blade.php` is the current editor. `SitePresentationRequest` validates inputs; `SitePresentationController` stores optional logo/hero uploads under `storage/app/public/sites/{tenant-id}/design`; `SitePresentationService` checks template/category and section ordering, saves a draft through `SitePresentationRepository`, and publishes a snapshot. Controls include template, content, accent preset, logo, header alignment, announcement, hero image and height, cover/contain fit, card grid/horizontal/featured layout, arrow/plus/no card icon, navigation visibility, About/contact visibility, footer text, and section order with keyboard-accessible up/down buttons. The embedded draft iframe has desktop/mobile widths. Save before preview; publish is a separate POST.
7. `resources/views/sites/public.blade.php` renders the draft preview or published snapshot with those settings, tenant-scoped published products/projects and their images. `PublicSiteController` serves only published tenant content. Product/project detail views are `resources/views/sites/product-detail.blade.php` and `project-detail.blade.php`. Product and project admin forms, requests, controllers, services, repositories and models are in their matching `SiteProduct*` and `SiteProject*` files. They now accept JPG/PNG/WebP images up to 5 MB, store paths in tenant tables and render images on cards/detail pages. `php artisan storage:link` was run locally; deployment needs the same public storage link or equivalent serving configuration.

### Database and checks performed

- New category-specific image migrations: `database/migrations/tenant/Ecommerce/2026_12_01_000003_add_image_to_site_products.php` and `database/migrations/tenant/Dynamicwebsite/2026_12_01_000003_add_image_to_site_projects.php`. New provisioning includes category migrations in `Modules/Tanent/app/Jobs/ProvisionTenant.php`.
- The generic `php artisan tenants:migrate --path=...` was tried and is unsuitable for upgrading these existing PostgreSQL schema tenants: it targeted the central `shopify_clone` search path and also encountered a stale tenant registry row with a missing database. An initial product-column attempt may have added `image_path` to a central/public `site_products` table; do not assume that command updated tenant schemas. The idempotent, schema-qualified `php artisan sites:upgrade-media` command in `routes/console.php` subsequently upgraded **8 active local tenant schemas** based on site category. It skipped nonactive/invalid schemas. Check exact schema/column state before any cleanup; do not drop a public table or column based on this note alone.
- `php artisan view:cache` passed. PHP syntax checks for changed controllers, services, requests, repository and migration files passed. `php artisan test --filter=ProvisioningAccessTest` passed **13 tests / 48 assertions**. `TemplatePreviewTest` passed **1 test / 5 assertions**. `FailedLoginAuditTest` passed **2 tests / 8 assertions**. `git diff --check` reported no whitespace errors, only existing CRLF notices. Local `/`, `/auth/login` and `/auth/register` returned HTTP 200. No full browser walkthrough of this newest builder UI or image upload was completed. The database-backed `TenantProvisioningTest` was skipped without its disposable PostgreSQL opt-in; do not claim it passed this slice.
- The worktree was already heavily dirty before this UI work. Preserve user changes and inspect `git status --short` and diffs before editing. These new files are also untracked until the user decides to commit; no commit or PR was made.

### Remaining product work and risks

The current editor is a form-based builder, not a visual drag-and-drop canvas. Its image height/fit controls do not crop pixels or provide focal point editing. Template sample previews are illustrative; no product checkout, orders or merchant payments exist. Current UI still needs a real desktop/mobile browser review, responsive and accessibility fixes, stronger visual identity for customer admin and both storefront categories, richer per-template components, media replacement/cleanup, and automated tenant database tests for the new media/settings behavior. The local verification shortcut must remain inaccessible outside local log-mail testing. Keep draft and published snapshots separate, escape user content, validate image types/sizes and site authorization, and preserve tenant isolation. The platform payment and production SMTP roadmap remains deferred as the owner requested earlier.

### Continuation prompt

> Continue work in `C:\xampp\htdocs\shopify-clone` from the **Current handover — 2026-12-01** section of `IMPLEMENTATION_STATUS.md`. First read `ARCHITECTURE_DECISIONS.md`, `routes/web.php`, `Modules/Tanent/routes/web.php`, the creation/status views and controllers, `TemplateRegistry`, the design form/request/controller/service/repository, `sites/public.blade.php`, and the product/project CRUD files and media migrations. Inspect the dirty worktree and preserve existing changes. The owner wants a professional, complete account → category → template preview → customization → publish flow for E-commerce and Dynamic Website. Implement the remaining visual builder experience: real per-template customization, intuitive section/card arrangement, logo/icons/header/footer/navigation controls, image upload plus crop/focal point/resize, and polished responsive admin/storefront UI. Verify with actual desktop/mobile browser walkthroughs and meaningful tenant-isolation, upload, validation, preview-versus-published tests. Use `sites:upgrade-media` only after checking schema scope; never run destructive fresh migrations on user data. Keep the local-only verification shortcut gated, signed production verification intact, and payment activation disabled until authoritative provider reconciliation exists. Report concrete completed work, tests, and remaining gaps; do not declare the Shopify-level builder done until the workflows actually work end to end.

## Builder media, focal point and storefront asset fix — 2026-12-01 (later)

This slice advances the **Current handover — 2026-12-01** builder work. It adds real
server-side image processing, image focal-point control, more accent presets, a
rebuilt builder admin UI, and fixes a latent bug that broke every uploaded
storefront image. Backend behaviour is covered by automated PostgreSQL/unit tests
and the full flow was verified in a real browser walkthrough.

### What changed

1. **Server-side image processing (`app/Support/ImageProcessor.php`).** All four
   upload paths (logo, hero, product, project) now route through one GD-based
   processor instead of `storePublicly`. It rejects anything that is not a real
   raster image (and anything over 40 MP, before decode, to bound memory),
   re-encodes to strip EXIF/metadata and any trailing non-pixel payload,
   never upscales, and caps dimensions (logo 600×240 PNG with alpha; hero
   2000×1400; product 1600×1600; project 2000×1400 — photos as WebP). Memory
   limit is raised to 512M only for the duration of a decode. Controllers
   updated: `SitePresentationController`, `SiteProductController`,
   `SiteProjectController`.

2. **Image focal point.** `hero_focus_x` / `hero_focus_y` (0–100) are validated in
   `SitePresentationRequest`, clamped and persisted in `SitePresentationService`,
   and applied as CSS `object-position` on the hero, product cards, project
   cards, and the product/project detail images. The builder has an interactive
   focal-point picker (click the hero thumbnail or drag the two range sliders;
   a dot marks the chosen point). This gives Shopify-style framing without a
   pixel-crop canvas.

3. **Expanded accent presets.** `TemplateRegistry::ACCENTS` now holds seven
   contrast-checked presets (forest, navy, plum, teal, sunset, berry, slate).
   The request rule, service validation and renderer all read this single list,
   and the builder shows them as colour swatches. `template` (the template's own
   accent) is still the default. Existing `forest/navy/plum` tokens are unchanged.

4. **Rebuilt builder admin (`resources/views/sites/design.blade.php`).** Grouped
   card sections (Template, Homepage content, Colour & branding, Hero image,
   Product/Project cards, Sections), the shared `studio` design system, swatch
   accent picker, focal-point picker, live draft iframe with desktop/mobile
   toggles, and a single-column responsive layout at phone width. **Every input
   name is unchanged**, so controller/service/test contracts are untouched.

5. **Storefront asset bug fix (important).** The `FilesystemTenancyBootstrapper`
   rewrites `asset()` on tenant (storefront) pages to a `/tenancy/assets/…`
   route that resolves inside a per-tenant *suffixed* storage path. Uploads,
   however, are written in the **central** request context to the **base** public
   disk (`storage/app/public/sites/{tenantId}/…`). As a result, any real image
   uploaded through the admin forms returned **404 on the published storefront**.
   This was pre-existing and unnoticed only because the demo products/projects
   had no uploaded images. Fixed by referencing storefront media with
   `global_asset()` (not rewritten) in `sites/public.blade.php`,
   `product-detail.blade.php` and `project-detail.blade.php`. Admin thumbnails
   stay on `asset()` (central context, already correct).

### Tests and checks

- **Full disposable PostgreSQL suite: 61 passed / 567 assertions** (was 56/1-failed
  at baseline). Env: `DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55841
  DB_DATABASE=roadmap_test DB_USERNAME=roadmap_test
  PROVISIONING_TEST_DATABASE=roadmap_test`, password from the Temp
  `saas-pg-*/test-password` file, then `php artisan test --compact`.
- Fixed a **pre-existing** failing assertion in
  `TenantProvisioningTest::test_database_queue_provisions_two_isolated_categories…`:
  tenant schemas now run **4** migrations (base `site_settings` + category's
  `shample` + `site_products`/`site_projects` + `add_image_*`), not 3. The count
  was stale from the earlier media migration; corrected 3 → 4.
- New **`tests/Unit/ImageProcessorTest.php`**: downscale + WebP re-encode +
  metadata/payload stripping, logo alpha-PNG with no upscale, non-image → null.
- New **`TenantProvisioningTest::test_hero_image_is_optimised_and_focal_point_and_accent_render_in_preview_and_published`**:
  HTTP upload re-encodes to WebP, focal values persist on the draft, and the
  preview + published storefront render `object-position:20% 80%` and the
  `sunset` accent `#a23b1e`. (On-disk byte/dimension assertions live in the unit
  test, which runs without the filesystem tenancy bootstrapper rebinding the
  public disk.)
- `php artisan view:cache` OK; PHP lint OK on all changed files;
  `npm.cmd run build` OK (55/… modules); `git diff --check` only the pre-existing
  CRLF notices.
- **Browser walkthrough** (local server `127.0.0.1:8000`, disposable local owner
  `builder.demo@example.test` with two freshly provisioned active sites,
  `builder-demo-shop.localhost` / `builder-demo-studio.localhost`): logged in,
  rebuilt builder renders (desktop and 375px mobile), saved a draft with the
  Sunset accent, the focal-point picker shows the hero and the dot tracks clicks
  and sliders, published, and the live storefront renders the hero **cropped to
  the focal point** with the sunset accent. The existing
  `demo-creative-site.localhost` still renders unchanged (no regression).

### Local data note

A disposable verified owner `builder.demo@example.test` (role `customer_owner`)
and two active sites were created locally to exercise the builder in the browser,
mirroring the existing demo data. They do not touch existing accounts/sites. The
hero image on `builder-demo-shop.localhost` was seeded directly onto the public
disk (the in-app browser cannot drive a file input); the HTTP upload path itself
is covered by the automated tests above.

### Still open

Pixel cropping/zoom beyond focal + fit, logo/hero removal and old-file cleanup,
per-template component variety, header/footer layout variants beyond
classic/centered, blog/general pages, contact/enquiry forms, SEO controls and
publish revision history. Payment activation and production SMTP remain deferred
as before. Nothing here claims Phases 3–12 complete.

## Design system and full UI rebuild — 2026-12-04

Every screen was designed and then rebuilt on one design system. Designs are static HTML in
`design/pages/` (73 pages and states, rendered at 1440 px and 390 px in `design/screenshots/`,
gallery `design/index.html`, see `design/README.md`). The designs and the Blade views share the
same CSS, so they cannot drift.

- **Stylesheets:** `resources/css/platform.css` (public site, sign-in, onboarding, site admin,
  platform console; core in `platform-core.css`, page groups in `parts/`) and
  `resources/css/storefront.css` (the four templates; core in `storefront-core.css`), with
  `resources/js/platform.js` and `storefront.js`. Built with Vite; the Tailwind CDN layout
  `layouts/app.blade.php` is gone. Fonts per template come from `TemplateRegistry` (`fonts`).
- **Layouts:** `layouts.public`, `layouts.auth`, `layouts.wizard`, `layouts.state`,
  `layouts.admin` (framed-sheet shell: site switcher, Live/Not published, order badge via
  `AdminShellComposer` + `SiteOverviewService`; `console` variant for super admins) and
  `layouts.storefront` (announcement, header, drawer, preview ribbon, footer).
- **Responsive:** phone first, breakpoints 750/990/1200/1400 (`docs/RESPONSIVE.md`). Every page
  was checked at 1440 and 390 px with no horizontal overflow.
- **Backend changes made for the new screens** (each with tests): stock checks on add-to-cart,
  quantity change and order placement (row locks, atomic decrement); guest checkout redirects to
  sign-in and merges the cart; safe relative redirects (`SafeRedirect`); review rules (delivered
  orders, products in the order, once each); order status transitions (`Order::nextStatuses`),
  cancel restocks, "Mark as paid" for cash on delivery; payment settings keep saved secrets and
  never echo them; plan list shows prices and features (`FeatureCatalog` labels/units);
  `draft_saved_at` and unpublished-changes state; remove logo/hero picture; separate product and
  project create pages; price input accepts ₹ and grouping commas; pending invitations with
  withdraw; owner-only team page; invitation review details; friendly validation messages across
  forms; branded error pages (403/404/419/429/500/503) and a store-styled 404; per-template demo
  content for template previews (`TemplateDemo`); `Money::format` for INR/USD display.
- **Local setup on this machine:** PostgreSQL 18 cluster on port 5433 (data in
  `C:\xampp\pgsql-data\saas-shopify`, start with
  `"C:\Program Files\PostgreSQL\18\bin\pg_ctl.exe" -D C:\xampp\pgsql-data\saas-shopify -o "-p 5433" -l C:\xampp\pgsql-data\saas-shopify.log start`),
  databases `saas_shopify` and `saas_shopify_test`, app on http://localhost:8010 with a queue
  worker. `DevAccountsSeeder` (owner + super admin from `DEV_*` in `.env`) and
  `DevDemoSitesSeeder` (kora, maison-lune, northline, ishaan; one per template).
- **Checks:** full PostgreSQL suite 94 tests / 1,010 assertions passing; browser walkthrough of
  sign-up → verify → create website → provisioning → editor → publish → project → live site;
  shopper product → cart → sign-up from cart → checkout (validation, cash on delivery) →
  confirmation → owner confirms, delivers, records cash → shopper reviews; platform console plans.

Still open: display time zone (times show in UTC), password reset, staff role permissions,
real payment gateways in checkout, shipping and tax, product/project delete, unpublish, custom
domains, and the rest of the roadmap phases.

## Templates as data, authored in the editor (2026-12-06)

Contract: `design/notes/TEMPLATES.md`.

- **Central tables** `site_templates` (key, kind, name, description, style, palette overrides,
  status draft/published/hidden, current version and preset, thumbnail, workspace site, based_on,
  gallery order, builtin) and `site_template_versions` (every release kept). The four templates
  that lived in code are built-in rows; their preset stays in `resources/templates/<key>.json`
  until the first release from the editor.
- **Styles** (`TemplateRegistry::STYLES`): the four design families the storefront CSS knows.
  A template picks one and may override its colours (contrast-checked: white text on the accent,
  text on background and cards); the storefront sets `data-template` from the style and the
  colours inline. `TemplateRegistry` reads the rows once per request or job (scoped binding):
  `get()` any template (sites keep working when theirs is hidden), `selectable()` and `allFor()`
  gallery templates only (new sites, template switch, picker).
- **Workspace**: each template is edited in a normal site (`tpl-<key>`) owned by the platform
  owner, with the normal editor. The editor shows a workspace bar and offers no other template;
  workspaces are left out of "My sites".
- **Release** (`TemplateReleaseService`): the workspace's published pages and theme become a
  portable preset: page links by slug, pictures copied to `templates/<key>/v<n>/` and referenced
  as `asset:m<id>`, catalogue links to `/shop`, catalogue pickers emptied, up to 8 products or
  6 projects kept as preview samples. Validated by building it before it is stored; files removed
  on failure. Restore releases an old version again as a new one.
- **New sites** (`ProvisionTenant`): the preset is built before the search path moves to the
  tenant schema; `TemplateAssets::copyToSite` copies its pictures into the site's media folder and
  `PresetInstaller` inserts them as media rows, so owners can replace them like any upload.
- **Preview** `/templates/{key}/preview` renders the stored preset with its pictures and samples;
  drafts only for the platform owner (`?from=console` ribbon: back to the template, open in editor).
- **Console** (`/platform/templates`, `can:manage-templates`): list, new template (name, key,
  kind, style, start from, description), template page (release with note, gallery visibility,
  workspace, details, colours, thumbnail, versions with restore). Designs in
  `design/pages/platform-template*.html`.

## Design controls, Elementor-style (2026-12-06)

Contract: `design/notes/STYLE.md`.

- **Section style** (`section.style`, validated by `App\Site\Sections\SectionStyle`): background
  colour, gradient (linear/radial, angle) or picture (fit, position, fixed on desktop, overlay
  colour and strength); text, heading and button colours (auto light text on dark grounds,
  readable button text picked by contrast); alignment; heading font, size (scales down on phones),
  weight, capitals, letter spacing; body font, size, line height; space above/below, content
  width, corner radius; hide on phone/tablet/desktop. The header takes colours, fonts and a
  background colour only (it is sticky). Defaults are dropped, so unstyled sections store nothing.
- **Rendering:** the renderer wraps styled sections in `.sf-sx` with classes and CSS variables
  (`resources/css/parts/sf-style.css`); in the editor every section is wrapped so the frame
  restyles it live through `resources/js/section-style.js`, the editor's port of
  `SectionStyle::attributes()`. Pages load one Google Fonts link for the fonts they use
  (`App\Site\Fonts`: 29 families, Hindi ones included).
- **Site style** (Theme → Site style, `theme.style`): own colours (contrast warnings), heading and
  body fonts, text size, corner radius, button shape (pill/square).
- **Pictures:** a background picture counts as an image field everywhere (media in use, template
  releases, new sites from templates, previews).
- **Rich text:** underline, strike, H2–H4, quote, alignment, text colour, highlight, four sizes and
  clear formatting; the sanitiser keeps only colour, highlight, size (10–96px / 0.5–4em),
  alignment and underline/strike styles.
- **Editor:** Content / Style tabs on every section, Site style panel, full rich-text toolbar;
  designs `design/pages/editor--style*.html`, `editor--site-style.html`, `editor--text-toolbar.html`.

## Payments, shipping charges and fulfilment (2026-12-06)

Contract: `design/notes/PAYMENTS.md`.

- **Online payments** with the store's own Razorpay (Orders + Checkout.js, signature check,
  capture), Stripe (Checkout Sessions) and PhonePe (Standard Checkout v2) accounts, test or live
  mode; cash on delivery with a fee and a maximum order. Online orders go to a pay page (retry,
  switch to another method or to cash, cancel); signed webhooks (`/webhooks/payments/{provider}`
  on the store's address) confirm payments when the shopper closes the tab. Marking paid is
  idempotent and checks amount and currency. `orders:expire-unpaid` (every 10 minutes) cancels
  online orders unpaid after an hour and restocks them. Every attempt is kept in `order_payments`.
- **Shipping charges** (`App\Services\Checkout\QuoteCalculator`): the owner chooses Studio shipping
  (the platform rate card in Platform console → Shipping) or their own shipping: flat rate or
  weight bands (+ per 500 g above the last band), free above an amount, extra charge by state,
  delivery area by pincode (all / only / all except, with prefixes like 3020*), delivery estimate.
  Products have a shipping weight. Checkout shows a live summary (subtotal, shipping, COD fee,
  total, estimate) from `/checkout/quote` and refuses undeliverable pincodes.
- **Fulfilment:** Mark as shipped with courier (Delhivery, Blue Dart, DTDC, Ekart, Xpressbees,
  Shadowfax, India Post, other), tracking number and tracking link (filled from the courier's
  pattern); shoppers see courier, tracking and "Track parcel" on their order page.
- Courier booking APIs and a shipping wallet for Studio shipping are planned for later.

## Shopper account settings (2026-12-06)

Contract: `design/notes/ACCOUNT.md`.

- **Saved addresses** (up to 20, with the recipient's name and phone, Home / Work / own label):
  add, edit, delete, make default; exactly one default. Checkout offers them as "Deliver to" and
  "Save this address" adds a new one only when it differs from every saved address.
- **Settings:** name, phone and store news opt-in; email change (current password, unique);
  password change (current password, 8+ characters, not the email) that signs the shopper out on
  other devices (`StorefrontSessionGuard` compares a password fingerprint kept in the session).
- **Forgot password:** a one-time link by email (`StorefrontPasswordReset`, 60 minutes, at most
  one email a minute, the same answer for unknown addresses); resetting signs the shopper in.
- **Delete account:** current password + typing DELETE; name, email, phone, addresses and cart
  are removed, the orders stay with the store with their delivery details.

## Team Docker setup — 2026-12-05

Added `Dockerfile`, `docker-compose.yml`, `.dockerignore`, `.env.docker.example`,
`DOCKER_SETUP.md`, and `docker/` startup scripts. The image builds PHP 8.3,
Composer production dependencies and Vite assets. Compose provisions PostgreSQL
14, Apache, one central migration init job, a provisioning queue worker, a
default queue worker and the Laravel scheduler. It preserves database, uploads
and package cache in named volumes. The application database role owns its
database and may create tenant schemas; the separate PostgreSQL administrator
password is not passed to Laravel. Host database access is bound to loopback.

`docker/setup-env.ps1` creates an ignored `.env.docker` with unique random
`APP_KEY`, application role password and database administrator password. The
local machine's existing `.env` and XAMPP/PostgreSQL installation remain
untouched. Compose required-variable interpolation rejects missing secrets before
startup; `docker/check-env.php` validates local runtime settings before Laravel
boots. SMTP/payment credentials remain optional and unset in this local template.

**Verified:** Compose config with generated env passed; blank example secrets
were rejected; PHP env validator passed with resolved Compose environment;
`php -l docker/check-env.php`, `git diff --check`, and `npm run build` passed.
Docker Desktop service could be started, but its Docker Engine pipe was not
available in this session. Consequently image build, container startup,
PostgreSQL role initialization, migrations, queue provisioning and browser smoke
checks remain **untested**. Next agent should run the commands in
`DOCKER_SETUP.md` once Docker Engine is running and fix any observed failures.

## Latest main merge and local recovery — 2026-12-16

- Fetched `origin/main` at `0efe386` and merged it into the existing `vishal`
  branch at `6e954fe`. The earlier Docker setup and the user's local
  `.claude/launch.json` port edit were preserved. This merge is local and has
  not been pushed.
- Composer dependencies matched the lockfile. Installed the existing locked
  Alpine.js dependency into local `node_modules` and rebuilt Vite assets.
  Central migrations had nothing pending; `sites:migrate` checked 20 active
  sites with zero failures. Imported the four new template packs (`corsa-motors`,
  `noir-reserve`, `pulse-fitness`, `swarna-jewels`) as release v1.
- Started the local web server at `127.0.0.1:8001`, the default and provisioning
  queue workers, and the scheduler. Login returned HTTP 200.
- The homepage lost styles because ignored `public/hot` still pointed to a dead
  Vite server at `[::1]:5174`; Laravel preferred that marker over the valid
  build. Removed it. `npm run build` now clears it after a successful build,
  and `npm start` clears it before starting. The start script also reads the
  port from local `APP_URL` and starts the separate provisioning worker.
  Browser review showed the styled responsive homepage; the root stylesheet
  and JavaScript each returned HTTP 200.
- Legacy sites returned 404 because they still had a single-page presentation
  but no published page-builder page. Ran `sites:convert-to-pages` without
  `--force`: existing page-builder sites were skipped, old presentation rows
  were retained, and published legacy sites gained current pages. The four
  original E-commerce/Dynamic demo hosts each returned HTTP 200 afterward.
  The Modern Store and Business Professional demo pages were also inspected in
  the browser with their restored styles.
- Created a new local verified `super_admin` account for the owner at
  `local.superadmin.20261216@example.test`. Its generated password was delivered
  only in chat; it is absent from Git and this status file.
- Full suite passed against an isolated PostgreSQL 14 `roadmap_test` cluster:
  **167 passed, 2688 assertions**. The cluster was stopped afterward; its
  ignored data remains under `storage/framework/testing/pg-latest` for a future
  test run. `npm run build`, `node --check` for the start/cleanup scripts and
  `git diff --check` passed. The user's existing `.claude/launch.json` edit
  remains uncommitted.
- Refreshed the shareable `shopify-clone-team-docker.zip` from the current source
  after this merge and repair. The ignored archive includes the four new
  template packs and excludes local `.env`, credentials and runtime data.

## Template categories and gallery search — 2026-12-16

- Added central `template_categories`, nullable template assignment, and colour search terms. Existing store/website templates were categorized by migration. The hotel booking category contains two published hotel templates.
- Super admin can add and delete categories. Deleting keeps templates and sets their category to null. Template create/edit screens can assign a category and colour terms.
- The owner template picker defaults to All, filters by category, searches the central database across name, description, style, palette hex and colour terms, then paginates 12 per page. Empty categories are omitted from the owner picker.
- Local migration passed. PostgreSQL feature tests: `SiteTemplateTest` and `TemplatePreviewTest` passed together (10 tests / 189 assertions), including authorization, category deletion, database-wide search and pagination. Browser: super admin saw category controls and both hotel templates marked In gallery; owner saw both under Hotel booking and a `plum` search returned House of Noor only. The picker queries before paginating at 12 items.

## Hotel booking templates — 2026-12-16 (foundation implemented)

- Published `hotel-grand-atlas` (collection) and `hotel-house-of-noor` (personal brand with multiple locations). Their previews use separate layouts and colour presets; the user picker displays both in Hotel booking. Central and tenant migrations ran locally, including `sites:migrate` across 21 sites with zero failures.
- Each hotel tenant has its own locations, room types, units, nightly rates, per-date inventory/rate overrides, and booking requests. Guests can filter by location, stay dates, guest count, maximum price and amenity. Requests remain pending until the owner approves or rejects them; approval locks the booking and room row and rechecks each stay night. Public pages and booking submissions require a published site. A queued decision email uses the site owner's address as sender.
- `HotelBookingTest` passed on isolated PostgreSQL (2 tests / 35 assertions): both previews, tenant isolation, unauthorized owner access, unpublished booking rejection, live page and stays route, overlapping 1-unit approval rejection, and decision job dispatch. The template suite passed separately (10 tests / 189 assertions). `npm run build`, `php artisan view:cache`, and `git diff --check` passed. Browser showed the styled Grand Atlas preview and both hotel entries in the owner and super admin galleries.
- Initial full regression run: 168 passed, 2 failed because the authorization-only `ProvisioningAccessTest` does not migrate a database and the new gallery query required `template_categories`. Updated that test to mock the gallery only for its authorized GET checks. Reran `ProvisioningAccessTest`, `HotelBookingTest`, and `SiteTemplateTest`: 22 passed / 244 assertions. The clean full suite then passed: **170 tests / 2751 assertions** on isolated PostgreSQL.
- The two temporary local browser smoke accounts used for gallery checks were deleted after testing; neither owned a site. The existing owner-created local super admin account was left unchanged.

## Custom code in the editor — 2026-12-17 (local implementation)

- Added **Custom HTML, CSS & JS** from the editor's Site menu. The dedicated screen lets a site manager choose **Every public content page** or one page, save draft code, and publish it with page/theme drafts. Inputs are scoped to the tenant and limited to 20 KB HTML / 50 KB CSS / 50 KB JS per scope. The fields are escaped in the editor; only published code appears on public content pages (builder pages, shop, categories, collections, product/project details and hotel pages). CSS/JS are served as separate tenant-host assets with `nosniff` and `no-store`; raw HTML is inserted near the end of the body. Code is excluded from private previews, the editor, checkout, cart and customer account pages. Custom JS/HTML are trusted site-manager capabilities and can execute on the site's public origin.
- The hotel homepage uses the Home page code plus site-wide code; ordinary builder pages use their own page code plus site-wide code. The existing hotel page editor still shows the generic business preset, so its visual sections remain separate from the hotel homepage. Custom code for Home does apply to the hotel homepage.
- Local `sites:migrate`: 22 sites checked, zero failures. Frontend build and Blade cache passed. Targeted PostgreSQL tests verified global/page scope, draft changes not appearing live, CSS/JS assets, tenant isolation, authorization, and no code on cart. The legacy migration simulation was updated for the new table. **Full suite passed: 172 tests / 2811 assertions** on isolated PostgreSQL.
- Browser review of the private editor was interrupted when the existing login session expired; the tab now shows the login page. Browser UI confirmation after signing in remains pending. No account credential was changed.
- **Still open:** The generic page editor starts from the business preset for hotel sites; edits to those generic pages do not change the special hotel homepage. Hotel photos and hero copy are fixed template assets, not editable in the hotel admin. SMTP authorization of each owner's From address and actual delivery have not been tested because production credentials are not configured. Browser booking through a newly provisioned live site and mobile viewport review remain to be done. Do not call hotel site customization or production email complete yet.

## Latest branch integration — 2026-12-17

- Committed the custom-code editor changes from `vishal` and merged them into `main`. The first integration commit was pushed to `origin/main` before taking changes from the other branches.
- Merged `origin/feature/leads` into `main`. That branch contains the newer Tadka, Haveli, Hotel 2 and Food 2 template work and tenant lead forms; its hotel and template topic branches are ancestors of it. Kept both the hotel-specific public homepage route and the lead form page context during conflict resolution.
- Updated the template form coverage test to exempt the two booking templates, whose booking flow is covered by `HotelBookingTest`. The complete isolated PostgreSQL suite passed: **236 tests / 7933 assertions**. Frontend build and Blade compilation passed. No production SMTP or payment keys were used.
- After syncing `main` and `vishal`, the local `sites:migrate` command checked 22 sites with zero failures and added the leads table where pending. Imported `food-2`, `handloom-boutique`, `haveli-stays`, `hotel-2`, and `tadka-kitchen` into the local template gallery as version 1. The owner's `.claude/launch.json` port edit remains local and uncommitted.

## Plans compared with the code — 2027-01-01

This section supersedes every "still open" list above. Built since those lists were written: shipping, payments, shopper password reset, lead forms, inventory and its analytics, AI assistants and chat inbox, calendar, plans, add-ons and checkout, product variants and compare prices, editor history, sitemap and security headers.

Finished in this round (branch `vishal`):

- **Booking pages anywhere:** a booking page as a page of a site, one line of code for other websites, the chatbot on booking pages, private links for hidden meeting types.
- **The platform's own website:** home, About and a sales page for each tool (`App\Platform\SalesPages`, `App\Services\SalesSite`). They are not routes, because a route would take the address from customers' sites; a page published on the platform's own website comes first. Prices and limits come from Plans & add-ons, and a tool that is off is not sold. "The people behind it" shows once `PLATFORM_COMPANY` and `PLATFORM_COMPANY_EMAIL` are set.
- **Forgotten password for platform accounts** (`App\Services\AccountPasswords`). A new password, also from the account settings, signs the other devices out.
- **New-order email to the store's owner:** at once for cash on delivery, after the payment for online orders.
- **Delete a product or a project.** Orders keep their own copy of the name and price.

Then built, from the list of what was missing (branch `vishal`):

- **Payment gateways:** Razorpay, PhonePe, Paytm and Stripe, for the platform and for each store, with test and live keys side by side. Keys go in at Platform → Payment gateways. The same screen has a checklist of what a gateway's reviewer looks for; the legal pages it needs are written from the company details.
- **Platform:** two-step sign-in (`TWO_STEP_REQUIRED`, on in production), an activity log, customers and sites with suspend, deleting a site or handing it over.
- **Stores:** time zone (`PLATFORM_TIMEZONE` until a site chooses), GST and invoices, coupons, customers, product import from CSV, abandoned carts with one reminder, wishlist.
- **Sites:** blog, redirects (also made by themselves when a page's address changes), publishing at a set time, visitor counts without cookies, own domains (`SITE_SERVER_IPS`, `deploy/hosterdaddy/site-domains.sh`), the editor's page as a hotel's home page.
- **AI chat:** an answer is shown while it is written, but not before its quotes are found in the sources (`ChatPlayground::draft`). Search by meaning (`KnowledgeMeaning`, off until switched on at Platform → AI providers → Check the bill). The same screen compares our token counts with the provider's.
- **Server:** every test runs on GitHub before a deploy (`.github/workflows/tests.yml`), a nightly backup and a weekly restore test. The timers must be installed once: sections 8 and 11 of `deploy/hosterdaddy/README.md`.

Not tried yet, because it needs accounts, keys or the server: a real payment with any gateway, delivery by the production SMTP, a real domain with its certificate, the backup and domain scripts on the server, the test run on GitHub, and a real AI answer with streaming or search by meaning. The policy texts need a lawyer's eye.

## One account per person, Connect and setups (2027-01-02)

Written on `vishal`, not pushed. To put it live: back up the database, `php artisan migrate`, look at `php artisan accounts:report` and `php artisan accounts:merge` (a trial), then in maintenance mode `php artisan accounts:merge --really`. Undo per person with `--undo`. Since 2027-01-02 the release runs it by itself, and no screen offers a choice among one’s own places any more.

## Google: sign-in and Meet links (2027-01-02)

- **Platform → Google** holds one client ID and secret (encrypted, `App\Services\GoogleApp`). Until they are saved, nothing of Google shows. `GOOGLE_CALENDAR_CLIENT_ID/SECRET` still work and are used when nothing is saved there.
- **Continue with Google** is on login, signup and the public checkout once it is switched on. `users.google_id` holds who it is. An account with the same confirmed address is used; one that was never confirmed is handed to the real owner and its old password ends. Two-step sign-in and locks still count.
- **Google Meet** is a place for meetings (`google_meet`), in every plan. Each host connects Google under Business hours; the link is made in an event in their calendar (`GoogleCalendar::meetLink`) and saved on the booking. The confirmation waits up to about 40 seconds for it and then goes out without it; the booking page shows it later. A new host gets a new link. The switch is "Google Meet" under Sidebar & tools.
- Not tried with a real Google account yet: it needs real keys. Google has to verify the app before people who are not test users can connect a calendar.

## Push notifications for the whole tool (2027-01-02)

- **One service**: `App\Services\Push\Alerts` (`site`, `account`, `people`, `platform`) queues `TellPeople` after the database commit; that finds who may know, follows their choices and hands each device to `SendWebPush`. It never throws: a failed notification never stops an order or a booking.
- **Told at once**: orders (own store and marketplaces), bookings and hotel requests, visitors who ask the chatbot, form messages, new customers and reviews, parcels delivered/returned/lost, plan and wallet, websites and addresses, team changes, sign-in safety, and the platform's own sales for super admins.
- **Everything else on the Home list** (low stock, a courier, calendar or marketplace that stopped) is compared every 10 minutes by `push:needs` (`App\Services\Push\NewNeeds`). The first look only learns what is already there.
- **Limits**: a chat notifies once in 3 minutes; after 30 notifications in 10 minutes a person gets one "A lot is happening". Nobody is told about their own change.
- **Turning it on**: a card on Home and Account settings → Notifications, once per device. Choices are in `push_choices`. An iPhone needs Studio on its Home Screen first (`public/studio.webmanifest`).
- Needs the migration `2027_01_31_000001_create_push_choices`, the queue worker and the scheduler. Not tried yet with a real phone.
