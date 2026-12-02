# Responsive and accessibility review

Use this checklist for prototypes 04–09, then repeat against each production screen ID. Record build/revision, screen, fixture, role/site, browser, viewport, input method, expected and observed result, evidence and retest date. Unchecked items are acceptance criteria awaiting execution.

| Surface | 360px phone | 768px tablet | 1440px desktop |
|---|---|---|---|
| 04 marketing/auth | Open menu, compare categories, submit invalid signup | Read pricing at 200% text size | Tab through hero, preview and sign-in in reading order |
| 05 onboarding | Edit slug during check, select currency, review total | Rotate during preview, retain draft | Compare both plans and return from pending checkout |
| 06 account/admin | Switch site, filter orders, open row detail | Edit content using panel toggles | Use editor library, canvas and inspector by keyboard |
| 07 operations | Read alert, open tenant, exit support session | Inspect event detail and close drawer | Filter finance by currency and inspect severity timeline |
| 08 store | Select variant, change quantity, review totals | Inspect both templates and portrait gallery | Navigate catalogue → product → checkout → status |
| 09 website | Open project, complete enquiry with errors | Inspect both templates and navigation | Follow service/project → enquiry receipt |

## Layout and input

- [ ] Check all three widths, portrait/landscape, long names, empty and populated content. At 320 CSS px or equivalent zoom allow reflow. Keep unavoidable comparison-table scrolling inside a labelled, keyboard-scrollable region.
- [ ] At 200% zoom and increased text spacing, labels, errors, currency and sticky actions remain visible. Test the virtual keyboard against submit, checkout, end-session and modal close buttons.
- [ ] Preserve heading order, one main landmark, skip link, meaningful document title and active navigation. Reading and focus order follow the content at each breakpoint.
- [ ] Complete every flow with Tab, Shift+Tab, Enter, Space and Escape as applicable. Focus is visible and unobscured. Resize, close drawers and cancel dialogs without losing place. Restore focus to opener or next logical row after deletion.
- [ ] Provide labelled buttons for icon-only and drag operations, including reorder up/down. Use visible labels and sufficiently spaced targets, aiming for 44×44 CSS px. Never require hover or color perception to discover an action.
- [ ] In a screen reader, inspect switcher, tabs, form groups, table captions, header associations and sort direction. Announce filter counts, slug availability, upload results and saved state once. Avoid repeated announcements during polling.
- [ ] Measure text contrast ≥4.5:1 (large text ≥3:1), control boundaries, meaningful graphics and focus indicators ≥3:1 against adjacent surfaces. Test tenant overrides, selected rows, errors and dark header.
- [ ] Respect reduced motion, avoid flashing content and retain all information with animation disabled. Cover images have appropriate alt or decorative empty alt. Charts expose values, units, range and summary without pointer interaction.
- [ ] Forms expose required/optional, format, length, autocomplete and hints. Submit invalid data, follow summary links to associated fields, correct one field, retain safe entries and confirm successful persistence after reload.
- [ ] Modal title and consequence are announced. Focus stays within open modal, background is inert and safe cancel is reachable. Check sticky headers, support banner and sticky purchase bar together.

## State, identity and release checks

- [ ] For each B group, load as allowed, logged out, wrong role and another site's member. Repeat direct URL and mutation attempts with a foreign record. Denial excludes record details, counts and private previews.
- [ ] Check feature lock and exact quota boundary. Show remaining permitted actions, disabled reason and eligible upgrade/top-up. Recheck limit on concurrent submission.
- [ ] Exercise first use, no search matches, delayed response, offline failure, retry and validation. Prevent duplicate requests. Confirm persisted state after refresh and Back. Review console, network and local assets.
- [ ] Confirm irreversible actions show target, impact and count. Verify CSRF, escaped/sanitized authored content and absence of private credentials in DOM, client state, errors and logs.
- [ ] Test pending, failed, cancelled and verified payment, plus retryable provisioning failure. Pending return parameters cannot activate a tenant. Distinguish merchant orders from platform subscriptions and keep INR/USD totals separate.
- [ ] Check all four template keys, preview device switches, draft access, immutable publication and restore history. Verify public pages show the published version with tenant SEO metadata.
- [ ] Confirm impersonation scope, expiry, persistent banner, End session and audit record. Check environment label and masked operations fields.
- [ ] Review page weight and layout shift from images/fonts. Test large lists with server pagination and failed assets. Record reference hardware, dataset and concurrency for origin timings against master plan §15.5.

Prototype review can demonstrate navigation, focus, layout and simulated states with labelled demo data. Production acceptance also requires actual authorization, tenant isolation, provider verification and persisted outcomes. Record each result independently.
