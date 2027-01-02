# Architecture decisions

## Central application and feature module

Keep the Laravel modular monolith. Central authentication already follows AuthController, AuthRequest, AuthService and AuthRepository. Tenant creation follows the corresponding module interfaces. Retain the existing Tanent module name for compatibility with Composer namespaces and route registration.

## Baseline risks that affect provisioning

The central routes include module routes inside an authenticated group. The module provider also registers them under web middleware. The resolved GET form omitted authentication during the baseline check. Apply the same central-domain and authorization requirements to the form and both write endpoints.

TenantRepository currently commits the central tenant and domain before manually issuing schema DDL. The TenantCreated event separately invokes Stancl CreateDatabase. Two schema owners make partial failures and retries ambiguous. Use one provisioning lifecycle and distinguish a reservation from an active site. Legacy tenant IDs need a compatibility path before changing identifiers used for existing schemas.

TenantRequest accepts a domain string and originally granted every request. TenantController returned exception messages to clients. The schema migration routine initialized tenancy and restored the central context only on success. Treat each as an independent acceptance test.

## Design previews

### Existing role mapping

Provisioning requires a verified store owner. The legacy `admin` role remains supported for existing owners, and the global `super_admin` role has no implicit site ownership. Workspace membership supplies the scoped site grant.

As of the Phase 2 account slice, public registration assigns `customer_owner` on the server and requires a signed email verification link before provisioning. The legacy `admin` role remains accepted for existing verified owners. Neither role is supplied by a registration form value.

Keep interactive examples under artifacts/uiux and use local fixture content. Public application routes continue to be implemented through Blade. A template preview demonstrates a layout; publication, billing and data access require independent backend acceptance tests.

## PostgreSQL central database migration

The local application had MySQL central data while schema-based tenancy required PostgreSQL. A dedicated PostgreSQL database now holds copied central users, tenants, domains and sessions with original IDs. The MySQL database is retained as the source snapshot. Legacy tenants are preserved with null lifecycle status because no tenant schema was transferred or provisioned for them. New tenants use UUID-backed PostgreSQL schemas and the queue worker. Reconcile legacy tenants separately before assigning them active status.

## Workspace membership foundation

Each existing site was backfilled into its own central workspace with an owner membership. New site reservation creates a workspace, owner membership and tenant record in one central transaction before queueing the provisioning job. `tenants.workspace_id` is the explicit link; `owner_id` remains a compatibility field and is not an access grant by itself. The schema permits more sites per workspace later, but the current creation flow makes one workspace per site. Site list and status access use membership, while management requires a verified account with an owner or admin membership and the corresponding platform account role. Membership queries use the central connection even when tenancy is initialized.

Team invitations are now owner-issued records on the central database. Email links carry random one-time tokens; only their hashes are stored. The recipient must sign in with the matching verified email and explicitly accept via POST. The existing membership role is preserved if an invitee already belongs to the workspace. Owner membership cannot be issued through the public invitation form. The owner can list and revoke admin/staff members; ownership transfer remains a separate future workflow.

Account email addresses are canonical lowercase values at the HTTP boundary and database. The PostgreSQL migration fails if normalization would merge existing identities; this local database had no such conflict. A functional unique index and check constraint protect against direct writes bypassing the Form Request.

## Billing foundation

Plan rows are immutable versions by code and category; subscriptions reference a specific row so catalog changes need not rewrite agreed terms. Prices are integer minor units in explicit INR or USD rows. The central entitlement resolver fails closed when no current subscription exists and explicitly denies past-due, expired and category-mismatched subscriptions. Current free provisioning remains unchanged until Phase 3/4 onboarding and quota gates are wired. Payment activation still requires separate implementation and tests.

The resolver now has a separate usage reservation method. It serializes increments per workspace/feature/period with a row lock and stores a unique operation reference in a ledger. A replay is denied without incrementing. No product, media or AI endpoint calls this method yet; payment activation remains separate.

An override is an append-only central audit row with actor, reason and expiry. The service permits a verified platform super-admin only and the resolver chooses the latest unexpired row. No customer-controlled request can create an override in the current route set.

Free subscription activation checks an actual zero-minor-unit price for the site's category, currency and interval; a paid price cannot enter this path. A workspace lock and partial unique index prevent two current subscriptions. Cancellation is scheduled at period end and logged once. No browser redirect or public request can activate a paid subscription.

Period expiry is a scheduled, idempotent central command. It rechecks status and period end under a row lock and records the transition; entitlement resolution already fails closed as soon as the period ends, even if the scheduler runs later.

Plan catalog writes are limited to a verified platform super-admin. Creating a new version is transactional and never edits a subscribed version. The form takes four explicit INR/USD monthly/annual minor-unit prices and a fixed feature catalog, with no mutable plan data stored on `users.plan`.

Production mail stays on SMTP only with required TLS and an HTTPS platform URL for signed links. The local log mailer is allowed for development but rejected in production. No real outbound delivery is claimed until the workspace owner supplies SMTP credentials and a verified sender domain.

The workspace owner chose Razorpay for INR SaaS subscriptions and Stripe for USD SaaS subscriptions. Keep provider adapters and webhook credentials separate, and keep storefront merchant checkout separate from platform billing. Razorpay documents signature validation over the raw request body and an event ID for deduplication (https://razorpay.com/docs/webhooks/validate-test). Stripe documents raw-body signature verification and server-side Checkout Session creation (https://docs.stripe.com/events/set-up-events.md, https://docs.stripe.com/api/checkout/sessions/create). This decision does not imply either merchant account is live or tested.

The first Phase 4 code slice is a pure signature verifier, including Stripe timestamp tolerance. It deliberately has no webhook endpoint or subscription mutation. A future verified event inbox must persist provider event IDs and correlate them to expected amount, currency, workspace and payment state before activation.

The central webhook ingress now verifies the original bytes before JSON decoding and stores only an encrypted payload plus digest and event metadata. Provider event ID is unique per provider. The inbox deliberately does not activate subscriptions; a later processor must fetch authoritative provider state and correlate its amount, currency and workspace before any payment transition. Webhook encryption depends on preserving `APP_KEY` through deployment and restore.

Paid checkout begins with a central, owner-authorized intent that snapshots the catalog's integer amount, currency, interval and plan version. A workspace lock and partial unique index prevent concurrent pending intents. INR maps to Razorpay and USD to Stripe. Intent preparation does not contact a provider or activate a subscription; only a later verified, correlated payment workflow may do so.

Provider price mappings belong to the central catalog and require a verified platform super-admin plus a positive catalog price. INR uses a Razorpay plan identifier; USD uses a Stripe price identifier. The mapping is immutable in the current service, but an identifier entered by an administrator is not proof of its remote amount or merchant account. Session creation must verify remote price details before accepting payment, and no paid subscription may activate until an authoritative provider status matches the checkout intent.

The first remote provider adapter operation is a read-only price lookup. It compares the returned ID, amount, currency and one-month or one-year frequency with the central checkout snapshot and fails closed on absent credentials, API failure or mismatch. Stripe's price retrieval contract is documented at https://docs.stripe.com/api/prices/retrieve; Razorpay's plan fetch endpoint is documented at https://github.com/razorpay/markdown-docs/blob/master/api/payments/subscriptions.md. This verifier currently has HTTP-faked coverage only and is not connected to checkout session creation.

The first production site renderer uses exactly four versioned template manifests and one escaped Blade block renderer. Tenant `site_settings` stores a mutable draft and a copied published snapshot; public requests read only the published copy after exact host resolution and active-tenant initialization. The central homepage and tenant homepage share `/`, so `PublicSiteController` dispatches by the configured central-host list and initializes tenancy only for a noncentral host. Design, preview and publish routes stay on the central host and require a verified workspace owner/admin through `TenantPolicy::manage`. Template selection is category-bound. Product and project panels show explicit empty states until real records exist; no sample product, contact submission or payment action is presented as functional.

E-commerce product records are stored inside each tenant schema, not in the central catalog. A product is visible only when its status is `published`; price is stored as integer INR minor units and the form converts decimal text without floating-point arithmetic. Public product URLs initialize tenancy after the central session middleware. An earlier `tenant.runtime, web` route order made the database session handler query the tenant schema's missing `sessions` table in a real browser; the corrected route runs `web` first and invokes `InitializeActiveTenant` inside the controller. The public product page deliberately has no cart or purchase button until those backend flows exist.

Dynamic Website projects are separate tenant-schema records with draft/published status. Both website manifests consume the same tenant-scoped project records through different block arrangements: a case-study section for Business Professional and a selected-work section for Creative Portfolio. Project detail routes use the same session-before-tenancy ordering as product detail. Draft projects are never served from public routes. The content is plain text rendered with Blade escaping; executable markup is not accepted as layout configuration.

Product and project edit routes use the site ID to initialize only that tenant schema and policy-check the actor. An update changes editable content and publication status but retains the original slug, preserving public links and preventing an implicit URL change. Unpublishing immediately removes the record from public list and detail queries. There is no destructive delete route in this slice.

Site appearance overrides use named, contrast-checked accent presets rather than arbitrary CSS. The draft/published snapshot boundary applies to the accent and About-section visibility just as it does to homepage copy. The renderer resolves the preset through `TemplateRegistry`, falls back to the template default for legacy snapshots and never concatenates a request-provided style string. Preview detail links deliberately target the owning tenant domain because product/project public routes do not exist on the central host.
## Local Docker topology (2026-12-05)

The team development stack builds application code and Vite assets into an image
instead of bind mounting the Windows workspace. This avoids host PHP/Node version
differences and keeps Composer dependencies consistent. A one-shot `init` service
waits for PostgreSQL health, discovers Laravel packages and runs central
migrations before web and queue services start. Uploaded media and Laravel package
cache are shared through named volumes; PostgreSQL data has a separate volume.

PostgreSQL 14 initializes with a dedicated administrator secret and creates a
separate application role that owns the central database. Schema-per-tenant
provisioning therefore works without granting the application superuser access.
The local runtime uses `PLATFORM_DOMAIN=localhost` and `DB_HOST=db`; browser
requests use `*.localhost` with a configurable host port. The ignored
`.env.docker` contains machine-specific random secrets and is excluded from image
build context. Production SMTP/payment settings are outside this local stack.

## One account per person (2027-01-02)

People no longer see workspaces. The `workspaces` row stays as the hidden account record, and `workspaces.account_user_id` names the one account of each person (`App\Services\Accounts`). New sites join it; only templates and the platform's own website get a row of their own.

- **Access to a site is separate from access to the account.** `site_members` decides who opens a site (`App\Support\SiteMembers`). `workspace_memberships` decides who opens the calendar, chats, stock, credits and billing. The owner gives the second one on the team page; an invitation to a site never does.
- **Plans belong to the person.** `PlanLimits` and `AiPlans` count over everything the owner has. Several running plans add up until they end, and nobody has less than what is free. `sites.count` limits sites. Plan kinds are all, ecommerce, dynamic_website, chatbot and booking; the kind only groups them on the checkout.
- **Existing data** is joined with `php artisan accounts:merge`: a trial unless `--really` is given, which needs maintenance mode. Every release runs it after its backup (deploy/hosterdaddy/release.sh). It works one person at a time in one transaction, compares counts and credit totals, and keeps the old values in `account_merges` and `account_merge_rows` for `--undo`. Plans and invoices that stay behind are still read through `workspaces.merged_into`. Old booking addresses resolve through `cal_old_links`.
- **What is free** without a plan is in `config/platform_billing.php` (`free`, `free_tools`, `free_credits`).
- **Connect** (`/dashboard/connect`) joins chatbots, booking pages and sites. **Start** (`/dashboard/start`) makes one of them, or a ready-made setup (`App\Services\StartSetups`). New screens go under an address that is already taken: a new first word would shadow customers’ own pages (`App\Site\PageSlugs`).
