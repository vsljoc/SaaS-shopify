# Page builder contract (read fully before building any part)

Goal: every site has many pages; every page is an ordered list of **sections**; every text,
picture and link in a section is an editable field; header, footer, announcement and menus are
site-wide and editable; one **Publish** makes the draft live. Templates are starter content
(theme + pages) that the platform owner will later author in the same editor.

Already written (do not change their public API without telling the lead):
`app/Site/Sections/{Field,SectionType,Registry,SectionValidator,RenderContext,Renderer,MediaLookup}.php`,
`app/Site/Sections/Types/{Announcement,Header,Footer,Hero,RichText}.php`, `app/Support/RichText.php`.
Read them. Smoke test: `SectionValidator::page()` coerces, clamps, sanitises and rejects bad links.

## 1. Documents

### Section (stored shape, produced by SectionValidator)
```json
{"id":"s3f9a1b2c4d","type":"hero","hidden":false,
 "settings":{"heading":"…","image":12,"button_link":{"kind":"page","page":3,"url":null}},
 "blocks":[{"id":"s0a1…","type":"question","settings":{"question":"…","answer":"…"}}]}
```
Image values: media id (int), `"demo:<name>"` (files in `public/images/demo/<name>.svg`), or null.
Link values: `{"kind":"none"|"page"|"url","page":?int,"url":?string}`.

### Page document = `list<Section>` (the `draft` / `published` columns of `site_pages`)

### Theme document (tenant `site_settings` row with key `theme`)
```json
{"draft": Theme, "draft_saved_at": iso, "published": Theme|null, "published_at": iso|null}
Theme = {
  "template_key": "ecommerce-modern-store", "template_version": "1.0.0",
  "accent_token": "template" | one of TemplateRegistry::ACCENTS keys,
  "sections": {"announcement": Section, "header": Section, "footer": Section},
  "menus": {"header": MenuItem[], "footer": MenuItem[]},
  "seo": {"title": string, "description": string}
}
MenuItem = {"id": "m…", "label": string(≤60), "link": Link, "children": MenuItem[] (one level, header only)}
```
Max 40 menu items per menu, depth 2. Menus are validated with the same link rules as fields.

## 2. Tenant tables (new tenant migrations in `database/migrations/tenant/`, base folder: both kinds)

- `site_pages`: id, title (≤120), slug (≤80, unique, `''` = home, `[a-z0-9]+(-[a-z0-9]+)*`), kind
  (`home|page`), visible bool default true, `draft` jsonb, `published` jsonb null, seo_title (≤70),
  seo_description (≤160), sort_order int, draft_saved_at, published_at, timestamps. Exactly one
  `home`. Reserved slugs: account, cart, checkout, order, products, collections, work, blog,
  search, tenancy, storage, build, images, up, api, admin.
- `site_media`: id, path (largest copy), widths jsonb (`{"400":"…","800":"…",…}`), width, height,
  bytes, mime, alt (≤200), uploaded_by (central user id), timestamps.
- `site_revisions`: id, page_id null (null = theme), document jsonb, published_by, created_at;
  keep the newest 30 per document.

## 3. Public rendering

- `GET /` home page, `GET /{slug}` other visible published pages (route defined after all fixed
  tenant routes, slug regex as above). 404 when not published or hidden.
- Draft preview (owner/admin only, noindex): `GET /sites/{tenantId}/preview/{pageId?}` on the
  central host, `?editing=1` adds editing attributes (`RenderContext::editing`).
- A page renders through `App\Site\Sections\Renderer::render($sections, $ctx)` inside view
  `sites/page.blade.php` (extends `layouts.storefront`). The layout draws announcement, header
  and footer with `Renderer::global('header', $theme['sections']['header'], $ctx)` and the menus
  from `$ctx->theme['menus']`. Every storefront view (cart, checkout, account, product, project,
  404) passes `$ctx` so header/footer are the site's real ones.
- `RenderContext` is built by one factory (`App\Site\SiteRenderContextFactory`) from the site,
  the theme (draft or published), the page slug map and request query.

## 4. Editor API (central host, `auth` + `verified`, `TenantPolicy::manage`, JSON)

| Method | Path | Does |
|---|---|---|
| GET | `/sites/{id}/editor` | Editor screen (Blade shell) |
| GET | `/sites/{id}/editor/state` | `{site, pages[{id,title,slug,kind,visible,status:"live"|"changed"|"draft"}], theme (draft), definitions (Registry::definitions), accents, urls}` |
| GET | `/sites/{id}/editor/pages/{page}` | `{page:{id,title,slug,kind,visible,seo_title,seo_description}, sections (draft)}` |
| PUT | `/sites/{id}/editor/pages/{page}` | save draft sections + page fields → 200 `{saved_at}` or 422 `{errors}` |
| POST | `/sites/{id}/editor/pages` | create `{title, slug?, from: "blank"|"copy", copy_of?}` |
| DELETE | `/sites/{id}/editor/pages/{page}` | delete (not home) |
| PUT | `/sites/{id}/editor/theme` | save theme draft (sections + menus + accent + seo) |
| POST | `/sites/{id}/editor/publish` | publish theme + every page whose draft differs; writes revisions |
| GET | `/sites/{id}/editor/revisions?page={id|theme}` | list `{id, published_at, by}` |
| POST | `/sites/{id}/editor/revisions/{rev}/restore` | copy into the draft |
| GET | `/sites/{id}/media?page=n` | `{data:[{id,url,thumb,alt,width,height,bytes}], next}` |
| POST | `/sites/{id}/media` | multipart `file` (jpg/png/webp ≤ 8 MB) → media item |
| PATCH | `/sites/{id}/media/{media}` | `{alt}` |
| DELETE | `/sites/{id}/media/{media}` | 409 `{used_on:[page titles]}` when referenced |

Every write: Controller → Form Request → Service (authorises, validates documents with
`SectionValidator`) → Repository. Uploads are processed **before** tenancy starts (filesystem
bootstrapper hazard) to `sites/{tenantId}/media/{uuid}-{w}.webp` on the central public disk,
widths 400/800/1200/1600, never upscaled (`App\Support\ImageProcessor`).

## 5. Section views

`resources/views/sites/sections/{key}.blade.php` receives `$section, $settings, $blocks, $data,
$ctx, $index`. Rules: escape every text with `{{ }}`; print rich text with `{!! $settings['body'] !!}`
(already sanitised); images via `$ctx->image($settings['image'])` (null → a designed placeholder);
links via `$ctx->href($settings['button_link'])` (null → no link/button); mark editable text
with `{!! $ctx->edit('heading') !!}` / `{!! $ctx->edit('question', $i) !!}` on the element that
shows exactly that text. Section root: `<section class="sf-section sf-sec-{key}" id="{anchor or
section id}">`. Styles in `resources/css/parts/sf-sections.css`, per template via
`[data-template]`, using the existing tokens in `storefront-core.css`. No inline `<script>`.

### Motion and full-bleed options

Plain settings on existing sections plus one section type; `resources/js/storefront.js` runs them
and `sf-sections.css` ("Motion & full-bleed") styles them. Nothing moves by itself in the editor
(`body.is-editing`) or for visitors who prefer reduced motion; without script everything still shows.

| Where | Setting | Effect |
|---|---|---|
| Header | `hide_on_scroll` (needs `sticky`) | `data-sf-autohide`: slides away going down, back going up |
| Header | `transparent` | `data-sf-over`: white and see-through on a page whose first section has `data-sf-bleed`, solid after scrolling |
| Hero | `full_screen` (overlay layout + picture) | `.sf-hero--full`, `data-sf-bleed`: picture fills the first screen edge to edge |
| Hero | `zoom` | `.sf-zoom`: slow continuous zoom on the picture |
| Slideshow (new) | `height`, `autoplay` 0–12 s, `transition` fade/slide, `zoom`, `overlay`, `align`; blocks `slide` ×6 | `data-sf-slideshow`, `data-sf-bleed`: arrows, swipe, dots that fill, pause button (autoplay pauses on hover/focus and in hidden tabs) |
| Projects, Gallery | layout `carousel` | `data-sf-carousel`: scroll-snap strip, the middle item large with its caption, arrows and ←/→ |
| Picture banner | height `full`, `full_width`, `parallax` | `.sf-banner--bleed` (+ `data-sf-bleed`), `data-sf-parallax` |
| Features | block `link` | the item becomes one link with an arrow (quick links) |
| Features | layout `spotlight` | the first item large, the others as a list with small square pictures beside it |
| Projects | `columns` auto/2/3/4 (grid layout) | `.sf-work--cols-N` |
| Features, Projects | `ratio` auto/portrait/tall/square/landscape/wide | picture shape (`.sf-ratio--*`); in a spotlight only the lead item takes it |
| Features, Projects, Gallery | `link_label` + `link` | a "View all" pill at the right of the heading (`partials/head-link`) |
| Showcase (new) | label, heading, line, rich text (a list shows with check marks), button, picture side, `autoplay` 0–12 s, panel colour token; blocks `picture` ×8 | words beside a panel of pictures that take turns, on the slideshow's script (dots, pause, swipe) |
| Hero | `float` (not full screen) | the picture drifts gently up and down |

With site style `motion` on, card pictures also lean in a little on hover and linked cards lift.

### Booking and chat

A site shows what its owner connected on the site's **Booking & chat** screen (`SiteConnectionsController`,
`App\Services\SiteConnections`): booking pages (many per site) and chatbots (one deployment per site).

| Where | Setting | Effect |
|---|---|---|
| Every page | booking button text and corner, set on the Booking & chat screen | a "Book a time" button fixed in the corner; the chat button takes the other corner |
| Booking (`booking`) | heading, text, `layout` cards/list, `button_label`, `details`, background, anchor | the live meeting types of the connected booking pages; empty (and hidden) when no page is connected. Picking a time happens on `/book/{page}/{type}` on the central host |

`book` stays usable as a page address on a site (`PageSlugs::FREE`): the calendar only uses `/book/{page}`.

### Food store options

| Where | Setting | Effect |
|---|---|---|
| Header | layout `storebar` (stores), `search_hint`, `category_menu`, `support_label` + `support_phone`, `bar_color` | logo, a search box (to `/search?q=`) and round icons, then a coloured bar: "All categories" (top-level categories with their pictures, a disclosure), the menu and a support phone; `data-sf-shrink` tightens the top row on scroll. Phones: search under the logo, categories in the drawer |
| Category tiles | `shape` `round` | small round pictures, names centred; with layout `row`, a strip with arrows (`data-sf-strip`) |
| Promo banners (new) | heading, `height`, `overlay`, `align`; blocks `banner` ×3 (picture, small line, heading, line, button, colour without a picture) | offer banners side by side; a linked banner is one link and its picture leans in on hover |
| Offer countdown (new) | small line, heading, text, `mode` week/day/date, `ends_at`, `zone`, `ended_text`, button, picture, picture side | days/hours/minutes/seconds to Sunday night, midnight or a set date; `data-sf-countdown` ticks (not in the editor) and starts the next week or day; a passed date shows the ended line |
| Footer | `layout` `columns`, `logo`, `menu_heading`, `show_categories` + `categories_heading`, `address`; blocks `column` ×3 (heading, six links) | logo and text, then headed columns (footer menu, link columns, top categories, contact with round social icons and the address) |
| Footer | `whatsapp` + `whatsapp_message`, `back_to_top` | a round WhatsApp chat button (wa.me, gently pulsing) and a back-to-top button fixed in the corner of every page |

Product card badge and quick add are site style keys (`card_badge`, `quick_add`, STYLE.md §4).

### Hotel options

| Where | Setting | Effect |
|---|---|---|
| Slideshow | `video` (an https link to an .mp4 or .webm file) | plays muted and looped behind the first slide; the slide's picture is the poster and stays when the video cannot play, the visitor prefers less motion or saves data, and in the editor |
| Features | layout `overlap` | pictures with the title, text and button on a box over their lower edge |
| Features | layout `slider` | those cards in one row with arrows (`data-sf-strip`) |
| Features | layout `carousel` | one wide card in the middle, its box over the picture's corner, the neighbours dimmed (`data-sf-carousel`) |
| Features | block `button_label` | with a link, a button (e.g. "Book now") in place of the title's arrow |

Lines on section headings are the site style key `heading_line` (STYLE.md §4). Cinzel is in the font list.

### Stays options

| Where | Setting | Effect |
|---|---|---|
| Stay search (new, Intro) | heading + `dot`, `text`, `placeholder`, `hints` (one per line), `show_dates`, `show_guests`, `button_label`, `search_link`; blocks `tab` ×4 (icon, label, link, `active`), `picture` ×5 | a rounded panel: heading with an accent dot, icon tabs, a search bar (where, check-in/out, guests, rooms) sending a GET to `search_link`, and a collage whose pictures pop in one by one; `data-sf-hints` types the suggestions into the empty box |
| Stay enquiry (new, Contact) | heading, text, `empty_text`, `email`, `whatsapp`, button labels, `change_label` + `change_link` | on the page the search opens: the searched place, dates and guests, with an email and a WhatsApp message filled in; "Change search" goes back with the values kept |
| Trust cards (new, Text) | `count_up`; blocks `card` ×4 (four round pictures, `stars`, `figure`, `text`, `link`) | small outlined cards; overlapping round pictures or stars pop in, a figure with digits counts up (`data-sf-count`, keeps Indian or international grouping) |
| Link directory (new, Text) | heading, `subheading`, `text`, `columns`; blocks `entry` ×36 (title, title link, six links) | columns of entries; an entry with links is a `<details>` with a turning chevron |
| Features | layout `cards`, `picture_below`; block `price` | white rounded cards in a row with arrows (`data-sf-strip`), the price line bold at the foot; with `picture_below` the picture sits under the words |
| Footer | `app_heading`, `app_ios`, `app_android` | App Store / Google Play buttons under the footer text, each only when linked. Never set in a template (TEMPLATES.md, section 7) |

**Stay search contract (for a booking backend).** The search bar sends `destination`, `check_in`,
`check_out` (Y-m-d), `guests` (1–20) and `rooms` (1–10, at most `guests`) as a GET query.
`App\Site\Stays\StaySearch::fromQuery()` reads them leniently (bad dates dropped, numbers clamped) and
`StaySearch::rules()` gives the matching Laravel rules. To take bookings, register a POST route named
`tenant.stays.enquiry` (routes/tenant.php): the Stay enquiry section then renders a form to it on live
sites (CSRF token, the search as hidden fields, plus `name`, `email`, `phone`, `message`) instead of the
email and WhatsApp buttons; template demos, previews and the editor never post. Pointing the search bar
at a results page later is only a change of its `search_link`.

### Restaurant options

| Where | Setting | Effect |
|---|---|---|
| Restaurant list (new, Commerce) | heading, text, `show_cuisines` + `all_label`, `show_search` + `search_hint`, `show_sort`, `columns` 2–4, `empty_text`; blocks `restaurant` ×24 (picture, name, link, `rating`, `reviews`, `cuisines` comma-separated, `note`, `tag_1`, `tag_2`, `badge`) | a grid of cards (picture that zooms on hover, name, filled star with the count, cuisines and note, offer tags, a label on the picture); cuisine buttons come from the cards' cuisines; `data-sf-restaurants` filters in place, cards that come back rise in, the address follows |
| App banner (new, Intro) | `code` (QR or icon), heading + `highlight`, text, `app_ios`, `app_android`, `image`, `float` | a rounded tinted panel; the highlighted words take the accent, the right picture rises in when seen and floats gently |
| Header | `location_label`, `location_link` | a pin with "Location" and the place beside the logo (wide screens, classic layout) |
| Announcement bar | `button_label` + `button_link`, `button2_label` + `button2_link` | outlined buttons beside (or instead of) the message |

**Restaurant filter contract (for a restaurants backend).** The list reads `cuisine` (a slug, as
`RestaurantFilter::slug()` makes it: "North Indian" → `north-indian`), `q` (up to 80 characters, every
word must appear in the name, cuisines or tags) and `sort` (`recommended`, `rating`, `offers`) from the
address. `App\Site\Restaurants\RestaurantFilter::fromQuery()` reads them leniently and `rules()` gives
the Laravel rules. Without script the buttons are links and the box is a GET form, so a filtered link
works on first load; with script the same filter runs on the page. A backend that keeps restaurants in a
table builds rows shaped `['name', 'cuisines' => [slug => label], 'rating', 'tags' => [...]]` and calls
`RestaurantFilter::fromQuery($request->query())->apply($rows)`; the cards' links are chosen per card in
the builder (a menu page, WhatsApp or an ordering app).

### Category options

| Where | Setting | Effect |
|---|---|---|
| Menu with prices (new, Text: `menu-board`) | `eyebrow`, heading, text, `columns` 1–3, `framed`, `show_key`, `all_label`, `note`; blocks `dish` ×90 (name, text, price, `diet` none/veg/nonveg/egg/vegan, `part`, `menus` comma-separated, label, picture) | dishes under their part, the price after a dotted line, the veg or non-veg mark; when dishes name two or more menus (Lunch, Dinner) buttons show one at a time (`data-sf-menu`); without script all dishes show |
| Dates and timeline (new, Text: `dates-list`) | heading, text, `layout` `lines` or `journey`, link; blocks `entry` ×30 (date in words, title, text, label, picture, link) | `lines`: the date beside the words (notices, past jobs). `journey`: large times along a line that fills on scroll (CSS scroll animation; a full line where it is not supported), pictures on alternating sides |
| Projects | layout `index` | large titles in a list; on computers the picture floats by the pointer (`data-sf-index`), on touch screens it sits under the title |
| Contact | `form_choices2`, `form_choice2_label` | a second list on the form (guests, class, budget), sent as `option` and stored in the lead under its label |

Tests: tests/Feature/CategorySectionsTest.php.

### Property list

`property-list` (Commerce): heading, text, `show_filters`, `columns` 2–3, `button_label` + `button_link`, `whatsapp`,
`empty_text`, `empty_label`; blocks `property` ×40 (picture, title, place, `deal` sale/rent, price in the owner's
words, beds, baths, size, label, `taken`, text, checklist, second picture).

- **Filters** live in the address (App\Site\Properties\PropertyFilter: `deal`, `beds`, `budget`, `q`, `sort`), so they
  work without script and a button can open a filtered list: `/?deal=rent#homes`. Amounts are read from the price
  ("₹1.35 crore", "₹42,000 a month"); a price without a number stays in every budget. Only useful choices are offered.
- **Buttons**: each card opens `button_link` with `?about=<title, place>`; without a page there is no button. `taken`
  hides a card's buttons. When nothing matches, `empty_label` leads to the same page.

### Buttons that tell a form what they are about

`RenderContext::hrefAbout($link, $about)` adds `?about=…` to links that stay on the site. Property cards do it on
their own; items of Features and Image with text have the field `about` ("Fill in on the form"). See LEADS.md.
In template demos, typed addresses of the template's own pages (`/contact?about=A%20visit#form`) open their demo page.

### A project's own page (/work/{slug})

`App\Site\Projects\ProjectLinks` reads the published sections: the breadcrumb and "See all" go to the fullest
Projects section (with its heading and cue words), and "Ask about this" opens the first Contact form, or the one that
lists this project as a choice, with `?about=<title>`. Without a form the button writes an email. Samples may carry a
`body` (up to 4,000 characters), and the demo opens sample pages at `?page=work/sample-3`.

Tests: tests/Feature/PropertyListTest.php.

## 6. Starter content (presets)

`resources/templates/{template-key}.json` = `{"theme": Theme (minus template_key), "pages":
[{"title","slug","kind","sections":[…]}]}` using `demo:` images. A new site is created from its
template's preset; old sites are converted (`php artisan sites:convert-to-pages`): their words,
pictures, accent, announcement and footer move into the preset structure, keeping the old
`presentation` row untouched for rollback.

## 7. Commands

- `php artisan sites:migrate {--site=}` runs pending tenant migrations on every active site
  (same steps as `ProvisionTenant`: set `search_path`, `migrate --path` base + category folder).
- `php artisan sites:convert-to-pages {--site=} {--force}`.

**Forms and Leads.** Contact (with `form` on), Sign-up and Stay enquiry (with `form` on, once a stay is
searched) send visitors' messages to `POST /forms/{page}/{section}`. The messages are kept under Leads
and emailed to the owner. Contact adds `form`, `form_phone`, `form_message`, `submit_label`,
`success_text` and `notify_email`. Sign-up has `eyebrow`, `heading`, `text`, `ask_name`, `submit_label`,
`note`, `success_text`, `notify_email`, `align` (centre or split), `background` and `anchor`. Stay
enquiry adds `form`, `success_text` and `notify_email`. The whole contract is in LEADS.md.

**Photography options** (tests/Feature/PhotoSectionsTest.php).
- **Gallery:**
  - Up to 30 pictures.
  - Layouts:
    - `justified`: rows that fill the width, each picture keeping its shape; `row_height` sets the height.
    - `strip`: several pictures side by side, with arrows; `columns` 2–6.
  - `full_width`: edge to edge.
  - `lightbox` (on by default): each picture links to its largest file. `[data-sf-lightbox]` opens it full screen, with arrows, swipe, ←/→, Esc and a focus trap. The lightbox is off in the editor.
  - `filters` and a per-picture `category`: category buttons (`[data-sf-gfilter]`); without script every picture shows.
- **Header:**
  - Layout `split`: the menu is cut in two around a centred logo on computers.
  - `floating`: a rounded bar; with `transparent` it sits over the first picture.
- **Slideshow:**
  - Each slide has a `subline`: a small line in spaced capitals under the heading.
  - `pager: numbers`: 01, 02 … down the side instead of dots.
- **Testimonials:**
  - Layouts:
    - `cards`.
    - `slider`: one large quote at a time over `image`, darkened by `overlay`; it fades, autoplays, has arrows and dots, and pauses on hover or focus. It uses the slideshow script.
    - `rating`: `score` with a star and `score_text`, optionally linked by `score_link`, beside the first quote.
    - `marquee`: a CSS loop of the cards; its copy is aria-hidden, and it stands still with reduced motion.
  - Each quote can have `stars` (0–5).
- **Picture with text:**
  - `signature`: handwritten words after the heading, in `signature_font` (Great Vibes or Dancing Script, loaded through `Renderer::useFont`).
  - `tagline`: a spaced line under the heading.
  - `initial`: one or two letters set very large beside the text.
- **Features:**
  - Layout `overlay`: the title and its `subtitle` over the picture (`overlay_position`: centre or top left); the text, checklist, price and button sit under the picture.
  - Layout `boxes`: an icon, the title on an accent-coloured bar, and a checklist.
  - Any item can have `points`: one checklist point per line.
- **Bento grid** (`bento`):
  - Up to 9 tiles.
  - Kinds: `text`, `number` (counts up with `[data-sf-count]`), `price` ("Starts from" pill and "Up to"), `picture`, `accent`.
  - Sizes: `small`, `wide`, `tall`, `large`.
- **Contact form:**
  - `form_choices`: one per line, at most 12, shown as a list under `form_choice_label`.
  - `form_date` with `form_date_label`.
  - `form_photo`: the visitor attaches a JPG, PNG or WebP.
  - The choice and the date go into the lead's `fields`. LEADS.md has the details.
- **Announcement:** `position: float` makes a rounded note at the bottom with a close button. The closing is remembered per message (`localStorage`, `[data-sf-note]`).
- **Site style** (stores):
  - `card_shape`: `rounded` or `arch` product pictures.
  - `featured_label`: a label such as "Top seller" on products marked featured; it takes the place of the sale badge.
