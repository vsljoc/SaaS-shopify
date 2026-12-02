# Product UX overview

Phase 0 design handoff · Master plan §§2–7, 10, 18 · UI specification A–G

A business owner should be able to choose the right kind of website, understand its recurring cost, and publish a first version. The first sign of success is a public URL serving the owner's chosen snapshot. Payment confirmation, site readiness and publication are three separate milestones.

| Person and context | Primary job | Evidence of completion |
|---|---|---|
| Prospective owner on the central site | Compare a shop with a service/content site, preview a template and price the subscription | Category, currency, renewal interval, limits and ad policy visible before signup or checkout |
| Verified customer_owner in a workspace | Resume setup, pay or activate an eligible free offer, launch and manage billing | Server-confirmed subscription, healthy site in My websites, launch checklist and invoice where applicable |
| customer_admin or customer_staff in an assigned site | Fulfil orders or publish content with delegated permissions | Saved order transition or published revision survives refresh, with actor and time |
| Shopper on a merchant domain | Find an available variant, buy and track an order | Merchant payment status and own order reference visible in that site's account |
| Visitor on a Dynamic Website | Find a service or project and send an enquiry | Submission receipt after durable storage |
| support_admin or super_admin in operations | Diagnose a failed site activation and safely intervene | Scoped timeline, safe incident ID, authorized retry and audited outcome |

## From discovery to first publication

1. Landing offers Create your website and Explore templates. Compare both categories without a default selection. A shop needs inventory and checkout. A Dynamic Website needs pages, projects and enquiries.
2. Register and verify email. Resume a server-saved workspace draft at the last valid step. Show site basics and a slug with the fixed domain suffix. Debounce availability checks, discard stale responses and reserve atomically at commit.
3. Select INR or USD, monthly or annual billing, then a category-valid plan. Show unit limits, domains, ads, applicable taxes and renewal terms. Changing category before checkout invalidates incompatible plan/template choices. After provisioning a category change requires an owner-approved migration and backup.
4. Preview either starter in the selected category, choose it and edit brand basics. Review the complete order. The platform provider handles subscription payment. A shopper pays through the site's merchant gateway in a separate session and ledger.
5. On provider return show Confirming payment. Resume by operation reference after closing the tab. Only verified server status advances to provisioning. Free/trial activation requires explicit eligibility, capacity and abuse checks. Failed or cancelled payment permits a safe retry.
6. Show record allocation, database, migrations, template defaults, domain and health check. Retry a failed operation under the same operation ID with permission. A healthy site opens its category dashboard. The checklist leads to content, preview and a separate publish confirmation.

## Ownership and recovery

A platform identity can belong to multiple workspaces. A workspace owns billing and sites. A tenant isolates site data. A site owns its category, template version, domains and publication state. Site switching re-resolves membership and clears old results. Shopper identities belong to their store. Resolve public hosts against verified domains and serve only published, accessible sites.

The store dashboard prioritizes orders awaiting action, stock and period sales in store currency. The website dashboard prioritizes enquiries, publication and SEO tasks. Show visits only when tracking is enabled and data exists. Operations opens on tenant failures, failed payments, MRR separated by currency and security events. Every drill-down carries its date range and scope.

Permission failures offer a safe return. Entitlement locks name the feature and eligible change. Quota failures show use, limit, unit, period and which operation is blocked. Billing grace, suspension, cancellation and archive follow server lifecycle policy. Public unavailability pages omit internal billing and incident details.

## Implementation handoff

[Information architecture](01-information-architecture.md) assigns an inventory ID to each destination. [Design system](02-design-system.md) defines shell and interaction tokens. [Component catalogue](03-component-catalogue.md) maps reusable controls to those destinations. [Template catalogue](10-template-catalogue.md) defines the four rendering contracts. Use the [review checklist](11-responsive-and-accessibility-checklist.md) and [screen-state matrix](12-screen-state-matrix.md) together before shipping any screen group.

The existing Laravel controllers, services, repositories and Form Requests remain the integration points. Proposed screens require verified backend capabilities. Demo content in the six prototype files must carry a visible prototype label. Keep legal copy, support commitments, actual prices, provider availability and measured health metrics sourced from their owners.
