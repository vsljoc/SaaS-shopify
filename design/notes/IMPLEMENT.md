# Implementation brief: build your designed pages as Blade views

You designed a group of pages in `design/pages/`. Now implement them in the Laravel app so the real
pages look and behave like your designs at every width. Same rules as BRIEF.md (house rules,
responsive, accessibility). Your CSS partial stays the only CSS you edit.

## What already exists (use it, do not fork it)
- Layouts (read them first):
  - `resources/views/layouts/public.blade.php`: marketing header/drawer/footer, body `.pub`.
  - `resources/views/layouts/admin.blade.php`: framed-sheet shell. Call it as
    `@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'orders', 'navCounts' => [...], 'console' => false])`.
    `shellSite` switches the sidebar to site context (store or website nav); `nav` is the current item
    key (`sites`, `settings`, `orders`, `products`, `payments`, `projects`, `design`, `team`, `plans`).
    Sections: `title`, optional `top`, `content`, optional `main_class` (e.g. `app-main--narrow`).
    It already includes the flash messages (`partials/flash`) and the confirm dialog
    (`partials/confirm-dialog`, used by `<form data-confirm="...">`). `@push('scripts')` for extras.
  - `resources/views/layouts/storefront.blade.php`: tenant site shell (fonts per template,
    announcement, header with drawer, footer, preview ribbon). Needs `$site`, `$content`, `$template`;
    optional `$preview`, `$templateDemo`, `$editUrl`. Sections: `title`, `description`, `content`.
    `$cartCount` and `$shopper` come from a view composer.
  - There is no auth/wizard/state layout yet: if your group needs one, create
    `resources/views/layouts/<name>.blade.php` that includes `partials/head` (fonts + Vite assets).
- `<x-icon name="..."/>` (`resources/views/components/icon.blade.php`): one outline icon set.
  Pass `class=""` inside storefront pages.
- `App\Models\Tenant::publicUrl($path)` gives the live site URL with the dev port.
- `App\Services\SiteOverviewService::openOrders($tenant)` gives the open-order count for the
  admin nav badge. Call it only when tenancy is NOT initialised (it initialises and ends tenancy).
- Template manifests in `App\Site\TemplateRegistry` now have `fonts` and `thumbnail` keys.
- Demo data exists locally (owner `owner@studio.test`, sites kora / maison-lune / northline / ishaan
  at http://<slug>.localhost:8010). The app runs at http://localhost:8010 (do not start or stop it).

## Rules
- Keep every route, HTTP method, form field name, CSRF token, validation behaviour, authorization
  check and redirect exactly as the backend expects. Read each controller before changing a view.
- You may make small, safe controller/service changes when a design needs data the view does not
  get (for example a count). Keep Controller → Form Request → Service → Repository → Model, never
  weaken authorization, never break tenant isolation, never initialise tenancy inside a view.
- Replace the old view in place (same view name) unless a new view is clearly needed. Remove inline
  styles and Tailwind CDN classes from the views you rewrite; use the design system classes.
- Escape all user content (`{{ }}`); never `{!! !!}` user data. Money comes in integer paise:
  format with `number_format($minor / 100)` (or 2 decimals where paise matter) and a ₹ prefix.
- Long text (`about`, descriptions, bodies) keeps line breaks via CSS `white-space: pre-line`.
- Do not edit files outside your group (other groups are working at the same time), except the
  controllers/services your pages use. If two groups would touch the same file, stop and report.

## Check
- `php artisan view:cache` must pass; `php -l` on any PHP you change.
- Run the tests that cover your pages against PostgreSQL (from the repo root, bash):
  `export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=saas_shopify_test DB_USERNAME=saas_app DB_PASSWORD="$(cat C:/xampp/pgsql-data/saas-shopify-secrets/app-password)" PROVISIONING_TEST_DATABASE=saas_shopify_test && php artisan test --compact --filter=<TestClass>`
  Some tests assert strings in rendered HTML (e.g. `object-position:20% 80%`, accent hex values):
  keep the behaviour they test; update an assertion only when the markup changed but the behaviour
  is the same, and say so in your report. Do not run the whole suite in parallel with other helpers
  more than once; prefer `--filter`.
- Fetch your pages over HTTP and confirm 200 and sensible HTML. For signed-in pages, log in with
  curl and a cookie jar: GET http://localhost:8010/auth/login, read the `_token` hidden input, POST
  email/password (credentials: `DEV_OWNER_EMAIL`/`DEV_OWNER_PASSWORD` or `DEV_SUPER_ADMIN_*` in the
  gitignored `.env`; never print or copy them anywhere else), then GET your pages with the jar.
  Storefront pages: http://kora.localhost:8010/... (shopper sign-up works there).
- Do not use the in-app browser pane; the lead will review every page visually afterwards.

## Report back (short)
Views rewritten/created, controller/service changes (why), tests run and results, anything you
could not match to the design and why.
