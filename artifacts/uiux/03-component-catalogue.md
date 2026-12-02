# Component catalogue and reuse map

Proposed Blade interfaces below follow specification D1–D6. Each row names the data a caller supplies, the behavior the component owns and its inventory consumers. Controllers compose policy-filtered view models. Components emit named actions or standard forms with CSRF protection. Form Requests validate each mutation before services persist it.

| Component family | Inputs and behavior | Screens |
|---|---|---|
| layouts.public | Page title, authenticated account summary, navigation, main slot. Marketing header becomes a compact return link and progress label in onboarding | B1–B3 |
| layouts.customer-admin | Workspace context, optional active site, category, allowed groups, preview/live link. Account mode shows workspace navigation. Site mode displays a persistent site identity | B4–B9 |
| layouts.super-admin | Environment, MFA state, permitted search scopes, alerts, profile. Impersonation adds sticky scope, expiry and End session | B10 and scoped support view in B5 |
| layouts.storefront | Verified site, locale, pinned template version, published snapshot and tokens. Isolate store account and cart by site | B11–B12 |
| Sidebar group/item, mobile drawer, top bar, switcher | Items with href, allowed, current and lock reason. Switch only among returned memberships. Drawer traps focus, closes on Escape and restores trigger focus | B4–B10 |
| Breadcrumbs, tabs, action menu | Ordered ancestors, active destination, permitted actions. Link tabs for routes, arrow keys for in-place tab panels. Preserve Back behavior | B1.8, B6.13, B8, B10.7 |
| Stat card and status badge | Metric value, unit, period, freshness or unavailable reason. Pair a text status with icon. Link to filtered metric source where available | B5.1, B6.1, B7.1, B10.1 |
| Data table, pagination, filter bar/drawer | Column keys, stable row IDs, server page, allowed sorts/filters, applied chips, total and row actions. Search or filter resets page. Separate first-use empty from no matching rows. Confirm exact bulk count | B4.8, B6.2/12, B7.2/14, B10.2/6/17 |
| Date range and chart wrapper | Inclusive range, timezone, definition, series, currency/unit, legend and equivalent table. Distinguish missing observations from zero | B6.27–28, B9.7–11, B10.24/26/28–29 |
| Activity timeline, key/value list | Actor, timestamp, public-safe event, allowed next action, masked reference. Keep historical events in time order | B3.14, B6.13, B10.7–8, B11.13 |
| Usage meter | Used, limit, unit, period, threshold, blocked action and authorized upgrade link. Label unlimited separately | B4.7, B5.9, B9.5, B10.11 |
| Event row and severity marker | Time, severity text, source, event, scoped site, request ID, resolution and redacted details | B5.15, B10.30–33/37 |
| Field, select/searchable select, radio, checkbox, toggle | Stable ID, name, value, type, autocomplete, required, limits, helper and errors. Use native text/email/password/URL/number/textarea. Group options with fieldset/legend. Search paginates permitted options | B2, B3, B6.3–4, B7.8, B10.13 |
| Color picker and file uploader | Hex input with swatch, contrast feedback. Upload shows type/size limits, remaining quota, preview, alt text and replacement. Validate file and tenant ownership server-side | B3.10, B5.3/9, B6.3, B8.6 |
| Form section, field help/error, save bar | Section heading, dirty state, submit action, server errors and safe return. Sticky controls reserve bottom space. Keep unsaved input after validation | B4.4, B6.4, B7.3, B8.5 |
| Sanitized rich text / block editor | Allowlisted schema, current revision, permitted content references. Validate size, nesting and URLs. Offer accessible reorder controls | B7.4/8/13, B8.3–5 |
| Inline alert, toast, empty, skeleton, retry panel | Pending, first use, no results, failure reference or confirmed success with next action. Mark loading regions busy, keep retry in context, announce outcome once | B1–B12 as applicable |
| Confirmation dialog, modal, side drawer, tooltip | Label, description, opener, consequence, close action. Contain focus in modal overlays. Keyboard and touch can expose help. Inline essential instructions | B4.11, B6.15, B8.13–15, B10.36/38 |
| Stepper and access panel | Current/completed steps, resumable operation reference. Access panel distinguishes membership denial, plan lock and exceeded quota. Show only authorized recovery actions | B3, B5.19, B8.16, B9.13 |
| Block tile, canvas wrapper, selection outline/handle | Schema ID, version, allowed insert points, current selection, drag and Move up/down. Announce new position and preserve selection | B8.3–5, B7.4 |
| Block settings, viewport switcher, builder breadcrumb/page selector | Validated field definitions, page ID, global/device override, viewport width. Device toggles preserve unsaved edits | B5.6–8, B8.2–12 |
| Preview/publish bar, version item | Dirty/saved revision, private preview, publish permission, author/time/summary. Confirm snapshot publication. Restore creates another revision. Offer reload/compare on version conflict | B5.20, B7.23, B8.12–15 |

## Composed screens

Product list combines filters, paginated table and row menu. Display image, title, SKU, category, store-currency price, stock and last update. Product edit groups media, pricing, inventory, variant SKUs, organization, shipping and SEO under a single save action. Restrict cost visibility by policy.

Tenant detail combines key/value summary with Domains, Provisioning, Usage, Subscription, Health and Audit tabs. Retry belongs beside a failed timeline step. Restore opens a confirmation with site, backup time, scope and reason. Ads preview uses the tenant renderer with disclosed placement. Suppress ads in checkout and account security.

AI authoring combines a tenant-scoped source selector, credit meter, request state and editable suggestion. Inserting output updates a draft. Publishing follows the ordinary review and publish flow. Operations sees aggregate consumption and masked provider settings.
