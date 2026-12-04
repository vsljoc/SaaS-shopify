# Design brief for every page group (read fully before starting)

Project: **Studio**, a Laravel 13 multi-tenant website builder in `C:\xampp\htdocs\SaaS-shopify`.
Owners sign up, create an online store (`ecommerce`) or a business website (`dynamic_website`) on a
subdomain, pick one of four templates, customise it in a form-based editor, and publish. Stores have
products, cart, checkout, orders, customer accounts and reviews. Each site has its own PostgreSQL schema.

## The system you must use
- `resources/css/platform.css` + `resources/js/platform.js`: public site, sign-in, onboarding, site
  admin ("framed sheet": tinted L-frame sidebar + 48px top bar, white sheet), platform console.
- `resources/css/storefront.css` + `resources/js/storefront.js`: tenant sites. Four templates set via
  `<body data-template="...">`: `ecommerce-modern-store`, `ecommerce-editorial-boutique`,
  `dynamic-business-professional`, `dynamic-creative-portfolio`. The owner's accent arrives as
  `style="--accent:#hex"` on body.
- Read the relevant CSS file completely first and reuse its classes. Your extra CSS goes ONLY in your
  group's partial `resources/css/parts/<group>.css` (already @imported). Never edit platform.css,
  storefront.css, another group's partial, or another group's pages. If a shared component needs a
  change, say so in your final report.
- Reference pages to match in structure and quality: `design/pages/home.html` (public),
  `design/pages/dashboard.html` (admin shell, copy its sidebar/top bar markup exactly),
  `design/pages/store-modern-home.html` (storefront header/footer markup).
- Fonts: copy the Google Fonts `<link>` from the matching reference page. Platform: Libre Franklin
  (UI/display) + Source Serif 4 (marketing/auth body). Templates: Modern Store = Instrument Sans;
  Editorial Boutique = Fraunces (display 500) + Instrument Sans; Business Professional = IBM Plex Sans;
  Creative Portfolio = Instrument Serif (display) + Instrument Sans.
- Images: flat drawn demo art in `public/images/demo/*.svg` (bowl-sage, vase-sand, mug-ink,
  plate-clay, jug-stone, cups-stack, cloth-fold, paper-diptych, studio-window, poster-type).
  Template thumbnails: `public/images/templates/{template-key}.png` (generated later; reference them).
- Files: `design/pages/<name>.html`, static HTML that opens from disk; link assets with
  `../../resources/...` and `../../public/...`. Link pages to each other by their file names.

## Content must be real for this product
For every page, read the current Blade view(s), controller(s), Form Request(s) and routes
(`routes/web.php`, `routes/tenant.php`, `Modules/Tanent/routes/web.php`) so each field, action,
status, limit and message in your design maps to what the backend actually does (field names,
max lengths, allowed values, statuses). Do not invent features the backend lacks. Do design the
states every screen needs: empty, validation error (field + summary on long forms), pending/
submitting, success flash, permission denied/locked where relevant. Put alternate states as extra
sections in the same file under a visible divider labelled "State: ..." OR as separate files named
`<page>--<state>.html` (preferred for whole-page states). List backend gaps you notice in your report.

Demo data (keep consistent everywhere): owner Aarti Shah <aarti@koraceramics.in>; store
"Kora Ceramics" at kora-ceramics.studiosites.in (Modern Store, accent forest #075b50); website
"Northline Studio" at northline.studiosites.in (Business Professional); store "Hari Tea" setting up.
Staff: Rohan Mehta (admin), Neha Iyer (staff). Shoppers: Priya Nair, Arjun Rao. Prices in INR as
₹1,450 (store prices are integer paise in the DB). Products as on store-modern-home.html. Totals
must add up exactly; order numbers look like the backend's format (check Order model/service).

## House rules (measured; do not break)
No gradients. No shadows on resting things (only menus, dialogs, toasts). No eyebrow/kicker labels
above headings, no tiny uppercase letter-spaced labels, no monospace, no 01/02/03 numbering, no
emoji, no icon-in-tinted-square cards, no glass/blur, no lorem ipsum or Acme/John Doe. Headlines
at most two lines at every width. Sentence case. Colour only on data, status and the one primary
action. Admin screens: one h1 (24px) per page, quiet 1px borders are fine, tables are rules and
alignment (no zebra, no header fill), numbers right-aligned in tabular figures, every figure has a
unit, missing values are a grey dash.

## Responsive (VARNAkosh level)
Phone first; breakpoints 750 / 990 / 1200 / 1400. No horizontal scroll at any width from 360px.
Touch targets 44px. Admin sidebar becomes a drawer below 990 (already in the shell). Tables stack
into labelled rows on phones (`.table--stack` + `data-label`) or scroll inside their wrapper.
Sticky bars respect `env(safe-area-inset-bottom)`. Forms single column on phones. Respect
prefers-reduced-motion. Accessibility: a label for every input, `aria-describedby` for hints and
errors, visible focus, landmarks, skip link, alt text.

## Check your work
A static server already runs at http://127.0.0.1:8091 serving /design, /resources/css,
/resources/js, /public/images. For each page run (from the repo root):
`node C:/Users/Dell/.claude/skills/design-taste-frontend/scripts/inspect.mjs http://127.0.0.1:8091/design/pages/<page>.html --out .taste-skill/<group>/<page>`
(add `--app` for admin/console pages). It saves screenshots at 1440, 768 and 390 and prints checks.
Open EVERY screenshot with the Read tool and fix what looks wrong. Page-marketing checks such as
"few pictures", "no footage", "still page", "font not dealt" do not apply to app screens or tenant
storefront pages; overflow, contrast, headline lines, empty bands and ragged rows do apply.
Do not use the in-app browser pane (other helpers share it).

## Report back (short)
Files created, each page's states, CSS you added, shared-component changes you want, backend gaps.
