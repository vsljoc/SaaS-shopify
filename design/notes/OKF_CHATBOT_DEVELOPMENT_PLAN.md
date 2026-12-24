# OKF chatbot system: development plan

Status: implementation in progress. See the progress record below; remaining sections describe the target architecture.
Created: 2026-12-22.

## Implementation progress — 2026-12-23

- Phase 4 upload/review/publish is now implemented for TXT, Markdown/OKF, pasted text/FAQs and text PDFs. Source versions, review gates, active release manifests, public/private restrictions, replacements, deletion, bounded published search, and OKF ZIP export are available through **AI assistants → Manage knowledge**. See [knowledge operations](OKF_KNOWLEDGE.md). URL crawling, shared knowledge collections, OCR and automated contradiction detection remain extensions; public visitor answers are now available through phase 6 deployments.

- Provider/model administration is available at `/platform/ai`: encrypted OpenAI/Anthropic keys, explicit processing consent, enable/disable, rotation, model IDs, reasoning setting, output cap, timeout, standard/advanced model groups, priority fallback, default input/cached/output rates, individual user overrides, fixed-prompt connection tests, and redacted configuration audit. The old editor settings URL redirects here; legacy key import is explicit and disabled until reviewed.
- Credits are workspace-owned and shown in the application/editor header. `/ai/usage` provides account selection, available/reserved balance, included/purchased/granted breakdown, request history, rate snapshots, ledger history, filters and bounded CSV export. Workspace owners can make explicitly confirmed wallet purchases once a super admin enables the exchange rate. Security holds and withdrawal reservations are protected. Wallet navigation now also shows spendable INR.
- Existing editor header-link suggestions use the gateway and credit ledger. Reservations cover eligible fallback prices; requests use idempotency keys; completed suggestions are replayable without a second charge. Failed/incomplete/invalid provider responses release reservations. The implemented billing boundary is durable generation of a validated, retrievable suggestion, not proof that the browser received it; reconnecting with the same request ID retrieves it. No live provider calls were made during development.
- `/ai/assistants` supports create/edit/archive/reactivate with workspace permissions. Plan versions now carry assistant/source/storage/deployment limits, monthly credits, and advanced model access. Existing plans receive disabled new entitlements; publish/configure a new plan version before customer use. Assistant limits are enforced under the workspace row lock. Downgrades currently suspend excess active assistants immediately, oldest-first, without deleting them; archiving frees slots. The proposed grace-period selection flow remains a later enhancement.
- Included credits are granted once per anchored monthly window, including annual subscriptions; grants expire and are consumed before nonexpiring grants/purchases. Overlapping active allowance windows prevent duplicate grants on plan changes. No mid-window proration/top-up is implemented: changed allowances apply at the next eligible window. Expired reserved funds are not resurrected after failed requests.
- Scheduler commands: `ai:recover-reservations` every minute; `ai:sync-plans` hourly. Use the normal Laravel scheduler in deployment. Abandoned requests older than five minutes release holds. Read paths also sync the current account's allowance/expiry.
- Automated validation includes SQLite integration tests for billing, fallback, secrets, isolation, wallet purchases, grants/expiry, assistant limits, and rendered views, plus existing unit tests and Vite build. SQLite is enabled only for test commands with `php -d extension=pdo_sqlite`. PostgreSQL race/load tests, live provider smoke tests, and visual browser testing remain outstanding. Built-in browser launch failed with a Windows sandbox process error.

Still pending before the full Phase 1–3 target/paid launch: provider-account spending quotas and invoice-cost reconciliation, effective-dated workspace/plan pricing overrides beyond current model defaults and user overrides, sensitive-action reauthentication, richer routing health dashboards and incident alerts, configurable downgrade grace, production concurrency drills, and browser/device verification. Do not label these phases production-certified. Phase 5 now includes a private grounded-answer playground (see OKF_PLAYGROUND.md). Phase 6 adds public visitor chat and script deployments (see OKF_EMBEDDING.md). General editor generation remains pending.

### Phase 5 implementation update — 2026-12-23

Implemented authenticated manager-only playground, published-source keyword retrieval, public/private audience isolation, citations with exact quote checks, insufficient-evidence responses, expiring credit estimates, shared provider client and credit reservations/settlement, consent-gated fallback, replay protection, encrypted retry results, and usage attribution. No source match uses no provider and costs zero credits. Knowledge changes invalidate estimates/replays and prevent settling stale answers. Provider failures release reservations.

This release tests independent questions. Persistent conversations, follow-up context, streaming and semantic retrieval/evaluation remain pending. Phase 6 now adds public visitor sessions and embed scripts. Full answers are validated before display. See [playground operations and limits](OKF_PLAYGROUND.md).

### Phase 6 implementation update — 2026-12-24

Implemented exact-origin deployments with DNS TXT verification, plan slots, pause/revocation, copyable loader script, responsive isolated chat iframe, short-lived cookie-free visitor sessions, and published-public-only answers. Visitor usage uses workspace credit reservations and platform default rates, with per-request/session/deployment/workspace rate, concurrency and spending limits. Billing history records visitor/deployment attribution; private answer data and pricing are excluded from public responses. See [embedding setup, limits and rollout gates](OKF_EMBEDDING.md).

All deployments require explicit manager enablement and consent. No real provider or deployment was enabled during development. Multi-turn conversations, inline/streamed widgets, broader analytics, dedicated widget hosting and final production rollout checks remain pending. The next product phase is website-editor assistant selection and supported content-generation proposals.

## 1. Product outcome

Customers create multiple business assistants within their plan, update knowledge at any time, test answers, and deploy chatbots to external websites using a script. Inside our website editor, users select an assistant to generate business-specific content and propose supported page, navigation, and design changes.

Every AI operation uses a shared gateway for permissions, provider routing, plan limits, pricing, credit reservations, usage recording, and fallback. Every signed-in user sees available AI credits in the application header. Super admins manage multiple provider keys, models, customer prices, budgets, and routing.

Public visitors can ask questions but cannot edit sites or access private knowledge. Editor actions require existing site management permissions. Multiple providers improve reliability; zero failures cannot be guaranteed. Complete outages must preserve drafts, release user charges, and offer a useful contact path.

## 2. Existing project foundations

| Component | Planned use |
| --- | --- |
| `app/Billing/FeatureCatalog.php` | Extend existing AI flags with versioned resource and usage entitlements. |
| Workspace/site membership | Workspace owns assistants; existing site policies authorize editor changes. |
| `app/Services/WalletService.php` | Fund explicit AI credit purchases from spendable INR wallet funds. Preserve security holds and withdrawal reservations. |
| `app/Services/EditorAiSettings.php` | Migrate the existing encrypted key into the provider registry. |
| `app/Services/EditorAiPlanner.php` | Route the existing header-link proposal through the gateway; preserve review and draft-only application. |
| `design/notes/EDITOR_AI.md` | Extend consent beyond submitted text before transmitting knowledge excerpts or editor context. |
| `design/notes/TEMPLATE_REQUIREMENTS.md` | Preserve responsiveness, palettes, and stable page/section identifiers in generated changes. |

The existing editor helper is narrow; knowledge chat, public embeddings, generalized actions, and AI credit accounting require new implementation. Verify wallet concurrency and closure behavior before enabling the purchase bridge.

## 3. OKF and knowledge architecture

Start with OKF v0.3 and pin its exact specification revision during implementation. OKF represents knowledge as Markdown with YAML metadata; retrieval is a separate concern. Start with permission-filtered keyword search and concept navigation. Introduce semantic retrieval only if evaluation supports it. References: [official repository/specification](https://github.com/open-knowledge-format/open-knowledge-format), [v0.3 announcement](https://cloud.google.com/blog/products/data-analytics/introducing-okf-v0-3).

Implement a conforming reader/writer. Keep application-specific metadata in database records or documented extensions rather than inventing required OKF fields. Imported trust labels do not grant permissions or imply local review.

Knowledge layers:

1. Original sources: text, FAQ, Markdown, text PDF, approved public URL.
2. Extracted text with source locations and extraction version.
3. Normalized OKF concepts with stable internal identifiers and provenance.
4. Permission-scoped searchable indexes and bounded concept links.
5. Reviewed release manifest identifying the exact active versions.

Every item has a workspace, audience, source version, freshness/review state, and release membership. Audience is public or editor-only; uploads default to editor-only. Machine conversion does not imply human approval. Updated content needs fresh review.

Activate complete releases atomically. Failed updates leave the previous release serving. Support comparison, replacement, deactivation, deletion, rollback, and OKF export. Deletion/revocation invalidates caches and access through historical releases; rollback cannot restore revoked sources.

Apply workspace, assistant attachment, audience, release, and current access filters before retrieval. Recheck before response/citation delivery. Bound retrieved context and concept expansion. Missing/conflicting evidence produces an uncertainty response and contact option. Public citations expose only public excerpts, never private filenames or storage URLs.

“Training” means updating and publishing knowledge, not retraining model weights. Conversations never become trusted knowledge automatically.

## 4. Ownership, permissions, and payer

Proposed default: one AI billing account per workspace. A personal workspace supports individual customers. Assistants and reusable knowledge collections belong to that workspace and can attach to several authorized sites/deployments.

The configured billing owner purchases credits using their own wallet. Other members require an explicit billing permission. A prompt never automatically debits the acting member's personal wallet.

Public visitor usage is billed to the deployment owner's workspace. Staff usage retains both acting-user and bill-to-account identifiers. User-specific rates apply only to authenticated actions by that user; visitors cannot provide a billing identity. Anonymous traffic uses workspace/plan/default rates.

Roles: owner/billing manager, assistant manager, knowledge reviewer, site editor, usage viewer, visitor, verified super admin. Define explicit policies for each operation. All members see the shared balance and their own usage; billing managers see workspace-wide usage. Conversation access is separate from billing access. Super-admin reporting is audited. Workspace ownership changes never rewrite past charges.

## 5. User flows and screens

### Assistant lifecycle

1. Open AI Assistants and see available chatbot slots and credits.
2. Create assistant: name, purpose, languages, tone, allowed topics, contact route.
3. Attach/create knowledge collection and upload sources.
4. View extraction progress/errors and estimated maximum cost for optional AI normalization.
5. Review concepts, conflicts, provenance, and public/private audience; activate release.
6. Test privately with sources, model, latency, and credit consumption.
7. Attach to a platform site or configure an external deployment and copy its script.
8. Monitor usage/unanswered questions; update through the same review process.

Navigation: AI Assistants (knowledge, playground, deployments, conversations, analytics); AI Usage (balance/history/purchases); Billing (plan and spending controls); Editor AI (assistant, context, proposals).

### Always-visible header credits

Every authenticated application shell, including the fullscreen editor and super-admin area, displays the current account's numeric available credits. Example: `AI credits: 1,250.40`. Mobile uses a compact accessible badge without hiding the number. Customer public websites do not display the owner's balance.

Click opens available/reserved/included/purchased/expiring credits, reset date, recent usage, top-up, and full history. Super admins can select an account and inspect platform totals. Display loading, stale/offline, low-credit, and zero-credit states correctly; a failed fetch is not zero.

Use one authorized balance endpoint, account-scoped caching, updates after settlement/purchase/workspace switch/browser focus, and events with bounded polling fallback. Keep visible during scrolling without covering editor controls. Announce changes accessibly without interrupting typing.

### Usage history

Record local date/time and timezone, actor or visitor, workspace, chatbot, site/deployment, action, logical request ID, final model, status, uncached/cached input tokens, output tokens, credits reserved/charged/released, and ledger references.

Include ingestion, playground, public chat, content writing, and editor operations. Details show applied price version, source release, and permitted fallback information. Filter by time, actor, assistant, site, action, model, and status; provide bounded CSV export. Keep keys, prompt text, and retrieved content out of billing exports. Provider cost/margins are super-admin-only.

## 6. Plan limits

Extend versioned plan definitions and migration rules rather than hard-coding limits in controllers. Retain existing AI feature switches.

| Entitlement | Enforcement |
| --- | --- |
| Active assistants | Atomic count on creation/reactivation; archived assistants cannot serve. |
| Knowledge bytes/source count | Reserve before ingestion; document counting of originals, versions, and indexes. |
| Source size/pages/crawl URLs/depth | Bounded parsing and crawling. |
| Active deployments/domains | Validate creation, activation, and domain changes. |
| Included credits per subscription cycle | Retry-safe grant, visible reset/expiry. |
| Allowed model groups | Validate initial route and every fallback. |
| Requests/minute and concurrency | Workspace and stricter deployment/session limits. |
| Daily/monthly spend | Include in-flight reservations. |
| Editor AI/public chat/advanced actions/live tools | Feature and permission checks. |
| Conversation retention/export | Plan-aware retention with privacy deletion taking precedence. |

Illustrative pilot settings, to approve before launch:

| Limit | Starter | Growth | Business |
| --- | --- | --- | --- |
| Active assistants | 1 | 5 | 20 |
| Knowledge storage | 25 MB | 250 MB | 2 GB |
| Sources | 20 | 200 | 2,000 |
| Active deployments | 2 | 10 | 50 |
| Included credits/cycle | 1,000 | 10,000 | 50,000 |
| Concurrent requests | 2 | 5 | 15 |
| Conversation retention | 7 days | 30 days | 90 days |

Finalize grants after choosing credit value and model margins. Credits do not guarantee a message count. Purchased credits do not bypass resource/model limits.

Existing plan versions require a compatibility migration and impact report. Downgrades block new excess resources, provide a visible grace period, and let owners choose which assistants/deployments remain active. Do not silently delete data. Define failed-renewal/cancellation behavior and deterministic upgrade/proration/grant rules.

## 7. Credits, individual pricing, and settlement

### Units and rate cards

Use integer microcredits internally: 1 credit = 1,000,000 microcredits. Wallet remains integer INR paise. Use exact arithmetic. Keep token pricing separate from credit purchase price.

Versioned sell rates are credits per million provider-billed tokens: uncached input, cached input when supported, output, and explicitly supported additional categories. Normalize provider usage without double-counting cache or reasoning tokens included in totals. Unsupported modalities remain disabled until their accounting adapter exists.

Resolve a complete rate card in this order: authenticated user+model override, workspace+model override, plan+model rate, platform default. Public visitors use workspace/plan/default. Do not accidentally mix partial fields across scopes. Admin preview shows the effective rate and why it applies.

Illustration only: 2,000 input tokens at 100 credits/million plus 500 output tokens at 400 credits/million = 0.4 credits. Round once to microcredits at settlement with a documented rule. History must show billed fractions clearly.

Super admins configure model-specific input/output/cached-input rates, purchase conversion/packages, grants, exemptions, effective dates, individual/workspace overrides, and spending limits. New prices affect new requests only. Snapshot resolved prices on each request. Record provider cost separately with currency and effective-dated FX for margin reporting. No real rupee price is approved by this plan.

### Grants and wallet purchases

Separate expiring included/promo grants from purchased balances. Consume earliest-expiring eligible grants first, then purchased credits. Reservations identify their funding grants; expiry jobs cannot consume reserved funds. A released reservation from an expired grant records expiry instead of restoring spendable credit.

Purchases require explicit confirmation; auto top-up defaults off. Spend only wallet funds above security holds and withdrawal/purchase reservations. Block purchases during wallet closure. Debit and credit issuance share a central transaction where possible; otherwise use an outbox and idempotent recovery. Retries cannot issue duplicate credits.

Proposed policy: AI credits are a service balance, not directly withdrawable cash. Refund/reversal rules reference the original purchase and unused purchased credits, with audited adjustments. Finalize terms before paid launch. Never merge security deposits with AI balances.

### Request lifecycle

1. Authorize actor/bill-to account, consent, features, model permissions, and limits.
2. Resolve route/price; bound input/context/output tokens.
3. Atomically reserve a conservative maximum charge including eligible fallback prices. Reject before spending if no safe bound is available.
4. Create a logical request with a scoped idempotency key and payload identity. Same key with changed payload is invalid.
5. Call providers outside database locks; record each attempt and normalized usage.
6. Deliver a validated result and settle once. Release unused reservation; update header/history.
7. Default charging policy: customer pays for one successfully delivered result. Failed attempts and fallback overhead are platform costs.
8. Cancellation, invalid output, incomplete delivery, or total failure releases the user charge; preserve incurred provider cost for admin reports.
9. Ambiguous timeouts/missing usage enter reconciliation with a bounded hold deadline. Never invent token counts or retain holds indefinitely. Unresolvable provider costs are absorbed by the platform under this policy.

Use append-only ledgers, unique settlement constraints, balance invariants, durable delivery/completion states, and recovery jobs. Pause further untracked spending if durable accounting is unavailable. Adjustments append reversing entries with reason/actor. Keep billing evidence separate from deletable conversation text.

## 8. Super-admin AI control centre

### Provider keys and models

Multiple keys per provider and multiple providers. Credential settings: label, adapter, encrypted secret, project/account reference, enabled/environment state, allowed models, region/data restrictions, priority, requests/tokens/concurrency limits, daily/monthly provider budget, timeout/cooldown, key version, health and audit status.

Keys are write-only, masked, never logged/flashed/sent to browsers. Rotation preserves references for in-flight calls; disabling stops new routing. Retain nonsecret historical billing references after deletion. Use established encryption/secret storage. Connection tests are explicit, bounded, and recorded as platform cost.

Model catalogue: verified provider model ID, context/output limits, text/streaming/tool/schema capabilities, adapter version, rate versions, availability, retirement date. Verify official provider documentation while implementing each adapter. Users select approved groups or Auto; they cannot submit arbitrary provider IDs/settings. Validate provider-specific settings by schema.

Only supported adapters/approved endpoints are allowed. Custom endpoints require a separately reviewed integration with outbound controls. Track quotas and budgets at shared provider-account level as well as key level.

### Fallback rules

Versioned route profiles for public chat, writing, structured editor actions, knowledge conversion, and admin tests define ordered candidates, capability requirements, cost ceiling, total deadline, maximum attempts, and data restrictions.

Retry transient network/rate-limit/server errors with bounded backoff and provider retry guidance. Quarantine invalid credentials and alert admins. Schema failures may receive one compatible retry within limits. Do not use fallback to bypass safety refusals, permissions, missing credit, or consent.

Circuit breakers and recovery probes avoid repeatedly selecting failed routes. Same-provider keys may share outages/quotas; use an independent approved provider where possible. Every fallback preserves audience, consent/region, context needs, permissions, and action schemas. Do not silently drop critical instructions to fit a smaller context.

Before output begins, switch transparently within the reservation ceiling. After partial streaming, do not splice another answer: mark incomplete and offer restart with the failed-delivery charging policy. Never repeat side-effecting tools automatically; persist tool results and use action idempotency.

If all candidates fail, preserve drafts and show temporary unavailability plus static FAQ/contact options, clearly identified. Release charges and alert admins. Initial availability target: 99.9% monthly gateway availability, tracked separately from successful provider completions; validate this target during pilot operation.

### Admin screens

- Providers & Keys: create/test/rotate/disable, health, quotas, budgets, audit.
- Models: capabilities, approved IDs, retirement, cost and sell rates.
- Routing: ordered fallback per action, limits, regions, failure simulation.
- Customer Pricing: user/workspace search, effective rate preview, overrides, grants, exemptions, suspension and reason.
- Plan AI Limits: versioned limits and subscription impact preview.
- Usage & Revenue: token totals, costs, consumed credits, failure costs, margins, account/model/action breakdown, reconciliation queue.
- Operations: provider incidents, failed ingestion, stale knowledge, queue delays, emergency switches.

Require verified super-admin permissions, CSRF protection, sensitive-action reauthentication, redacted audits, and server-side validation. Test exemptions still record cost. Admins cannot silently rewrite past charges.

## 9. Script embedding

Illustrative snippet; replace the hostname during deployment:

```html
<script async src="https://ai.example.com/widget/v1.js"
        data-chatbot="PUBLIC_DEPLOYMENT_ID"></script>
```

Flow: register deployment -> verify allowed domain -> choose public knowledge release policy -> configure appearance/privacy/contact -> set spend limits -> copy script -> test -> enable.

Use a lightweight versioned loader and isolated iframe on a dedicated origin. Support palettes, greeting, position, language, inline mode, mobile viewport, keyboard focus, screen readers, and reduced motion. Validate postMessage origin, source window, and message shape. Provide CSP setup instructions and widget rollback.

The deployment ID is public, not a secret. Never expose provider keys or management tokens. Issue short-lived deployment-scoped sessions without depending on third-party cookies. Restrict CORS/frame embedding to approved origins, but domain checks are not authentication: non-browser requests can be forged. Enforce server-side abuse protection, session/deployment/workspace rate limits and spending caps.

Only approved public knowledge/read-only capabilities are available initially. Private order/account data requires a separate authenticated integration. The embed cannot modify its external host website. Disable visitor uploads in v1; cap prompt/output/history/session duration. Sanitize Markdown/links, exclude arbitrary HTML/scripts, show privacy/contact information, and define consent before storing conversations. Revocation/suspension promptly invalidates sessions.

## 10. Website editor integration

Site managers choose an assistant from the same workspace. Validate site and assistant access every request. Private context requires membership and processing consent. Clear stale context on workspace/site switch.

Initial actions: write/rewrite selected text, headings, FAQs, SEO fields, propose draft pages using supported sections, add/edit/hide navigation links. Add form-field and palette/layout actions only after existing editor schemas/renderers can validate them. Models do not receive arbitrary code execution, SQL, filesystem, raw-script or arbitrary HTTP tools.

Flow: select assistant -> select action/context -> see cost estimate -> generate structured proposal -> server validation -> preview diff -> apply -> draft revision -> undo if needed -> publish separately.

Version actions and validate allowed properties, target IDs, links, field constraints, and operation limits. Use revision checks to prevent overwriting intervening edits. Applying is idempotent; audit actor/request/before-after revision. A model cannot directly publish. Failed application preserves the generated proposal for retry without another model charge; regeneration is a new metered request.

Generated changes preserve responsive behavior, design tokens, accessibility, and page/section analytics IDs. Unsupported requests receive a clear explanation instead of an unsafe arbitrary action.

## 11. Services and data model

Start inside the existing Laravel application with queues for ingestion/reconciliation and shared cache for distributed limits. Independently version the widget. Add separate services only when operational evidence warrants it.

| Service | Responsibility |
| --- | --- |
| AiGateway / ProviderAdapter | Normalized calls, streaming, usage, safe errors. |
| AiRouter | Eligible models/keys, circuit breakers, fallback, provider budget reservations. |
| AiPricing / AiCreditLedger | Rates, grants, reservations, settlement, purchases, reconciliation. |
| AssistantPolicy / KnowledgeAccess | Membership, site authorization, audience, consent. |
| KnowledgeIngestion / OkfCodec / KnowledgeRetriever | Safe extraction, format, review/release, bounded retrieval. |
| DeploymentService / ConversationService | Sessions, widget limits, conversation retention. |
| EditorActionPlanner / Validator | Supported proposals, schema/revision validation, apply audit. |

Proposed central tables, finalized in Phase 0:

- Billing: `ai_billing_accounts`, `ai_credit_grants`, `ai_credit_reservations`, `ai_credit_ledger`, `ai_credit_purchases`.
- Routing: `ai_providers`, `ai_provider_credentials`, `ai_models`, `ai_route_profiles`, `ai_route_candidates`, `ai_rate_versions`, `ai_price_overrides`.
- Accounting/operations: `ai_requests`, `ai_request_attempts`, `ai_usage_events`, `ai_reconciliation_jobs`, `ai_audit_events`.
- Knowledge: `ai_assistants`, `ai_knowledge_collections`, `ai_assistant_collections`, `ai_sources`, `ai_source_versions`, `ai_concepts`, `ai_knowledge_releases`, `ai_ingestion_jobs`.
- Delivery: `ai_deployments`, `ai_allowed_origins`, `ai_widget_sessions`, `ai_conversations`, `ai_messages`, `ai_editor_proposals`.

Customer records carry explicit workspace/account scope. Add foreign keys, scoped indexes, idempotency uniqueness, and deletion policies. Do not cascade content deletion into financial records. Central billing and tenant draft writes use durable events/outbox rather than assuming a cross-database transaction.

Authenticated APIs cover assistant CRUD, ingestion/review/activation, deployments, playground, balance/history/purchase, proposals/apply. Public APIs cover widget configuration, session and message streaming only. Admin APIs cover providers/models/rates/routes/limits/audits. Follow existing authentication and CSRF conventions.

## 12. Runtime flow

```mermaid
flowchart TD
    A[Upload sources] --> B[Validate and extract]
    B --> C[Normalize OKF and index]
    C --> D[Review audience and activate release]
    D --> E[Widget or editor request]
    E --> F[Authorize and check plan and consent]
    F --> G[Retrieve permitted knowledge]
    G --> H[Resolve route and price; reserve credits]
    H --> I[Provider attempt]
    I -->|Transient failure before output| J[Bounded eligible fallback]
    J --> I
    I -->|Valid delivered result| K[Settle once and update usage]
    K --> L[Refresh header balance]
    K --> M[Editor proposal review]
    M --> N[Apply draft with revision check]
    N --> O[User publishes]
    I -->|All candidates fail| P[Release charge and preserve draft]
```

The fallback loop has a finite deadline/attempt count. Initial retrieval does not use an LLM; any later AI-assisted retrieval must also pass through accounting.

## 13. Security, privacy, and operations

- Check object-level authorization on reads/writes/jobs; queued work rechecks access and revocation before activation.
- Treat source/visitor/model text as untrusted. It cannot change permissions, billing, or tool authority.
- Validate file types and parser time/memory limits; sandbox extraction. Add OCR/archives only with dedicated controls.
- URL ingestion blocks private/loopback/link-local/metadata addresses and unsupported schemes. Revalidate DNS and every redirect at connection time; restrict outbound networks and crawl size.
- Minimize provider context and enforce consent/region restrictions on every fallback. Exclude secrets/unnecessary personal data.
- Scope caches, indexes, logs, and sessions by workspace/audience. Never reuse private answers across accounts.
- Separate billing metadata from conversation bodies. Implement export/deletion, retention expiry, and backup policies.
- Alert on credential failures, unusual spend, authorization denials, failed settlements, stuck reservations, outages and queue delays; omit keys/prompts/private excerpts from notifications.
- Document worker supervision, dead letters, restore drills, incident ownership, and provider outage procedures.

## 14. Phased development and acceptance gates

Each phase delivers reviewable UI/API, relevant tests, operational documentation, migration/rollback instructions, and a disabled-by-default rollout switch until its gate passes.

| Phase | Deliverables | Acceptance gate |
| --- | --- | --- |
| 0. Contracts and baseline | Audit tenancy/billing/editor; pin OKF; settle billing identity, credit units, policies and pilot limits; define APIs; set up isolated test DB. | Baseline runs safely; sample requests have clear permission and price outcomes. |
| 1. Gateway and admin registry | Multi-key registry, model catalogue, adapter, admin forms, legacy-key migration, route profiles, kill switches. Add second provider before claiming cross-provider fallback. | Mocked tests and explicitly enabled bounded live smoke tests pass; no key leaks; existing header-link action works. |
| 2. Credits, pricing, header, history | Ledger/grants/reservations, individual rates, purchase bridge, permanent header badge, history/export, admin pricing and reconciliation. Route existing AI through gateway. | Concurrent requests cannot overspend; retries settle once; security hold stays protected; failure releases charge; every app shell displays balance. |
| 3. Plans and assistant management | Versioned entitlements, assistant CRUD, roles, model groups, renewal/downgrade rules. | Isolation and creation-race tests pass; renewal grants once; excess serving stops without data deletion. |
| 4. OKF knowledge lifecycle | Text/FAQ/Markdown/PDF/URL ingestion, review, public/private classification, releases, retrieval and export. | Conformance fixtures pass; no private public answers; updates retain active release; deletion/rollback honor revocation. |
| 5. Grounded chat/playground | Streaming, citations, abstention, conversation retention, cost visibility and evaluation set. | Evidence and audience rules hold; bounded costs/context; complete history records. |
| 6. Widget and site attachment | Script/iframe, domains, sessions, palettes, responsive/accessibility support, spending limits, CSP guide. | Works on unrelated domain and platform site; no secrets; abuse caps and revocation pass. |
| 7. Editor assistant | Assistant selection, generation, draft page/navigation actions, schemas, preview/apply/undo, conflicts. | Only authorized draft writes; concurrent edits preserved; publish explicit; all actions metered. |
| 8. Paid-launch gate | Harden fallback, partial streams, cancellations, budgets, reconciliation, monitoring, privacy jobs, load/failure drills. | No duplicate charges/writes; honest total-outage behavior; isolation and accounting invariants pass; recovery runbooks tested. |
| 9. Later extensions | Authenticated product/booking tools, OCR/formats, scheduled sync, multilingual evaluation, semantic retrieval experiments, richer editor actions. | Each extension has permission, cost and quality tests; public/private separation remains intact. |

Order: 0 -> 1 -> 2 -> 3 -> 4 -> 5 -> 6 -> 7 -> 8. Security/reliability work happens throughout; Phase 8 is the final gate. Phase 9 is optional.

First implementation slice after approval: gateway/provider registry, followed immediately by credit accounting and the global header. Keep paid public deployments disabled until launch gates pass; do not allow unmetered inference during development.

## 15. Verification and staged rollout

- Unit: pricing precedence, exact arithmetic, grant expiry, normalized tokens, routing eligibility, OKF codec, action schemas.
- Integration: concurrent credit reservations, payment replay, wallet closure, plan renewal, membership changes, settlement recovery, tenant isolation, outbox/worker crash recovery.
- Provider faults: 429/5xx, invalid key/schema, unknown timeout billing, missing usage, partial streams, cancellation, exhausted fallback.
- Browser: header in all shells, workspace switches, history, unrelated-origin embed, Chrome/Firefox/Safari, mobile keyboards, accessibility, editor diff/apply/undo.
- Knowledge benchmark: at least 100 reviewed hotel/store/service questions covering supported, missing, stale, conflicting, multilingual and private information. Proposed beta targets: >=90% supported-answer correctness, >=95% unsupported-question abstention, zero observed private/cross-workspace leakage. Any isolation failure blocks rollout regardless of score.
- Load/cost: large-document rejection, queue throughput, latency, concurrent spend, visitor abuse, no ledger drift, fallback cost exposure.
- Rollout: internal workspace -> selected pilots -> limited public deployments -> staged paid availability. Monitor errors, cost, latency, corrections and refunds at each stage.
- Rollback: independently disable providers/deployments/editor actions; restore valid knowledge/widget version; preserve ledger/audits; drain/reconcile in-flight requests. Prefer backward-compatible database changes.

The previous full test run was blocked by absent SQLite support and no dedicated PostgreSQL test database. Establish an isolated test environment before claiming integration readiness; never run destructive tests against the live database.

## 16. Business settings to finalize before paid launch

Approve INR price per credit, included grants/tier names, provider/model choices, input/output rates, refund/expiry terms, retention, allowed processing regions, support contact and availability target. These configuration decisions do not prevent architecture work; this document's pilot numbers are proposals, not approved customer pricing.

Completion means customers can create assistants within limits, publish reviewed OKF knowledge, embed externally, generate editor drafts, and inspect credits/usage at all times. Super admins can control keys/models/individual rates/fallback and reconcile every charge. Public visitors cannot edit sites or access private knowledge, and outages cannot silently double-charge or corrupt drafts.
