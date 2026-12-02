# Multi-Tenant Website Builder SaaS — Master Implementation Plan

**Purpose:** This is the master product, architecture, security, implementation and testing specification for continuing the existing Laravel project. It is written to be used by Claude Desktop / Claude Code as the project execution brief.

**Product direction:** A hosted multi-tenant SaaS where a customer signs up, chooses either **E-commerce** or **Dynamic Website**, selects an available platform subdomain, chooses and pays for a plan, selects a template, and then manages an independent website from its own admin panel. The platform owner operates a separate super-admin control plane.

**Primary engineering priorities, in order:**
1. Tenant isolation and protection against cross-tenant data access.
2. Correct authorization, account security, secure provisioning and safe payment handling.
3. Reliable feature entitlements and usage limits.
4. Fast pages, efficient database access, queue-based work and controlled resource usage.
5. Maintainable implementation that follows the current project's conventions.

> This is an implementation specification, not a claim that all listed capabilities already exist. Claude must inspect the repository and prove each implementation with tests. Never mark a feature complete because a screen or button exists.

---

## 0. Mandatory instructions for the implementation agent

### 0.1 Work in the existing repository; do not start a replacement project

The uploaded project is the source of truth. Before editing:

1. Run `git status --short` and inspect the current branch. Do not discard, overwrite or reset user changes.
2. Read this entire document and `UI_UX_SCREEN_BY_SCREEN_PROMPT.md`.
3. Read `.claude/skills/laravel-best-practices/SKILL.md` and the relevant rule files under `.claude/skills/laravel-best-practices/rules/` before touching Laravel code. At minimum read `architecture.md`, `security.md`, `validation.md`, `db-performance.md`, `eloquent.md`, `migrations.md`, `queue-jobs.md`, `error-handling.md`, `routing.md`, `testing.md`, `caching.md`, `events-notifications.md`, and `blade-views.md`.
4. Inspect sibling implementations and follow the existing project's conventions first. The codebase's own skill says consistency comes first; do not introduce a second competing pattern without a written reason.
5. Inspect `composer.json`, `composer.lock`, `package.json`, `package-lock.json` (if present), migrations, route registration, middleware, service providers, models, views, tests and tenancy configuration.
6. Build a current-state inventory and a plan for the next small implementation slice before editing.
7. Do not change `.env`, production credentials, payment keys, existing user data or deployment secrets. Update `.env.example` only when necessary and never insert real credentials.
8. Do not run destructive commands such as `migrate:fresh`, database drops, tenant deletion or destructive seeders against any environment containing user data. Use a dedicated test database.
9. Keep changes small enough to review. Avoid a giant one-shot rewrite.

### 0.2 Preserve the project's coding approach

The existing code uses this general flow:

```text
Route
  -> Middleware
  -> Form Request (validation + request authorization)
  -> Controller
  -> Service / Service Interface
  -> Repository Interface
  -> Repository Implementation
  -> Model / Database
```

Retain this as the default for application features. Use constructor dependency injection and the existing interface-binding approach. Controllers should coordinate HTTP input/output, not contain business rules or large database queries. Form Requests should validate request data and enforce request-level authorization; policies/gates must still authorize resource-level operations. Services own business orchestration. Repositories own data access where the project's existing pattern uses repositories.

Use Jobs for long-running or retryable processes (tenant provisioning, imports/exports, backups, report generation, AI processing, bulk mail and analytics aggregation). Do not put expensive work inside the HTTP request.

Do not introduce a second architecture such as a separate API framework, a frontend SPA, CQRS, event sourcing or microservices unless an evidence-based need is documented. A modular Laravel monolith is the preferred starting point.

### 0.3 Mandatory implementation loop

For every phase and every feature slice, follow this loop until the checks pass:

1. **Inspect:** read existing related code, current tests and package APIs.
2. **Plan:** list files to add/change, data changes, risks and test cases.
3. **Implement:** make the smallest complete change.
4. **Review:** inspect the complete diff for security, authorization, tenancy context, validation, data exposure and query performance.
5. **Test:** run relevant unit/feature tests and the frontend build.
6. **Fix:** investigate the real cause of failures; do not weaken or delete tests to make the build green.
7. **Retest:** rerun the failed tests, all related tests, then the full suite when appropriate.
8. **Report:** list implemented behavior, files changed, commands run, pass/fail results and known blockers.

Repeat the loop after each meaningful fix. Do not claim a test passed if it was not executed. If a test cannot run because a service, database, browser or credential is unavailable, record the exact blocker and add the test so it can run in a configured environment.

Maintain these project records as implementation progresses:

- `IMPLEMENTATION_STATUS.md` — phase, feature, status, tests, blockers and next slice.
- `ARCHITECTURE_DECISIONS.md` — decisions, alternatives, reasons and consequences.
- `SECURITY_TEST_MATRIX.md` — isolation/security scenarios and pass/fail evidence.
- `CHANGELOG.md` — user-visible and architectural changes.

### 0.4 No fabricated functionality

- No dead buttons, fake save actions, nonfunctional filters, fake charts or success toasts without persistence.
- No pretend payment success. A subscription becomes active only after verified payment confirmation or an explicit free/trial rule.
- No fake AI response presented as a real provider call. Demo data must be visibly labelled.
- Do not create fake analytics that imply real visitors or revenue. Use seeded demo data only in a development/demo environment.
- Every error, empty, loading, success, disabled and permission-denied state must be designed and implemented.
- Use real authorization on the server for every sensitive action, not only hidden UI controls.

---

## 1. Existing repository baseline — preserve and improve

This section records what was present in the uploaded project archive. It is a baseline for Claude to verify against the live working tree, because files may have changed since the archive was created.

### 1.1 Confirmed stack from the archive

| Area | Observed baseline |
|---|---|
| PHP | `^8.3` in `composer.json` |
| Laravel | `^13.0`; lockfile contained Laravel Framework `v13.6.0` |
| Multi-tenancy | `stancl/tenancy` `^3.10`; lockfile contained `v3.10.0` |
| Modules | `nwidart/laravel-modules` `^12.0`; lockfile contained `v12.0.5` |
| AI integration | `laravel/ai` `^0.6.1`; lockfile contained `v0.6.1` |
| Frontend tooling | Vite `^7`, Tailwind CSS `^4`, `@tailwindcss/vite` |
| Views | Blade templates |
| Database intent | PostgreSQL schema manager is configured in tenancy settings; `.env.example` currently defaults to SQLite |
| Queue/cache/session defaults | `.env.example` uses database queue/cache and database sessions; Redis variables are present |
| Application pattern | Controllers, Form Requests, services, repositories and interfaces are present in early form |

### 1.2 Existing implementation observed

- Central user registration/login exists in `app/Http/Controllers/Auth/AuthController.php`, `app/Http/Requests/Auth/AuthRequest.php`, `app/Services/AuthService.php` and `app/Repositories/Auth/`.
- New accounts are assigned the `guest` role by the auth repository.
- `App\Models\Tenant` extends the Stancl tenant model, uses `HasDatabase` and `HasDomains`, and currently exposes `id` and `owner_id` as custom columns.
- The misspelled module folder is `Modules/Tanent/` and contains the initial tenant controller, request, service, repository, route service provider, module provider and views.
- Tenant creation has two entry paths: `makeCommerce()` / `buildEcommerce()` and `makeWebsite()` / `buildDynamicWebsite()`.
- The tenant repository creates a tenant, associates the authenticated owner, creates a domain record, and attempts to create a PostgreSQL schema and run a category migration.
- Tenant migration folders currently contain only one sample `shample` table migration each: `database/migrations/tenant/Ecommerce/` and `database/migrations/tenant/Dynamicwebsite/`.
- `config/ai.php` defines multiple provider configurations, and a conversation migration exists. Provider configuration is not the same as an implemented AI product feature.
- `RoleMiddleware` exists, but its alias/registration and complete route coverage must be verified.
- `User::hasPermission()` currently checks add-ons but does not implement plan-feature entitlements.
- `AuthRequest::authorize()` is guest-oriented; authorization logic must be refactored as separate request types are added.
- `Modules/Tanent/app/Providers/RouteServiceProvider.php` loads module web routes with `web` middleware. The central `routes/web.php` also includes the module web routes inside an `auth` group. This route-registration arrangement needs one authoritative registration path and explicit middleware.
- `TenantRequest::authorize()` currently returns `true`; it does not establish owner/admin authorization.
- `TenantRepository` uses the user-provided `store_name` as the tenant ID even though the tenancy config specifies a UUID generator. It also constructs a raw SQL schema identifier and does not guarantee tenancy teardown in a `finally` block.
- `.env.example` defaults to SQLite while tenant configuration is PostgreSQL-schema-oriented; supported database strategy must be selected and configured consistently.
- Tenant build controllers currently return the raw exception message to the client.
- The main layout currently loads Tailwind from a CDN and Bootstrap CSS, while Vite and Tailwind 4 are also present in the build manifests. Consolidate styling to a single deliberate frontend approach.
- The current meaningful test coverage is extremely limited; the example feature test only checks the root page.

### 1.3 First repair targets — do these before product features

1. Resolve duplicate/ambiguous module route loading and require authentication plus authorization on central tenant-creation routes.
2. Register and test middleware aliases in Laravel 13's `bootstrap/app.php` configuration, or use the chosen Laravel policy/gate route approach consistently.
3. Replace request-derived tenant IDs with an internally generated immutable UUID. Keep a normalized public slug/subdomain as a separate unique field.
4. Stop constructing schema names from user input. Use Stancl's tenant/database manager lifecycle and verify the exact API against the installed `stancl/tenancy` v3.10 source/docs.
5. Select one database strategy (recommended initial path below) and make `.env.example`, `config/database.php`, `config/tenancy.php`, queue connections and migrations agree.
6. Wrap manual tenancy initialization in guaranteed cleanup (`try/finally`) or use the package's supported lifecycle/job facilities so tenant context cannot leak between operations.
7. Convert tenant creation into an idempotent provisioning workflow with durable state, retries, failure handling and safe compensation.
8. Implement role/permission policies and subscription entitlements separately. Do not use one `role` or `addons` JSON field as the full authorization system.
9. Stop exposing `$e->getMessage()` to end users; log structured server-side details with a correlation ID.
10. Add security and tenant-isolation tests before expanding the feature surface.

---

## 2. Product definition and account model

### 2.1 Product categories

The platform initially supports exactly two site categories:

1. **E-commerce** — online stores with products, categories, variants, inventory, carts, orders, customers, coupons, checkout, shipping and store analytics.
2. **Dynamic Website** — business websites and CMS sites with pages, blog/posts, navigation, forms, galleries, testimonials, landing pages, media and SEO.

The category is selected at site creation and determines the site admin navigation, enabled domain modules, template catalog and default data model. Category must be stored as a normalized enum/string key, e.g. `ecommerce` and `dynamic_website`; do not use display labels as database identifiers.

### 2.2 Workspace, tenant and site terminology

Use clear domain concepts:

- **Platform account:** identity that signs in to the SaaS control plane.
- **Workspace:** billing and ownership boundary. It can have owner and team members.
- **Tenant:** isolation boundary for customer data and runtime context. The current first release may use one tenant per site; keep the model flexible so a workspace can own more than one site later.
- **Site:** the website being managed. It has a category, chosen template, settings, publication state and one or more domains.
- **Storefront/customer account:** an end-customer identity who buys from an E-commerce tenant. This is not the platform account and is never globally shared across unrelated tenants.

If implementing full workspace abstraction immediately would delay the secure MVP, create a clear one-workspace/one-site relationship for the first release but do not overload `users.role`, `users.plan` or `tenant.id` to represent workspace, site and subscription at once.

### 2.3 Platform account roles

At minimum:

- `super_admin` — platform-wide privileged role, assigned only through trusted seed/administrative provisioning, never public registration.
- `support_admin` — explicitly scoped support permissions; cannot change platform ownership, secrets, payments or high-risk security settings unless granted separately.
- `customer_owner` — owns a workspace/site and billing.
- `customer_admin` — admin within an assigned workspace/site.
- `customer_staff` — narrower permission assigned by owner/admin.

A separate set of end-customer roles may exist inside an E-commerce tenant (customer, guest, etc.). These must not inherit platform super-admin permissions.

### 2.4 Onboarding journey

The intended customer flow:

1. Visit central platform marketing site.
2. Sign up with name, email and password.
3. Verify email before sensitive site provisioning and payment activity.
4. Create workspace/site.
5. Choose category: E-commerce or Dynamic Website.
6. Enter preferred subdomain slug; check availability against a normalized, reserved-name-aware central registry.
7. Choose billing currency and a plan valid for the chosen category.
8. Review feature limits and advertisement conditions.
9. Choose one of the currently available templates for that category (two per category initially).
10. Enter basic site details and logo/brand settings; allow later editing.
11. Complete platform subscription checkout, or activate a free plan/trial under explicit rules.
12. Verify payment by provider webhook (never trust only the browser redirect).
13. Dispatch tenant provisioning asynchronously.
14. Show a provisioning progress screen with retry/support state, not a blank admin page.
15. When provisioning succeeds, activate the site and route the customer to the correct category admin panel.
16. Show a setup checklist to help publish the website.

Free-plan provisioning may skip payment but must still pass all eligibility, quota and abuse controls.

---

## 3. Target architecture

### 3.1 Architectural style

Use a **modular Laravel monolith** initially. One Laravel deployment serves the central platform and tenant website/admin traffic. Modules are separated by responsibility, not deployed as independent microservices.

Keep the platform control plane (users, workspaces, tenant registry, domains, plans, subscriptions, payments, usage, support audit and platform monitoring) on the central database. Customer website business data lives in the tenant database/schema selected by the tenant runtime context.

A logical target structure (adapt to the existing module conventions rather than moving everything at once):

```text
app/
  Models/                 # Central models and shared contracts
  Enums/                  # Roles, site categories, states, currencies
  Policies/               # Resource authorization
  Http/Controllers/        # Central HTTP controllers
  Http/Requests/           # Central Form Requests
  Http/Middleware/        # Central and shared middleware
  Services/                # Cross-module business services
  Repositories/            # Existing repository pattern
  Jobs/                    # Provisioning, imports, reports, backups
  Events/Listeners/        # After-commit domain events
  Notifications/           # Customer/admin/security notifications
  Support/                 # Small cross-cutting utilities

Modules/
  Tenant/                  # Rename Tanent only as a controlled migration
  Billing/
  WebsiteBuilder/
  Ecommerce/
  DynamicWebsite/
  Analytics/
  AI/
  Monitoring/

resources/
  views/                   # Central public/auth/super-admin views
  css/                     # Vite-managed design system
  js/                      # Small progressive-enhancement scripts

resources/views/tenant/    # Tenant admin and storefront shells, if that fits the route setup
```

Do not create empty modules for decoration. Create a module when it has a clear boundary and actual functionality.

### 3.2 Request flow — central application

```text
Central domain request
  -> web/session middleware
  -> CSRF / request throttling as applicable
  -> authentication
  -> email verification where required
  -> role gate + resource policy
  -> Form Request validation/authorization
  -> Controller
  -> Service
  -> Repository / package adapter
  -> central database transaction
  -> after-commit event / job / notification
  -> response with safe DTO/view data
```

### 3.3 Request flow — tenant application

```text
Tenant host request
  -> validate/canonicalize Host header and resolve exact registered domain
  -> reject central domain from tenant routes
  -> initialize tenant context using Stancl middleware
  -> tenancy bootstrappers switch database/cache/filesystem/queue context
  -> validate tenant lifecycle status (active, not suspended/deleting)
  -> authenticate platform staff or tenant customer with correct guard/context
  -> authorize workspace/site membership and resource policy
  -> Form Request validation and authorization
  -> controller -> service -> repository -> tenant database
  -> response using tenant-specific theme/configuration
  -> tenancy context is safely reverted after request/job
```

Do not accept a `tenant_id` from request JSON, hidden inputs, query strings or client-controlled headers as proof of tenant ownership. Resolve the tenant from the registered host/domain or a server-side selected workspace/site membership. Request data may identify a tenant only when the API is explicitly designed for it and the identifier is verified against the authenticated identity and current membership.

### 3.4 Central database versus tenant databases

**Central database responsibilities:**

- Platform user identities and platform roles.
- Workspaces, tenant registry, site records and domain mappings.
- Workspace/site memberships and invitations.
- Plans, category-plan availability, feature definitions and plan-feature limits.
- Price catalog, currency, subscriptions, invoices, payment attempts and gateway webhook idempotency.
- Platform coupon codes and redemption rules.
- Tenant feature overrides/add-ons, usage ledgers and quota aggregates.
- Platform advertisement campaigns and placements.
- Support access/impersonation sessions and admin audit records.
- Security events, health summaries, central notifications and backup metadata.
- Central jobs/queue metadata where configured.

**Tenant database/schema responsibilities:**

Shared website data:

- Site settings and brand profile.
- Theme configuration and template version.
- Pages and page sections.
- Navigation menus and menu items.
- Media metadata and tenant file references.
- SEO metadata, redirects and structured content settings.
- Forms and submissions.
- Tenant-level staff mapping only if not held centrally; avoid duplicating identities without a deliberate identity design.

E-commerce-specific data:

- Product, product variant, category/collection, inventory and stock movement.
- Customer profile and customer addresses.
- Cart, cart item, order, order item, payment transaction reference, refund, shipment and return.
- Store coupons/discounts, reviews, wishlist and abandoned-cart events.
- Tax and shipping configuration.

Dynamic-website-specific data:

- Blog posts, categories, tags and authors.
- Galleries, testimonials, FAQs, landing pages and custom content types.
- Enquiries and form submissions.
- Booking/appointment entities only when the booking feature is included in a plan and scope.

Do not keep merchant buyer records in the central platform user table. Do not mix platform SaaS coupons with merchant store coupons. Use distinct models/table namespaces and clear terminology.

### 3.5 Tenant storage strategy

The archive config is oriented toward PostgreSQL with schema-per-tenant, but `.env.example` defaults to SQLite. Resolve this mismatch before adding production tenant features.

**Recommended first implementation:** use PostgreSQL with Stancl's supported PostgreSQL schema manager if the deployment and team are comfortable operating schema-per-tenant. Use the package's tenant/database manager and lifecycle events/jobs; do not hand-roll schema creation or inject schema identifiers into raw SQL.

**Isolation caveat:** schema-per-tenant is an application/database organization boundary, not automatically a hard security boundary when the same database role can read every schema. Configure least-privilege database permissions where practical, verify `search_path` behavior, prohibit user-controlled schema selection, and test that tenant A cannot query tenant B. If the intended security posture or regulatory/customer needs require stronger blast-radius isolation, use one database per tenant (or dedicated database credentials/instances for premium/enterprise tenants). Record the trade-off in `ARCHITECTURE_DECISIONS.md`.

Do not support SQLite for production schema-per-tenant unless you implement and test an explicit supported SQLite provisioning strategy. SQLite may still be used for isolated unit tests that do not test tenant database provisioning.

### 3.6 Tenant identification and domains

Initial domain plan:

- Central platform domain, for example `platform.example.com` or `example.com`.
- Platform-issued wildcard subdomains: `{slug}.example.com`.
- Custom domains can be a later release after ownership verification and SSL provisioning are designed.

Requirements:

- Maintain an explicit list of central domains in tenancy configuration.
- Use the supported Stancl domain/subdomain initialization middleware on the correct routes.
- Reject requests for tenant-only routes on central domains.
- Normalize hostname case, trailing dots and internationalized domain handling consistently.
- A public slug is not the internal tenant ID. Use immutable UUIDs internally and a separate slug field.
- Only permit a defined slug character set, e.g. lowercase letters, numbers and hyphens, with length constraints and no leading/trailing hyphen.
- Maintain a reserved slug list: `www`, `admin`, `api`, `app`, `mail`, `support`, `billing`, `static`, `assets`, `cdn`, `status`, `help`, `root`, `security`, `login`, `register`, `dashboard` and other platform/system routes.
- Enforce database unique constraints on normalized slug and normalized domain, not just frontend availability checks.
- Availability checks are advisory; creation must repeat the unique check transactionally to handle races.
- The reverse proxy must preserve/validate host headers and route only expected hosts.
- Use wildcard DNS and a valid wildcard TLS certificate for platform subdomains.
- Custom domain verification must require DNS challenge/ownership proof before attaching the domain. Do not trust a user-entered domain string alone.
- Domain changes must invalidate tenant resolver cache and relevant routing caches.
- Do not redirect or resolve unknown tenant hosts to another tenant by fallback.

### 3.7 Tenant lifecycle and provisioning state machine

Use an explicit state machine, for example:

`pending_payment -> payment_confirmed -> provisioning -> active`

Failure and account states:

`provisioning_failed`, `suspended`, `past_due`, `cancellation_pending`, `deleting`, `deleted`, `archived`.

Rules:

- A paid plan is not active until a valid provider webhook/verified server-side payment check confirms payment.
- A free/trial plan may follow its explicit activation policy.
- Provisioning is a queued, idempotent job, not a long HTTP request.
- Use unique operation/provisioning IDs and a lock so duplicate requests/webhooks cannot provision the same tenant twice.
- Persist each step and last error code safely.
- Steps: verify central records -> allocate tenant -> create database/schema via package -> run common migrations -> run category migrations -> seed required defaults/template -> create media namespace -> initialize essential settings -> verify tenant health -> activate tenant/domain.
- Use retries with bounded attempts and backoff. Make every step safe to retry.
- If a stage fails, leave a diagnosable `provisioning_failed` state and perform a controlled compensating cleanup where safe. Never delete user data silently.
- Ensure tenancy is reverted in `finally` for any manual initialization.
- Dispatch dependent jobs/notifications after database commit.
- Provide an admin retry action that checks state and idempotency.
- Run a health check against the tenant after migration before marking it active.

### 3.8 Migration policy

- Keep central migrations and tenant migrations separate.
- Common tenant migrations are applied to every tenant; category-specific migrations are applied only for that site's category.
- Keep migrations additive and reversible where possible.
- Never edit an already-deployed migration to change production schema; create a forward migration.
- Use explicit migration paths/namespaces and record which tenant schema version has been applied.
- Test migrations against a fresh tenant for each category and against an existing tenant upgrade.
- Back up tenant data before risky schema migrations; use maintenance/compatibility strategy for long migrations.
- Do not run all tenant migrations synchronously from a customer-facing controller.
- Test category migration paths cannot apply the wrong category tables.

---

## 4. Security and data isolation — release-blocking requirements

Security is not a plan feature. Every tenant and every plan receives the same foundational isolation controls.

### 4.1 Isolation model

Enforce all applicable layers:

1. **Host/domain isolation:** each tenant site resolves from a verified central domain mapping.
2. **Context isolation:** Stancl tenancy is initialized before tenant data access and reverted after request/job execution.
3. **Database isolation:** tenant database/schema connection is selected by trusted server-side tenant context; central models use explicit central connection where required.
4. **Authorization isolation:** authenticated user must belong to the workspace/site and have permission for the action/resource.
5. **Storage isolation:** tenant files have tenant-specific private paths/buckets and authorization checks.
6. **Cache isolation:** tenant ID is in cache namespace/tags; no shared mutable tenant-specific cache key.
7. **Queue isolation:** jobs carry tenant identity explicitly and initialize/revert tenancy safely. Central jobs use a central queue connection/context.
8. **Analytics isolation:** event ingestion and reporting always scope by verified site/tenant; one merchant cannot query another merchant's events.
9. **AI isolation:** knowledge sources, embeddings, vector filters, conversation memory and retrieval are tenant-scoped.
10. **Export/backup isolation:** exports and backup download links authorize the tenant and are short-lived/private.

Never assume a global scope, hidden UI element or random UUID alone prevents data leakage.

### 4.2 Authentication

Implement:

- Password hashing using Laravel's supported hash manager and secure password policy.
- Email verification for platform accounts before site activation, payment changes or high-risk activities.
- Password reset using signed/time-limited reset tokens and throttling.
- Login throttling per account/IP plus progressive abuse controls; avoid locking out victims permanently.
- Session regeneration after login and privilege changes; invalidate sessions on logout/password reset/account compromise.
- Secure session cookie attributes in production: Secure, HttpOnly, appropriate SameSite, HTTPS-only, carefully scoped domain/path.
- MFA/TOTP for super admins and strongly recommended for tenant owners; recovery codes must be securely handled.
- Recent-authentication challenge for payout/payment credential changes, impersonation, domain ownership changes, account deletion and privilege elevation.
- Email-change verification and security notifications.
- Account states: active, pending verification, suspended, locked/recovery required, deleted/anonymized as permitted.
- Do not expose account existence through excessively detailed login/reset responses.

Use Laravel's session guard for the central browser application unless the actual API/client requirements justify Sanctum. Do not add API token complexity without a need.

### 4.3 Authorization and RBAC

- Keep platform role, workspace membership role, tenant staff role and storefront customer role separate.
- Use policies for resource operations (view/update/delete product/order/page/site/etc.) and gates for platform-level capabilities.
- Register middleware aliases correctly in the Laravel 13 bootstrap configuration if aliases are used.
- Every route/action must have server-side auth and authorization.
- Every resource query must be scoped to the authorized workspace/site or current tenant. Do not rely only on route IDs.
- Use scoped route model binding where appropriate.
- Use allowlists for roles, site categories and feature keys.
- Do not accept `role`, `is_super_admin`, `plan`, `owner_id`, `tenant_id`, `permissions` or `subscription_status` as mass-assignable public registration fields.
- Assign the default customer role on the server only.
- Super-admin authorization must be based on trusted central records and MFA/step-up for sensitive actions.
- Never let tenant admins grant platform roles.

### 4.4 Tenant context safety

- One request must resolve to at most one active tenant context.
- Never initialize tenant context from an unverified query parameter.
- Avoid manually switching contexts in application code where automatic middleware/job support is available.
- If manual initialization is necessary, always use `try/finally` to call the supported end-tenancy/revert mechanism.
- Verify all connections, cache managers, filesystem roots and queue connections revert after a tenant operation.
- Use explicit central connection for central models/jobs where needed; verify behavior against the installed Stancl version.
- Do not run unscoped raw SQL or use a fixed tenant connection in central code without a deliberate and tested reason.
- Tenant migration/provision jobs must be idempotent and must not leak context to the next job handled by a worker.

### 4.5 Database and input safety

- Use Eloquent/query builder parameter binding; never concatenate user input into SQL.
- SQL identifiers cannot be parameter-bound: never build a schema/table/order-by identifier from request input. Use package-managed, server-generated identifiers and strict allowlists.
- Validate all input with dedicated Form Requests and `$request->validated()` / validated DTOs; do not use `$request->all()` for persistence.
- Normalize slug, domain, email and currency before uniqueness checks, then enforce unique indexes in the database.
- Add foreign keys and indexes where appropriate.
- Use transactions around central business state changes; use row locks/unique constraints/atomic updates for concurrent quota, inventory and coupon redemption.
- Do not expose stack traces, SQL errors, filesystem paths or raw exception messages to clients.
- Use optimistic locking/version numbers where concurrent edits could overwrite data.

### 4.6 XSS, CSRF, SSRF, file uploads and user-authored content

- Use escaped Blade output (`{{ }}`) by default. Only render sanitized allowlisted HTML where rich text is required.
- Use CSRF protection for browser state-changing requests; do not exempt routes casually.
- Apply an appropriate Content Security Policy and security headers; keep any necessary external assets explicit and limited.
- Never execute arbitrary PHP, Blade, shell commands or user-uploaded scripts for themes, page sections or custom widgets.
- Site builder components must be an allowlisted registry of safe components with schema-validated settings.
- If custom HTML is supported, sanitize it, disallow scripts/event handlers/unsafe URLs, isolate it where practical and gate it behind explicit admin policy. Prefer not supporting arbitrary HTML in the first release.
- SSRF protection: server-side URL fetchers (SEO preview, image import, webhook tests, URL metadata) must block private, loopback, link-local, metadata and internal network addresses; re-check DNS resolution and redirects; limit protocol, timeout and response size.
- Validate uploads by server-detected MIME, allowed extensions, file signature, size, image dimensions and tenant quota. Do not trust client MIME alone.
- Store private uploads outside the public web root or in private object storage. Use random/UUID object names, never executable paths, and issue expiring signed URLs after authorization.
- Scan/quarantine risky file types when feasible. Serve user content with safe content disposition and correct content type.
- Protect against path traversal and SVG/script payloads; sanitize or rasterize SVG where appropriate.

### 4.7 API, webhooks and integrations

- Rate limit login, signup, password reset, subdomain checks, checkout, AI endpoints, search, upload, exports and all public forms.
- Validate webhook signatures using the gateway's documented method; reject invalid signatures.
- Store webhook event IDs with unique constraints for idempotency; handle repeated/out-of-order events safely.
- Do not trust browser return URLs as proof of payment.
- Use HTTPS and explicit connect/read timeouts on external HTTP calls; bounded retries with exponential backoff and jitter.
- Restrict outbound integration hosts where possible; store provider secrets encrypted and never show them again in full after saving.
- Use an allowlisted return/redirect URL policy to prevent open redirects.
- Keep CORS restricted to actual origins; do not use wildcard credentialed CORS.

### 4.8 Logging, audit and privacy

Keep distinct systems:

- **Technical logs:** exceptions, performance, worker errors, database/provider failures.
- **Security events:** authentication abuse, invalid access, suspicious host/domain, authorization denials, malicious input detections.
- **Business audit logs:** who changed what, when, for which tenant/site/resource, and through which UI/API/admin session.
- **Analytics events:** customer website traffic and behavior, with suitable privacy controls.

Log fields should include event ID, timestamp, severity, environment, request/correlation ID, actor ID if known, tenant/site ID if known, action, outcome, source IP, route/job, and safe structured metadata. Redact passwords, session cookies, access tokens, payment credentials, secret keys, card data and sensitive personal fields. Restrict log viewer access and set retention policies. Audit records should be append-only from the application perspective; do not allow tenant users to edit or delete platform security/audit history.

### 4.9 Super-admin impersonation

Implement impersonation as a controlled support session, not as an unlogged password bypass:

- Only super-admin or specifically authorized support roles.
- Require MFA/recent re-authentication and a mandatory reason/ticket reference.
- Record admin ID, target user/workspace/tenant/site, reason, IP, request ID, start/end, source session and all actions performed.
- Use a short-lived, revocable impersonation session.
- Display a clear persistent banner and make exit obvious.
- Prefer read-only mode by default; write access must be explicitly granted and audited.
- Do not allow impersonation to change payment destination, reveal secrets, disable MFA, change platform owner or elevate privileges.
- Notify the customer owner when policy requires it.
- Provide an emergency revoke-all-impersonations control.

---

## 5. Plans, subscriptions, entitlements and quotas

### 5.1 Plan model

Plans are category-specific and currency-priced. Example product plan names can be Free, Starter, Growth, Premium and Enterprise, but names/prices/limits must be admin-configurable rather than hard-coded.

Each plan needs:

- Name, code, category applicability and active/archived status.
- Monthly and annual price per supported currency.
- Trial rules, billing interval and grace period.
- Feature entitlements.
- Numeric quotas and quota units.
- Overage policy (block, prompt upgrade, top-up, or charge where explicitly supported).
- Advertisement policy (`platform_ads_enabled`).
- Template availability.
- Support level and add-on eligibility.
- Version/effective dates so existing subscriptions can retain agreed terms when plan catalog changes.

Do not store a mutable plan name or feature list only on the user row. Use subscription/plan records and an entitlement resolver.

### 5.2 Feature catalog

Create central feature definitions using stable keys, e.g.:

- `site.ecommerce`
- `site.dynamic_website`
- `builder.visual_editor`
- `builder.custom_sections`
- `seo.basic`, `seo.advanced`
- `analytics.basic`, `analytics.advanced`
- `ai.content_generation`, `ai.admin_assistant`, `ai.storefront_chatbot`
- `storage.media_bytes`
- `database.storage_bytes`
- `products.count`
- `staff.seats`
- `domains.custom`
- `templates.premium`
- `ads.platform_enabled`
- `exports.enabled`
- `backups.frequency`

The key names above are examples; finalize a documented registry and use constants/enums or a single source of truth. Never repeat plan logic in controllers, Blade templates and individual services.

### 5.3 Entitlement resolution

Create one central entitlement service. At request/job time it must resolve:

`active subscription + plan version + purchased add-ons + approved admin overrides + subscription state + quota usage`

Return a clear decision: allowed/denied, limit, used, remaining, reset date, and user-facing reason. The exact data must be based on the authorized workspace/site.

Subscription state must be considered. Past-due/cancelled/expired/suspended tenants should follow an explicit access policy (e.g. read-only/grace period, storefront banner, billing-only admin), not accidental access.

### 5.4 Quota meters

Meter separately:

- Tenant database storage (actual or measured database size; define whether indexes/system overhead count).
- File/media storage bytes.
- AI input/output tokens or normalized credits and provider cost.
- Product count.
- Staff seats.
- Published pages/posts where plan-limited.
- Monthly visits/page views or bandwidth if offered.
- API requests or automation runs if offered.
- Backup retention/size if plan-limited.

Requirements:

- Atomic reservation/increment and reconciliation to prevent race-condition overshoot.
- Meter usage using central ledgers/aggregates; do not calculate enormous usage totals on every request.
- Store timestamp, tenant/site, meter, quantity, source/action, idempotency reference and billing period.
- Periodic reconciliation jobs compare metered usage with actual storage/database/provider usage.
- Warn at configurable thresholds (e.g. 70/85/95/100%).
- Block or degrade only the feature exceeding the limit. Do not randomly disable unrelated site functionality.
- Never delete existing customer data solely because a quota was reached.
- Allow paid top-ups or plan upgrade if enabled.
- Admin overrides require expiry, reason and audit record.

### 5.5 Subscription lifecycle

Support:

- Free plan activation.
- Monthly and annual subscriptions.
- Trial period (optional, plan-configured).
- Upgrade and downgrade with prorating policy only if gateway/provider implementation supports it safely.
- Renewal and payment retry.
- Grace period and past-due status.
- Cancel at period end and immediate cancel policy.
- Refund/chargeback state updates from verified webhooks.
- Invoice/receipt history.
- Subscription pause only if policy is defined.
- Tenant export and deletion request workflow.

---

## 6. Billing and payment architecture — INR and USD

### 6.1 Separate the two payment domains

There are two completely different payment paths:

1. **SaaS billing:** a website owner pays the platform for a subscription/add-on. Money is paid to the platform merchant account.
2. **Storefront checkout:** a buyer pays the merchant who owns an E-commerce tenant. Money belongs to that merchant, using the merchant's configured gateway/merchant account.

Do not mix these orders, payment tables, merchant credentials or webhook endpoints. Do not route all tenant sales through the platform's own merchant account and later distribute funds unless the business has deliberately implemented an approved marketplace/connected-account structure and obtained appropriate professional advice/provider approval.

### 6.2 Gateway abstraction

Create a provider adapter interface with methods conceptually equivalent to:

- create checkout/payment session
- verify webhook signature
- fetch payment status server-side
- issue refund where supported
- normalize provider event to internal event
- expose provider capabilities/currency support

Keep provider-specific fields in a provider payload/reference table, not scattered through controllers. A plan can have different provider configuration based on currency/market.

Do not choose a provider solely from code convenience. Confirm live merchant onboarding, supported currency, recurring billing, webhook reliability, refunds and international availability before committing to one.

### 6.3 Money and currency correctness

- Use ISO currency codes such as `INR` and `USD`.
- Store money as integer minor units (paise/cents) plus currency; never use PHP floating-point arithmetic for amounts.
- Use a currency-aware money/value object or one consistent helper/service.
- Store the currency and immutable price snapshot for each checkout, payment and invoice.
- Do not silently convert one tenant's price/currency during renewal.
- Define FX rate source/time and rounding only if conversions are needed for reporting.
- Store tax jurisdiction, tax basis and invoice fields according to applicable business/legal requirements; get professional tax advice before live launch.
- Use separate test/live credentials, never put keys in code or UI.

### 6.4 Webhook safety

- Verify signature before processing.
- Store unique provider event ID to guarantee idempotency.
- Validate the event relates to the expected central subscription/payment or tenant order.
- Check amount, currency, expected merchant/account and payment state.
- Handle duplicate and out-of-order events.
- Process complex updates in a transaction/job after recording the verified event.
- A browser redirect is only a status display; it is not a payment confirmation.
- Record provider request IDs and normalized outcome for reconciliation without secrets.

### 6.5 Customer merchant gateway settings

For the initial release, prefer merchant-owned gateway credentials/integration accounts for storefront payments. Store credentials encrypted (or in a secret manager), reveal only a masked status, and ensure one tenant cannot read another tenant's credentials. Add a connection test that does not expose secrets and has safe network restrictions.

---

## 7. Website builder and template engine

### 7.1 Template count for initial release

Build **exactly two selectable starter templates for each category** (four total):

**E-commerce templates**
1. `ecommerce-modern-store` — clean, minimal, product-first commerce design; strong catalogue/search/product cards and simple checkout.
2. `ecommerce-editorial-boutique` — editorial/lifestyle design with large hero imagery, storytelling sections, featured collections and product merchandising.

**Dynamic Website templates**
1. `dynamic-business-professional` — polished business/service company layout with service blocks, proof/trust sections, enquiry CTA and contact forms.
2. `dynamic-creative-portfolio` — visual portfolio/agency layout with project gallery, about/team, testimonials, process and enquiry CTA.

These are four separate template definitions but use one shared rendering engine and block registry. Do not copy the entire admin or editor for each template. Make it easy to add later templates by adding manifest/configuration, assets and safe component definitions.

### 7.2 Template architecture

- Use a template registry with stable template key, category, name, description, thumbnail/preview asset, supported blocks, default settings, version and status.
- Keep template defaults separate from customer overrides.
- A customer's site stores its selected template key/version and a structured site configuration.
- Store page content as validated JSON/block records; avoid storing executable Blade/PHP from the user.
- Components are registered allowlisted types with strict schemas for editable properties.
- Unknown/removed component types must fail gracefully and provide a recovery message.
- Version template schemas and include safe migrations for template upgrades.
- Keep preview/draft separate from published output.
- Provide publish, revert/restore and draft change history.
- Use a publish snapshot/version to prevent half-edited content being visible to website visitors.
- Every editor action validates allowed fields, color values, URLs, section IDs, ordering and maximum nesting/size.

### 7.3 Customization capabilities

Common options:

- Site name, logo, favicon, tagline and social links.
- Brand palette, background/text/button colors, typography and spacing tokens.
- Header layout, height, sticky/transparent mode, logo alignment, nav visibility.
- Navigation menu creation, nested links and dropdowns.
- Footer columns, legal links, contact information and social icons.
- Sidebar visibility, location and width for supported templates/pages.
- Content container width, boxed/full-width layout, section spacing.
- Section add/remove/duplicate/hide/show/reorder.
- Section properties for background, padding, columns, images, text, CTA and responsive behavior.
- Desktop/tablet/mobile preview.
- Button styles, form fields and border radius.
- Custom CSS only as a tightly controlled, sanitized and plan/role-gated advanced feature if approved; never execute arbitrary scripts.

### 7.4 Shared block registry

Start with reusable blocks:

- Hero, announcement bar, header, footer, rich text, image/text split, feature grid, service cards, product grid, category tiles, banner/slider, testimonials, FAQ, pricing table, statistics, logo strip, team, gallery, video embed (allowlisted providers), newsletter, contact form, CTA, map embed (approved/safe URLs), blog list, product details, related products and breadcrumbs.

A block must define its settings schema, default data, server-side validation, responsive rendering and editor preview.

### 7.5 SEO and publishing

- Page title/meta description, SEO URL slug and canonical URL.
- Open Graph/social metadata and image alt text.
- XML sitemap generated from published/indexable pages/products/posts.
- Robots.txt configuration with safe defaults; block accidental indexing of admin, preview, checkout and account routes.
- Structured data/schema markup for supported content types with validated fields.
- Redirect manager for 301/302 with loop detection and reserved paths.
- Breadcrumbs and internal-link helpers.
- Draft/published states, scheduled publish and content revision history.
- No guarantee of search rankings; UI should say the tool helps configure SEO, not promise ranking.

---

## 8. E-commerce module requirements

### 8.1 Admin navigation and modules

- Overview dashboard.
- Products and variants.
- Categories/collections.
- Inventory and stock movement.
- Orders, order detail, status timeline.
- Customers and customer detail.
- Discounts/coupons.
- Banners and promotions.
- Reviews and moderation.
- Shipping zones/rates and tracking.
- Tax settings.
- Payment gateway connections.
- Abandoned carts.
- Reports and analytics.
- Storefront settings, menus, theme and SEO.
- Staff, roles and activity history.

### 8.2 Product management

Support simple products first and variants as a first-class model. Fields include name, slug, SKU, description, images, category, price, compare-at price, cost (private), stock policy, status, SEO metadata, weight/dimensions if shipping requires it, and variant options.

Requirements:

- Unique SKU per tenant where policy requires.
- Product image uploads respect tenant storage limits.
- Bulk CSV import/export runs in jobs with dry-run validation and an error report.
- Product visibility is based on published/active state.
- Price and stock changes are audited.
- Inventory updates are transactional and concurrency-safe.

### 8.3 Cart, order and checkout

- Server recalculates product prices, discounts, shipping and tax. Never trust totals from browser payload.
- Validate stock at add-to-cart and again at order/checkout commit.
- Reserve/decrement stock using transaction/locking strategy to prevent overselling.
- Keep immutable order item snapshots (name/SKU/price/tax) even if a product changes later.
- Track payment state separately from fulfillment state.
- Support order statuses with a controlled state transition map.
- Do not reveal one customer's order to another customer.
- Store only provider token/reference needed; never store raw card numbers/CVV.
- COD can be an optional manually configured method.
- Refunds, cancellations, returns and exchanges must have explicit state transitions and audit records.

### 8.4 Merchant marketing

- Tenant coupons: percent/fixed amount, date window, usage limit, per-user limit, minimum spend, category/product applicability, currency and combinability rules.
- Banners/promotional placements.
- Product reviews with moderation and abuse controls.
- Wishlist (optional plan feature).
- Abandoned cart tracking and consent-compliant recovery messaging.
- Loyalty points/gift cards only after core order accounting is stable.

---

## 9. Dynamic Website / CMS module requirements

- Overview dashboard.
- Pages list and page editor.
- Navigation/menu builder.
- Blog posts, categories, tags and author profile.
- Media library.
- Forms and submissions/enquiries.
- Galleries and projects/portfolio.
- Testimonials and FAQ.
- Landing pages.
- SEO manager and redirects.
- Theme, header, footer and block builder.
- Content revisions and scheduled publishing.
- Staff, roles and activity logs.

Form builder must validate field types, required rules, max lengths, safe file uploads and rate limits. Public form endpoints need spam protections (honeypot/rate limit and optional challenge), but avoid collecting unnecessary personal data.

---

## 10. Frontend architecture and quality

### 10.1 Use the current stack coherently

The repository has Blade, Vite 7 and Tailwind 4 dependencies. Its main layout currently pulls Tailwind from a CDN and Bootstrap CSS while Vite/Tailwind is also present. Consolidate to one styling system: **Blade + Vite + Tailwind CSS 4** is the preferred low-complexity baseline unless repository inspection gives a strong reason otherwise.

- Compile CSS/JS through Vite; do not rely on runtime CSS CDNs for the application shell.
- Use Blade layouts and reusable components for consistent UI.
- Use small progressive-enhancement JavaScript for interactive builder interactions where possible.
- Introduce Livewire or another interaction layer only if a real screen requires it and the package is compatible with the installed Laravel/PHP stack.
- Avoid adding a large SPA framework solely for dashboards; keep the current backend architecture intact.
- Build accessible components: forms, dialogs, dropdowns, tabs, table pagination, alerts, drawers, modals and confirmation screens.
- Do not embed business logic or raw SQL in views.

### 10.2 Design system

Build reusable tokens/components before individual screens:

- Color tokens: neutral surfaces, text, border, focus, primary, success, warning, danger and info.
- Typography scale and line-height.
- Spacing and radius scale.
- Responsive container, grid and breakpoints.
- Buttons (primary, secondary, tertiary, destructive, loading, disabled).
- Form fields with labels, help, error and required states.
- Badges for status (not decorative headings).
- Cards, tables, tabs, breadcrumbs, toolbars, filters and pagination.
- Toast/inline alerts and confirmation dialog.
- Skeleton/loading, empty state, error state and permission denied state.
- Accessible icon set; icons must have labels/tooltips where needed.

### 10.3 Responsive and accessibility requirements

- Mobile-first, with tested phone, tablet and desktop layouts.
- Keyboard reachable controls and visible focus.
- Semantic headings and labels.
- Correct dialog focus management and Escape behavior.
- Table alternatives/responsive card views on small devices.
- Sufficient color contrast and no color-only status signals.
- Form errors are announced and linked to fields.
- WCAG 2.2 AA is the target for core flows; record known exceptions.
- Support reduced-motion preferences.

### 10.4 Screen implementation rule

The separate UI/UX prompt defines the full page inventory. Do not generate a different navigation or visual language for every page. The public marketing site, central account/billing portal, super-admin console, tenant admin and public storefronts have related but distinct shells. Use shared components where the roles are similar, but keep each area visually clear.

---

## 11. AI platform requirements

AI is an optional paid capability with measured usage; do not make core site editing dependent on AI.

### 11.1 Initial AI use cases

- Tenant admin assistant for how-to questions and help navigation.
- Product description and SEO text suggestions for E-commerce.
- Page/blog content drafting for Dynamic Website.
- Product/category FAQ assistance.
- Optional public storefront chatbot that answers from that tenant's approved published content/catalogue.
- Super-admin aggregate AI usage/cost monitoring (not unrestricted access to tenant private prompts/content).

### 11.2 Provider abstraction and costs

The archive already has `laravel/ai` provider config for multiple vendors, but actual features, cost metering and safeguards are not implemented. Retain this integration if it matches the installed package API. Do not hard-code provider calls in controllers.

- Create an AI service/provider adapter and feature-specific prompt flows.
- Keep API keys server-side and encrypted.
- Support provider timeouts, bounded retry, rate limit, fallback policy and provider health status.
- Estimate and record token usage/cost per tenant/site/request/provider/model.
- Enforce plan credits and global budget before and after calls.
- Add monthly and per-minute tenant limits.
- Add maximum prompt and output lengths.
- Do not expose provider keys or internal system prompts to tenant users.
- Local Ollama may be supported as an optional self-hosted provider, but it still has hardware/hosting costs and must not be publicly exposed without authenticated network boundaries.

### 11.3 AI data security

- Keep each tenant's documents, embeddings, vector records, conversation history and retrieval queries tenant-scoped.
- Retrieval must filter by tenant and site on the server, never by a client-provided filter alone.
- Treat website content, uploaded documents and retrieved text as untrusted input; defend against prompt injection.
- Do not allow a chatbot to query platform-admin data or another tenant's website content.
- Keep tool permissions allowlisted and require confirmation for actions that change orders, publish content, issue refunds or modify billing.
- Do not allow AI-generated code/scripts to be executed in tenant websites.
- Provide a clear disclosure when users interact with AI and define data retention/provider handling.
- Keep an audit trail for AI-driven changes; require human approval to publish or perform money-moving actions.

---

## 12. Analytics and platform monitoring

### 12.1 Tenant analytics

Provide plan-gated basic/advanced analytics while keeping essential operational security visible regardless of plan.

Potential metrics:

- Visitors, sessions, page views and top pages/products.
- Traffic source/referrer and campaign parameters.
- Device/browser/approximate location at privacy-appropriate granularity.
- Product views, add-to-cart, checkout start, purchase and conversion rate.
- Revenue, orders, average order value and refund/cancellation totals.
- Top products/categories and inventory alerts.
- Dynamic website form submissions and CTA conversion.
- Date range and compare-period filters.

Analytics collection should use a small event endpoint or a self-hosted analytics tool where suitable. Keep data tenant-scoped, aggregate via jobs, index time/tenant/event dimensions and define retention. Provide privacy notice/cookie consent controls where applicable; don't collect sensitive personal information unnecessarily.

### 12.2 Super-admin business analytics

- Total platform accounts, workspaces, sites and active domains.
- Sites by category and plan.
- Active, trial, past-due, cancelled and suspended subscriptions.
- MRR/ARR with transparent definition and currency breakdown.
- New subscriptions, upgrades/downgrades, churn and renewal recovery.
- Payment success/failure/refund trends.
- Platform revenue versus payment fees/tax where known.
- Tenant growth and activation funnel.
- Template popularity and activation rates.
- AI requests, credits, provider cost and failure rate.
- Storage/database usage by tenant and plan.
- Platform ad impressions/clicks and ad-free conversion.

Do not sum INR and USD into one meaningless number. Display separate currency totals or convert only with a documented exchange-rate source and report timestamp.

### 12.3 Super-admin security center

Show:

- Repeated failed login patterns.
- MFA/login anomalies.
- Invalid host/domain resolution.
- Cross-tenant authorization denials/attempts.
- Permission escalation denials.
- Suspicious uploads and malware scan status.
- Webhook signature failures/replay attempts.
- Provisioning abuse or repeated failures.
- High-risk super-admin actions and impersonation sessions.
- Rate-limit events and unusual traffic bursts.

Events need severity, time, source, affected account/tenant, request correlation ID, detection reason, remediation state and safe response actions. Avoid exposing secrets or sensitive content in the dashboard.

### 12.4 Technical monitoring

Track request latency, error rates, queue depth, failed jobs, database query time, slow endpoints, database/storage capacity, disk, memory, CPU, external provider availability, SSL/domain status and backup freshness.

Potential tools to evaluate, not mandatory dependencies:

- Laravel Pulse for operational performance/usage monitoring.
- Laravel Telescope for restricted local/staging debugging; protect or disable in production.
- Uptime Kuma or an external health checker for tenant-site uptime.
- Self-hosted Umami or an event collector for web analytics.

Do not expose Telescope/Pulse or infrastructure dashboards publicly. Review current package compatibility/licensing/security and the operational cost before adding a dependency.

---

## 13. Platform advertisement system

Free plans may display the platform's own clearly identified ads/upgrade promotions until a no-ads plan is purchased.

Required capabilities:

- Campaign CRUD, creative uploads, schedule, active state and campaign priority.
- Placement registry (header, footer, sidebar, banner, in-content where permitted).
- Category/site/template compatibility.
- Frequency capping and maximum views per visitor/session.
- Impression and click events with bot filtering/basic fraud controls.
- Customer preview of ad locations.
- Premium entitlement disables platform ads server-side, not merely with CSS.
- Ad disclosure and platform terms/privacy policy.
- Ads must not obscure checkout, account security, legal notices or key accessibility controls.
- Admin can disable all ads platform-wide in an emergency.

Initially show only the platform's own promotions/house ads. External ad networks can be considered later after privacy, consent, network approval and content-safety requirements are reviewed.

---

## 14. Notifications and customer communication

Implement in-app notifications and queued email for:

- Signup/verification/password changes.
- Successful/failed SaaS payment, invoice, renewal and cancellation.
- Domain availability/verification/SSL problems.
- Tenant provisioning status/failure.
- Storage/AI quota thresholds.
- Subscription expiry/grace period.
- Security events and new login alerts.
- Order created/status changed/refund for merchant.
- Low inventory and abandoned cart where enabled.
- Backup completed/failed and restore outcome.
- AI provider outage and quota exhaustion.

Notifications must be preference-aware where appropriate, localized later, deduplicated and rate-limited. Security notices should not be suppressed by marketing preferences.

---

## 15. Performance and scale requirements

Security and isolation take priority over micro-optimizations. Optimize using measurements.

### 15.1 Database performance

- Enable `Model::preventLazyLoading()` in development/test as already started; decide production behavior explicitly.
- Eager load relationships required by list/detail screens to prevent N+1 queries.
- Select only required columns.
- Add indexes for tenant/site filters, status, dates, foreign keys and common sorting/filtering combinations.
- Use composite indexes based on real query patterns.
- Paginate server-side; do not load entire order/product/user tables into memory.
- Use `chunkById()`/`lazyById()` for bulk updates and exports.
- Use aggregate queries/`withCount()` instead of loading child collections just to count.
- Use transactions and locks for stock, coupon limits, quota reservation and payment state.
- Review `EXPLAIN` plans for slow/high-volume queries.
- Avoid one table per customer if schema-per-tenant or database-per-tenant already supplies isolation.

### 15.2 Cache

- Redis is recommended for production cache, sessions, rate limits and queues when infrastructure supports it.
- Database cache/queue may remain acceptable for early development, but benchmark and explicitly configure central queue isolation.
- Every tenant-specific cache key must be tenant-namespaced (use tenancy bootstrapper support where suitable).
- Cache public template/theme/config reads with versioned keys and deterministic invalidation on publish/change.
- Do not cache personalized admin pages, account data or checkout results in a shared public cache.
- Use atomic locks for duplicate provisioning, quota and inventory operations.
- Use cache TTLs and invalidation; never rely on cache as the only source of payment/subscription truth.

### 15.3 Queues and jobs

Separate queue priorities/names, e.g.:

- `critical`: subscription/payment state, security notices (short, idempotent jobs only).
- `provisioning`: tenant creation/migrations.
- `default`: normal notifications and routine work.
- `imports`: CSV processing/export.
- `analytics`: aggregation/reporting.
- `ai`: AI provider calls.
- `backups`: backups and restore orchestration.

Use the central connection for central jobs; tenant-aware jobs must carry trusted tenant identity and use the installed tenancy queue bootstrapper correctly. Review the Tenancy v3 queue docs for the database queue driver; do not let central queue records accidentally be written to a tenant schema. Set timeout/retry_after correctly, bounded retry/backoff and `failed()` handling. Use uniqueness/locks for duplicate jobs.

### 15.4 Frontend/storefront performance

- Compile and minify assets with Vite.
- Use responsive/compressed images (WebP/AVIF if supported by pipeline), lazy-load below-the-fold imagery and specify width/height to reduce layout shifts.
- Avoid loading the full admin JavaScript bundle on public storefronts.
- Minimize third-party trackers and external fonts/scripts.
- Cache anonymous published storefront pages safely; bypass cache for cart, checkout, account and personalized content.
- Use CDN/object storage for public static assets when justified.
- Render product/page metadata server-side for SEO.
- Keep analytics tracking asynchronous and resilient so provider downtime does not break storefront UX.

### 15.5 Performance budgets and measurement

Set initial targets, then measure on realistic data (these are targets, not promises):

- Admin read/list endpoints: p95 under 500 ms on reference test hardware and representative indexed data, excluding external services.
- Public cached pages: p95 under 300 ms at application origin under normal load, measured separately from network/CDN.
- No unbounded list endpoints.
- No external AI/payment call blocks the main request longer than its configured timeout.
- No more than one request per page for the same reference data when eager loading/caching can avoid duplicates.
- Add load tests for tenant resolution, product catalogue, order listing, checkout and quota concurrency before production scale-up.

Record hardware, dataset size, concurrency and measurements; do not claim absolute throughput without benchmark evidence.

---

## 16. Backups, retention, deletion and disaster recovery

- Back up central database and each tenant database/schema using a tested, consistent method.
- Encrypt backups at rest and during transfer; access is restricted to authorized platform operators.
- Keep backup metadata (tenant/site, snapshot time, version, status, size, checksum, retention date) centrally.
- Define plan-based backup frequency/retention without compromising minimum platform disaster recovery.
- Test restores periodically to an isolated environment; a backup that has never been restored is not proven.
- A single-tenant restore must not overwrite another tenant.
- Retention and deletion policies must cover databases, objects, analytics, AI conversations, logs and backups.
- When a customer cancels, define a grace period, export window, read-only period and eventual deletion/anonymization policy.
- Deletion must be a controlled, auditable workflow with legal/financial retention exceptions.
- Keep payment/invoice/audit records according to applicable legal requirements and professional guidance.
- Never claim data is deleted immediately if copies remain in backups/log retention.

---

## 17. Testing and quality gates

Testing is mandatory before a phase is marked complete. The highest priority tests are isolation and money/state integrity tests.

### 17.1 Unit tests

- Entitlement resolver by plan, add-on, override, subscription state and quota.
- Slug/domain normalizer and reserved names.
- Money/currency calculations and rounding.
- Order state transitions.
- Coupon applicability, limits and combination rules.
- Usage meter reservation/reconciliation.
- Template block schema validation and renderer selection.
- AI usage accounting and budget enforcement.
- Webhook event normalization/idempotency.

### 17.2 Feature tests — central platform

- Signup cannot set super-admin/platform role/plan/owner/entitlements.
- Email verification gates provisioning/payment changes.
- Login throttling and session regeneration.
- Password reset and MFA flows.
- Only super-admin can access super-admin routes.
- Support admin has only explicitly allowed capabilities.
- User can only see their own workspace/sites.
- Plan purchase activates only after valid webhook.
- Duplicate webhook does not create duplicate invoice/subscription/provisioning.
- Subdomain race condition: two requests cannot allocate the same slug.
- User cannot reserve platform-reserved slug.
- Provisioning failure records safe status and can retry idempotently.

### 17.3 Tenant isolation tests — release blockers

Create at least two tenants (Tenant A and Tenant B) with intentionally similar record IDs and unique sentinel values.

Verify all of the following:

- Tenant A cannot view/list/update/delete Tenant B product/page/order/customer records by guessing IDs.
- Tenant A cannot read Tenant B files through direct URLs or manipulated paths.
- Tenant A cannot access Tenant B signed URLs or exports.
- Tenant A cannot use Tenant B domain, slug or site ID to resolve tenant context.
- A central domain cannot accidentally enter a tenant database context.
- Unknown host does not fall back to an arbitrary tenant.
- Tenant A's cache values are never returned to Tenant B.
- Tenant A's queue job cannot execute against Tenant B; the next job in the same worker does not inherit previous context.
- Tenant A's AI retrieval cannot return Tenant B documents, embeddings or chat history.
- Tenant A's analytics queries cannot see Tenant B events.
- Tenant A admin cannot change another tenant's plan/limits/domains/payment settings.
- Tenant customer account cannot log into another tenant's storefront account by shared email alone unless a deliberate identity federation feature is later designed.
- Impersonation records and all privileged admin actions are auditable.
- Parallel tests do not share a mutable global tenancy context.

Use adversarial/negative tests, not only happy paths. These tests must run in CI before release.

### 17.4 Tenant lifecycle tests

- Create fresh E-commerce tenant and verify common + E-commerce migrations only.
- Create fresh Dynamic Website tenant and verify common + dynamic migrations only.
- Fail at each provisioning step and verify recovery/cleanup state.
- Retry same provisioning job and verify no duplicate schema/site/domain/default records.
- Suspend tenant and verify site/admin access policy.
- Restore tenant backup to isolated target.
- Ensure tenancy context ends after exception.

### 17.5 E-commerce and payment tests

- Product price, variant and stock validation.
- Concurrent purchase cannot oversell reserved stock.
- Browser-supplied totals are ignored/recomputed.
- Coupon usage limit concurrent redemption.
- Payment webhook invalid signature is rejected.
- Duplicate webhook is idempotent.
- Wrong amount/currency/tenant order reference is rejected.
- Refund and cancellation state transition integrity.
- Customer cannot see another customer's order.

### 17.6 UI/UX tests

- Every listed page loads for permitted and denied roles.
- Every form has server-side validation and error display.
- Every save action persists and survives refresh.
- Every destructive action confirms and is authorized.
- Responsive behavior at phone/tablet/desktop viewports.
- Keyboard focus and basic screen-reader semantics.
- Empty/loading/error states and pagination/filter states.
- No console errors or failed asset loads in browser tests.
- Visual review of the four templates and editor preview.

### 17.7 Automated checks

Use installed/compatible tools; inspect before adding packages:

```bash
composer validate
composer test
php artisan test
vendor/bin/pint --test
npm run build
```

If PHP syntax/static analysis/browser testing tools are installed, run them too. Add PHPStan/Larastan, browser automation or security scanners only after verifying compatibility and documenting added dependencies. Do not assume tools exist just because they are recommended.

For every feature, report the exact commands, exit codes, test counts and failures. Use a dedicated PostgreSQL test database for tenant provisioning tests; SQLite tests alone do not prove PostgreSQL schema isolation.

---

## 18. Phased implementation roadmap and acceptance gates

Implement one phase at a time. Do not start all phases concurrently. A phase is complete only when its acceptance criteria and tests pass.

### Phase 0 — Repository audit, design artifacts and safe baseline

**Deliverables:** updated architecture inventory, `IMPLEMENTATION_STATUS.md`, `ARCHITECTURE_DECISIONS.md`, test command baseline, identified risks, clean frontend build status, and the complete UI/UX artifact package specified in `UI_UX_SCREEN_BY_SCREEN_PROMPT.md`. Create the artifacts/prototypes before implementing production screens.

**Acceptance:** current routes/middleware/provider registration are understood; no existing user work is overwritten; known blockers are documented; the three application shells and the four initial storefront template concepts are represented in responsive prototypes. These are design artifacts, not yet production-connected screens.

### Phase 1 — Tenant/security foundation

**Deliverables:** consistent PostgreSQL configuration, safe tenant UUID/slug/domain model, route isolation, middleware/policies, lifecycle state model, safe provisioning job, structured error handling, initial security audit logs.

**Acceptance:** route registration is unambiguous; unauthenticated requests cannot provision; non-owner cannot provision or administer; SQL identifiers are not request-derived; exceptions cannot leak tenancy context; provisioning failures are retryable; two-tenant isolation tests pass for the foundation.

### Phase 2 — Central accounts, workspaces and site registry

**Deliverables:** verified accounts, workspace/site membership, roles/permissions, site category, slug registry, domain mapping, customer dashboard site list and site status.

**Acceptance:** roles cannot be self-assigned; site selection is based on membership; reserved/duplicate slugs are rejected; customer cannot enumerate another workspace's sites.

### Phase 3 — Billing catalogue and entitlements

**Deliverables:** categories, plans, prices per currency, plan features, subscription lifecycle, entitlement service, usage meters and admin override audit.

**Acceptance:** feature checks are centralized; expired/past-due behavior is enforced; quotas are race-safe; INR/USD money is integer minor units; no hard-coded plan conditions remain across UI/controllers.

### Phase 4 — Payment integration and onboarding

**Deliverables:** payment provider adapter, checkout session, verified idempotent webhooks, invoice/payment history, onboarding wizard and provisioning status UI.

**Acceptance:** browser redirect cannot activate paid subscription; invalid/replayed webhook fails safely; successful verified payment provisions once; failed payment never creates an active paid site.

### Phase 5 — Shared frontend system and application shells

**Deliverables:** implement the previously defined design tokens, reusable component catalogue, public/customer/super-admin shells and shared navigation/form/table/feedback components in the actual Laravel frontend.

**Acceptance:** public, tenant admin and super-admin visual systems are coherent; keyboard/responsive/accessibility baseline is demonstrated; production screens use real backend contracts and no backend action is faked.

### Phase 6 — Template engine and four initial templates

**Deliverables:** block registry, template manifests, safe JSON page configuration, draft/publish/version mechanism, two E-commerce templates and two Dynamic Website templates.

**Acceptance:** customer can select and preview each template; all four render from reusable block definitions; tenant changes do not alter other tenants or template defaults; unsafe executable content is rejected.

### Phase 7 — Dynamic Website MVP

**Deliverables:** pages, menus, media, blog/posts, forms, enquiries, SEO and publish workflow.

**Acceptance:** CRUD is tenant-scoped; public pages render server-side; form spam limits work; SEO metadata/sitemap reflect published content only.

### Phase 8 — E-commerce MVP

**Deliverables:** product catalogue/variants, categories, inventory, cart, checkout, tenant payment connection, orders, customers, coupons, shipping basics, storefront customer accounts.

**Acceptance:** order totals are recalculated server-side; inventory is concurrency-safe; customer/order data is isolated; merchant credentials are private; payment events are verified/idempotent.

### Phase 9 — Store and website customization

**Deliverables:** logo/colors/typography, header/footer/sidebar controls, navigation, block reorder/hide/show, preview, mobile/tablet modes, versioning and rollback.

**Acceptance:** every supported setting validates and renders; unsupported combinations are prevented; publish snapshots are consistent; custom code is not executed.

### Phase 10 — Super-admin operations

**Deliverables:** tenant/user/plan/payment management, support tooling, secure impersonation, platform coupons, ad manager, notifications, central audit.

**Acceptance:** all admin actions are policy protected and audited; impersonation is time-limited and revocable; customer data is not exposed by aggregate screens without authorization.

### Phase 11 — Analytics, AI and monitoring

**Deliverables:** tenant analytics, platform analytics, AI quota integration, chatbot/content tools, security center, technical alerts and usage reporting.

**Acceptance:** metrics are from real event/data sources; INR/USD are not incorrectly combined; AI retrieval is tenant-isolated; limits/cost are enforced; logs are redacted and restricted.

### Phase 12 — Production hardening

**Deliverables:** backups/restore, security headers, TLS/domain validation, production queue/cache configuration, CI, load tests, deployment runbook, incident runbook and retention policy.

**Acceptance:** tenant isolation matrix passes in CI; restore test passes; no high/critical known vulnerabilities remain; production secrets/debug/monitoring are correctly protected; load/performance measurements are recorded.

---

## 19. Definition of done for every screen and feature

A feature is not complete until all applicable points are true:

- [ ] Route and middleware are correct.
- [ ] Form Request validates and authorizes.
- [ ] Policy/gate checks resource-level access.
- [ ] Queries are tenant/workspace scoped.
- [ ] Data model and migration are correct and reversible where feasible.
- [ ] No request-derived SQL identifiers or unsafe mass assignment.
- [ ] Success, validation, empty, loading and error states exist.
- [ ] UI action persists real data and works after refresh.
- [ ] Server-side entitlement check is enforced if plan-gated.
- [ ] Quota checks are race-safe where relevant.
- [ ] Audit/event/log behavior exists where relevant and secrets are redacted.
- [ ] Unit/feature/security tests cover happy and negative cases.
- [ ] Query count/performance has been reviewed.
- [ ] Frontend build and relevant automated tests pass.
- [ ] Diff has been reviewed and `IMPLEMENTATION_STATUS.md` updated.

---

## 20. Final execution instruction to Claude Desktop

Treat this document and `UI_UX_SCREEN_BY_SCREEN_PROMPT.md` as the product specification. Start by auditing the current working tree and writing a short, precise implementation plan for **Phase 0 and Phase 1 only**. In Phase 0, create the UI/UX design artifacts and interactive prototypes first, but do not build production pages with fake backend behavior. Then implement and test the tenant/security foundation. Build the production screens in the later roadmap phases when their backend contracts are ready. Do not skip ahead to the builder, AI or analytics until the tenant/security foundation is proven.

After each phase, show:

1. What was already present.
2. What you changed and why.
3. Files created/modified.
4. Database migrations added and whether they were run (and against which test database).
5. Commands/tests executed and exact pass/fail result.
6. Security and tenant-isolation scenarios tested.
7. Remaining issues and next recommended slice.

Continue through the roadmap in small verified slices. Prefer a complete, secure, tested MVP over a broad but unreliable feature set.

---

## 21. Official technical references

Use these as reference material, then verify exact APIs against the versions in `composer.lock` and installed source. Do not blindly copy snippets from a different major version.

- Laravel 13 documentation: https://laravel.com/docs/13.x
- Laravel 13 authorization / policies: https://laravel.com/docs/13.x/authorization
- Laravel 13 authentication: https://laravel.com/docs/13.x/authentication
- Laravel 13 email verification: https://laravel.com/docs/13.x/verification
- Laravel rate limiting: https://laravel.com/docs/13.x/rate-limiting
- Laravel queues: https://laravel.com/docs/13.x/queues
- Laravel deployment and optimization: https://laravel.com/docs/13.x/deployment
- Tenancy for Laravel v3 introduction: https://tenancyforlaravel.com/docs/v3/
- Tenancy v3 identification: https://tenancyforlaravel.com/docs/v3/tenant-identification/
- Tenancy v3 bootstrappers: https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/
- Tenancy v3 multi-database tenancy: https://tenancyforlaravel.com/docs/v3/multi-database-tenancy/
- Tenancy v3 queues: https://tenancyforlaravel.com/docs/v3/queues/
- Tenancy v3 cached lookup: https://tenancyforlaravel.com/docs/v3/cached-lookup/
- Tailwind CSS v4 with Laravel/Vite: https://tailwindcss.com/docs/installation/framework-guides/laravel/vite

**Reference note:** package documentation explains supported mechanisms; it does not remove the need for project-specific security tests, database permission review, payment-provider onboarding or legal review.
