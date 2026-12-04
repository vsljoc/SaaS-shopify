# Studio design

Every page of the platform, the site admin, the platform console and the four site templates,
designed on 2026-12-04 and kept here so the project never depends on a design tool or a Claude
account. The designs are plain HTML that use the **same stylesheets as the app**
(`resources/css/platform.css`, `resources/css/storefront.css`), so a design and its Blade view
cannot drift apart: change a token once and both move.

## What is here

| Path | What it holds |
|---|---|
| `index.html` | Gallery of every page with its desktop and phone renders. Opens from disk. |
| `pages/*.html` | 122 designs: each page and each of its states (`<page>--<state>.html`). Real demo content, real field names and limits taken from the controllers and Form Requests. |
| `screenshots/<page>--1440.png`, `--390.png` | Full-height renders at desktop and phone width. |
| `tools/snapshot.mjs` | Re-renders every page (headless Chrome or Edge) and rebuilds `index.html`. |
| `tools/router.php` | A PHP built-in-server router that serves only the design paths (never `.env` or app code). |
| `tools/generators/` | The scripts the page groups were generated with (kept for reference; the HTML files are the source of truth). |
| `notes/BRIEF.md`, `notes/IMPLEMENT.md` | The design and build briefs every page group followed. |
| `notes/PAYMENTS.md` | Payments, shipping charges and fulfilment: data, quote, gateways, screens. |

## Viewing it

- **Quickest:** open `index.html`, or any PNG in `screenshots/`.
- **Live, at any width:** from the project root run
  `php -S 127.0.0.1:8091 design/tools/router.php`, then open http://127.0.0.1:8091/
  (pages link `../../resources/css/...`, so they need the repo root served).
- **Re-render after a change:** start that server, then `node design/tools/snapshot.mjs`
  (or `node design/tools/snapshot.mjs home dashboard` for just those pages).

## Pages

| Group | Pages |
|---|---|
| Public site and sign-in | home, login (+ error, throttled), register (+ errors), verify-email (+ sent), accept-invitation (+ unavailable), error-403/404/419 |
| Onboarding | create-site (+ website, errors), provisioning (+ ready, failed) |
| Site admin | dashboard, site-design (+ error, first, website), products (+ empty), product-form (+ edit, error), projects, project-form, team (+ not owner), account-settings, orders (+ empty), order-detail (+ updated), payment-settings |
| Platform console | plans (+ empty), plan-create (+ errors), platform-templates, platform-template-new (+ errors), platform-template (+ blocked, built-in) |
| Online store templates | store-modern-home, store-product (+ sold out), store-cart (+ empty), store-checkout (+ errors), store-confirmation, store-login, store-register, store-account, store-orders, store-order-detail (+ shipped), shopper account settings (`notes/ACCOUNT.md`, Varnam Handlooms demo: store-account overview with the default address, store-account-addresses (three saved addresses, delete dialog, the 20-address limit; + empty), store-account-address-form (Home / Work / Other with its own name, editing, first address; + errors), store-account-settings (profile with store news, email, password, delete account; + errors: passwords do not match, wrong current password, email in use, DELETE not typed), store-forgot-password (+ sent), store-reset-password (link expired), store-checkout--saved-addresses ("Deliver to" saved addresses; a new address)), store-404 (+ unavailable), store-editorial-home (+ new, search), store-editorial-product (+ sold out, states), template-preview |
| Website templates | site-business-home (+ new), site-business-project, site-creative-home (+ new), site-project-detail (+ no image) |
| Payments, shipping and fulfilment (`notes/PAYMENTS.md`, Varnam Handlooms demo) | admin-shipping (own rates: weight slabs, state extras, PIN code area; state: slab errors), admin-shipping--studio (Studio shipping with the platform rate card read-only), admin-payments (cash on delivery with fee and maximum, Razorpay live, Stripe off, PhonePe in test mode, webhook addresses to copy; states: saved, fee error), admin-order--shipping (Mark as shipped with courier and tracking link, payment attempts; states: shipped with Mark as delivered, Studio shipping with a missing tracking number, waiting for payment), platform-shipping (console rate card; states: saved, amount error), store-checkout--quote (shipping, cash on delivery fee, estimate, Razorpay/Stripe/PhonePe/cash on delivery; states: paying online, free shipping), store-checkout--undeliverable, store-pay (Razorpay pay page; states: window closed, Stripe or PhonePe), store-pay--failed, store-order-detail--tracking (courier, tracking number, Track parcel; states: not shipped yet, not paid yet) |
| Visual editor | editor (+ phone, media, library, publish); design controls (`notes/STYLE.md`): editor--style (a section's Style tab: picture background with overlay, text and colours, typography, spacing, visibility, reset; states for the header, an unstyled section and a refused save), editor--style-gradient (gradient strip, angle, radial, plain colour), editor--style-phone (the Settings sheet at 390 px), editor--site-style (Theme → Site style: own colours with contrast warnings, fonts, text size, corners, buttons), editor--text-toolbar (full rich-text toolbar with the colour, highlight and size popovers) |

## Design system

**Direction.** Platform: "the address is the word in the sentence". The landing headline holds
the visitor's own address (`kora-ceramics.studiosites.in`) as a live slot they can type into; sky
ground, navy ink, one orange action. Admin and console: a quiet *framed sheet* (tinted L-frame
sidebar and top bar, white sheet with 16 px corners, no shadows); colour only on data, status and
the one primary action. The console uses a stone frame and a navy environment strip so it never
looks like a customer's admin. Site templates carry the merchant's brand, never Studio's.

**Platform tokens** (`resources/css/platform-core.css`)

| Token | Value | Use |
|---|---|---|
| `--sky` / `--sky-2` / `--sky-pale` | `#6bb4ee` / `#7dbdf0` / `#e4f0fb` | Public and sign-in ground, tints |
| `--navy` / `--navy-2` | `#0e1822` / `#1b3d5c` | Ink, primary buttons in the admin, dark fields |
| `--orange` | `#ff5a1f` | The one public action, the wordmark's dot |
| `--frame` / `--sheet` / `--panel` | `#edf2f7` / `#ffffff` / `#f5f8fb` | Admin frame, sheet, quiet panels |
| `--edge` / `--rule` / `--control` | `#e3e8ee` / `#e9edf2` / `#c9d2dc` | Borders, table rules, input borders |
| `--muted` / `--faint` | `#4b5b6b` / `#586777` | Secondary text (both pass 4.5:1 on the frame) |
| `--data` / `--focus` | `#2b7cc0` / `#1f6fb8` | Chart hue; links and focus rings |
| ok / warn / bad / info | `#17663f` on `#e2f3e9` … | Status badges and alerts |

**Type.** Libre Franklin 400–700 (display and interface) with Source Serif 4 (marketing and
sign-in body). Admin: 24 px page title, 14–15 px interface text, tabular figures for money.

**Templates** (`resources/css/storefront-core.css`, tokens per `[data-template]`; the owner's
accent preset arrives as `--accent`)

| Template | Ground / ink / accent | Type | Character |
|---|---|---|---|
| Modern Store | `#f7f9f7` / `#182623` / `#075b50` | Instrument Sans | Product-first catalogue, square images, 4-up grid |
| Editorial Boutique | `#faf6f1` / `#302423` / `#623044` | Fraunces + Instrument Sans | Printed lookbook: centred header, portrait hero on a rule, 3-up grid |
| Business Professional | `#f4f7fa` / `#182b3b` / `#194c71` | IBM Plex Sans | Statement hero, proof strip, case studies, "Start a project" |
| Creative Portfolio | `#f8f5ed` / `#25221f` / `#493e77` | Instrument Serif + Instrument Sans | Art book: huge type, work on a 12-column grid, signed footer |

**Shapes and rules.** One button shape per surface (6 px in the platform, the template's radius
on sites), 44 px minimum touch targets, no gradients, no shadows on resting surfaces (only menus,
dialogs and toasts), no eyebrow labels, headlines at most two lines at every width.

**Responsive.** Phone first with breakpoints 750 / 990 / 1200 / 1400; the full behaviour of every
screen is in [`docs/RESPONSIVE.md`](../docs/RESPONSIVE.md).

**Pictures.** No stock photography: demo products and projects are flat drawings in
`public/images/demo/*.svg` (bowls, vases, cloth, posters, a studio window). Template thumbnails in
`public/images/templates/*.png` are renders of the real templates. Replace both with the
merchants' own photographs as real sites go live.

## Placeholders to settle before launch

- The platform name "Studio" is a working name (`PLATFORM_NAME` in `.env`, `config/platform.php`).
- `studiosites.in` in the designs stands for the real platform domain (`PLATFORM_DOMAIN`).
- Pricing says "₹0 today" because site creation is free until billing is switched on; replace it
  with real plan prices when paid plans launch.
- Footer legal links wait for terms and privacy pages from the owner.
