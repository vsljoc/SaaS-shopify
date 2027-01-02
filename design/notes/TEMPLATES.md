# Templates as data, authored in the editor — read fully before building any part

Goal: the platform owner (super admin) makes site templates with the same editor owners use,
releases versions of them to the template gallery, and every new site starts from the released
version: its pages, header, footer, menus, theme and pictures.

Read also: `design/notes/BUILDER.md` (pages, sections, editor), `design/notes/IMPLEMENT.md`
(conventions, PostgreSQL tests, HTTP login), `design/notes/BRIEF.md` (design rules).

## 1. Model

- **Style** (code, `App\Site\TemplateRegistry::STYLES`): the four design families the storefront
  CSS knows (`body[data-template="<style key>"]`): `ecommerce-modern-store` (Modern),
  `ecommerce-editorial-boutique` (Editorial), `dynamic-business-professional` (Business),
  `dynamic-creative-portfolio` (Creative). A style fixes fonts, shapes and default colours.
  Every style can be used by both kinds of site.
- **Template** (central table `site_templates`): key (address-safe, unique, `[a-z][a-z0-9-]{2,39}`),
  kind (`ecommerce` | `dynamic_website`), name ≤60, description ≤200, style, palette overrides
  (`{canvas, ink, accent, surface}` hex, optional, contrast-checked), status, current version,
  current preset (jsonb), thumbnail (public disk path, optional), workspace site, based_on (the
  template a new one started from), sort_order, builtin flag.
  - status `draft` = never released or not shown; `published` = in the gallery; `hidden` = released
    but not offered to new sites. Sites already using a hidden template keep working.
  - The four existing templates are rows with `builtin = true`, version 1 and preset `null`
    (their preset stays in `resources/templates/<key>.json` until the first release from the editor).
- **Version** (central table `site_template_versions`): template_id, version, preset, note ≤200,
  released_by, created_at. Every release writes one; "Restore" releases an old preset again as a
  new version (history is never rewritten).
- **Workspace**: a normal site (tenant) owned by the super admin who created it, linked by
  `site_templates.workspace_tenant_id`, address `tpl-<key>.<platform domain>`. It is edited with
  the normal editor (`/sites/{id}/editor`), publishes like any site, and is left out of "My sites".

## 2. Preset document (stored in `site_templates.preset` and `site_template_versions.preset`)

```json
{
  "theme": { "accent_token", "sections": {announcement, header, footer}, "menus": {header, footer}, "seo" },
  "pages": [ {"title", "slug", "kind", "seo_title", "seo_description", "sections": [...]} ],
  "assets": { "m12": {"path", "widths": {"400": path, …}, "width", "height", "alt", "name", "mime", "bytes"} },
  "samples": { "products": [ {name, price_minor, compare_at_minor, stock_quantity, description, image} ],
               "projects": [ {title, summary, image} ] }
}
```

- Page links name the target page by slug, as in `resources/templates/*.json`.
- Image values are `"asset:<name>"` (a picture in `assets`) or `"demo:<name>"` (built-in sample art).
  Asset files live on the central public disk under `templates/<key>/v<version>/`.
- Category, collection and product links become `{kind: url, url: "/shop"}`; product, project,
  category and collection pickers are emptied (a new site has its own catalogue).
- `samples` only feed the gallery preview (`/templates/{key}/preview`); they are never installed.

## 3. Flows

- **Create** (console): name, key, kind, style, start from (another template of the same kind or
  a blank page), description → `site_templates` row (status draft, version 0) + workspace site
  provisioned from the starting template's preset (queued, like any site).
- **Edit**: "Open in editor" → the workspace's editor. The editor shows a slim bar: "Template
  workspace · <name> · Release from the template page →". The template switcher is hidden there.
- **Release**: console → "Release version N" (optional note). Takes the workspace's **published**
  pages and theme (blocked with a reason when nothing is published), copies its pictures, snapshots
  up to 8 products and 6 projects as preview samples, validates, stores version N.
- **Gallery**: new-site template picker, editor template switcher and template preview list
  `published` templates of the site's kind (sort_order, then name). Super admins may preview any.
- **New site**: provisioning builds the template's current preset (built-ins without a release use
  their JSON file), copies its pictures into the new site's media library, and installs it.
- **Edit a built-in**: "Create workspace" makes a workspace seeded from its current preset.

## 4. Console screens (central host, `can:manage-templates` = verified super admin)

Layout `layouts/admin.blade.php`, nav key `templates` (sidebar entry "Templates" under "Plans").
Route names and the data each view receives:

### `platform.templates.index` — GET `/platform/templates` → `platform/templates/index.blade.php`
- `$groups`: `list<{kind, label: 'Online stores'|'Websites', templates: list<$card>}>`
- `$card`: `{id, key, name, description, kind, style, style_name, status: draft|published|hidden,
  status_label: 'In gallery'|'Not released'|'Hidden', version: int, version_label: 'Version 3'|
  'Built in'|'Not released yet', released_at: ?Carbon, thumbnail_url: string, sites_count: int,
  workspace_status: null|provisioning|provisioning_failed|active, url, preview_url: ?string,
  builtin: bool}`
- Header action: "New template" → `platform.templates.create`. Flash `status` message.

### `platform.templates.create` — GET `/platform/templates/create` → `platform/templates/create.blade.php`
- `$styles`: `list<{key, name, description, thumbnail_url, colors: {canvas, ink, accent, surface}}>`
- `$sources`: `list<{key, name, kind}>` (templates that can be copied; `kind` filters them in the UI)
- POST `platform.templates.store` fields: `name` (≤60), `key` (≤40, suggested from the name),
  `kind` (`ecommerce`|`dynamic_website`, radio cards "Online store" / "Website"), `style` (radio
  cards with thumbnail), `based_on` (select; '' = "Blank page"), `description` (≤200). Errors per field.

### `platform.templates.show` — GET `/platform/templates/{template}` → `platform/templates/show.blade.php`
- `$template`: `$card` + `{palette: {canvas, ink, accent, surface} (in effect), palette_custom: bool,
  based_on_name: ?string, sort_order: int}`
- `$workspace`: `null | {id, status, host, url (live address), editor_url, has_published: bool,
  published_at: ?Carbon}`
- `$release`: `{next_version: int, can_release: bool, blocked_reason: ?string}`
- `$versions`: `list<{version, note, released_by: ?string, released_at: Carbon, current: bool, restore_url}>`
- `$styles` (as on create, for the details form)
- Forms:
  - Release: POST `platform.templates.release` (`note` ≤200) — button "Release version N"
  - Gallery: POST `platform.templates.visibility` (`visible` = 1|0) — "Show in gallery" / "Hide
    from gallery" (only when version ≥ 1)
  - Workspace: POST `platform.templates.workspace` — "Create workspace" when there is none
  - Details: PUT `platform.templates.update`, multipart: `name`, `description`, `style`,
    `sort_order` (0–999), `custom_palette` (checkbox), `palette[canvas|ink|accent|surface]`
    (`#rrggbb`), `thumbnail` (image ≤4 MB), `remove_thumbnail` (checkbox)
  - Restore: POST `platform.templates.versions.restore` (`template`, `version`) with confirm dialog
- Links: "Open in editor" (`$workspace['editor_url']`), "View workspace" (`$workspace['url']`),
  "Preview" (`$template['preview_url']`).

## 5. Ownership

- **Backend (lead)**: migrations, `App\Models\SiteTemplate`, `TemplateRegistry`, `SitePresets`,
  `PresetInstaller`, `TemplateAssets`, release/author services and repositories, controller,
  requests, routes, gate, provisioning, editor state (`workspace` key), tests.
- **Screens (helper)**: designs `design/pages/platform-templates*.html`,
  `platform-template-new*.html`, `platform-template*.html` (+ PNGs, gallery), the three Blade views
  above, `resources/css/parts/templates.css` (imported from `platform.css`), the sidebar entry in
  `layouts/admin.blade.php`, and the editor workspace bar in `resources/views/editor/index.blade.php`
  (`$workspaceTemplate`: `null | {name, url, version_label}`) + its CSS in `parts/editor.css`.

## 6. Template packs (templates in git)

A released template lives in the database and on the public disk, so it does not travel with the
code. A **pack** carries it: `resources/template-packs/<key>/template.json` (format 1: key, kind,
name, description, style, palette, based_on, sort_order, the version it was exported from, and the
released preset with picture paths as `assets/<file>`) plus `assets/` (every width of every
picture). `App\Services\TemplatePackService` does both directions:

- `php artisan templates:export <key>…` writes the current release. Built-in templates are refused
  (they already ship in `resources/templates/`).
- `php artisan templates:import <key>…` stores the pack as a release: a new key becomes a published
  template at v1 (no workspace; create one from the console to edit it); an existing key changes
  only with `--replace`, which releases the pack as its next version and takes its name, style and
  palette. Pictures are copied to `templates/<key>/v<n>/`, the preset is validated like a release,
  and on any failure the copied files are removed and nothing is stored. Picture paths must be
  plain file names inside `assets/`; anything else is dropped. Built-in keys are never replaced.
  A new template goes into the gallery category its pack names (`category`, a slug such as `food`),
  or into the one of its kind (Online stores or Websites) when that category is not here.
- `php artisan templates:import --missing` adds every pack that has no template here yet and leaves
  the others, hidden ones too, as they are. `deploy/hosterdaddy/release.sh` runs it on every
  release, so a pack merged to `main` shows in the live gallery. A pack that **changed** is not
  picked up by this: release it with `templates:import <key> --replace`.

Packs in this repo: one branch per template (`template/<name>`), each adding its pack.

## 7. Rule: no app view in any template

No template, old or new, shows an "app view". A site made in Studio is a website or a store, not a
mobile app, so a template must not promise one. Not allowed in a template:

- the **app banner** section (`app-banner`);
- App Store or Google Play buttons or links, in the footer (`app_heading`, `app_ios`,
  `app_android`) or on any other button;
- phone mockups, app screens, or photos of a phone used to show an app;
- words that send visitors to an app ("get the app", "app-only deals", "in our app").

When a reference site has such a section, leave it out, and link its button to something the site
really has (a page, the store, a form).

`App\Site\NoAppViews` checks the sections, links and words. `templates:import` and "Release version"
in the console refuse a template that breaks the rule, and `tests/Feature/TemplateRulesTest.php`
checks every template in the repo. **Pictures cannot be checked by code: look at them yourself.**

Owners are not limited: one who has an app can add the app banner or the footer buttons to their
own site in the editor.
