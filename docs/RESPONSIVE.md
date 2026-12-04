# Studio — Responsive specification

How every screen of the platform, the site admin, the platform console and the four site templates
adapts from a 360 px phone to a 1440 px+ desktop. The designs in `design/pages/` are drawn to these
rules and rendered at 1440 px and 390 px in `design/screenshots/`; the Blade views implement them
with the same stylesheets (`resources/css/platform.css`, `resources/css/storefront.css`).

## Breakpoints

Phone first: base rules are the phone layout, `min-width` queries add the larger layouts.

| Name | From | Devices |
|---|---|---|
| phone | 0 | Phones, 360–749 px |
| tablet | 750 px | Large phones in landscape, tablets |
| desktop | 990 px | Small laptops, tablets in landscape |
| wide | 1200 px | Laptops and desktops |
| full | 1400 px | Large desktops |

## Global rules

- **No sideways scrolling** at any width from 360 px. Flex and grid children get `min-width: 0`;
  long values (addresses, e-mails, order numbers) wrap with `overflow-wrap: anywhere`.
- **Side margin**: `clamp(16px, 4vw, 40px)` everywhere. Content width: public site 1440 px,
  admin sheet content 1240 px (forms and settings 1040 px), storefront per template (1180–1440 px).
- **Touch**: every control is at least 44 px tall; nothing depends on hover alone.
- **Type** scales with `clamp()`: landing hero 36 → 128 px, section headings 40 → 104 px, admin page
  title fixed at 24 px, body 15–19 px.
- **Sticky bars** (editor save bar, phone buy bar) add `env(safe-area-inset-bottom)`.
- **Motion** is feedback only in the admin; on the landing page sections rise in once. Everything
  honours `prefers-reduced-motion`.
- **Images** carry width and height to avoid layout shift and lazy-load below the first screen.

## Public site, sign-in and onboarding

| | Phone | Tablet | Desktop |
|---|---|---|---|
| Header | Wordmark, primary action, menu button opening a left drawer (Esc closes, focus returns) | Same | Wordmark, five links, Log in, primary action |
| Landing hero | Two-line sentence at 8 vw, address slot keeps one line | | Sentence up to 128 px; site preview starts on the first screen |
| How it works | Stages stack as full-width blocks | | One bar, segments sized by how long each stage takes |
| Kinds, templates | One column | Two columns | Kinds side by side; templates four across from 1200 px |
| FAQ | Question then answer | | Question in columns 1–6, answer in 8–12, all open |
| Sign-in pages | Form only, full width | | Form sheet left, product preview right |
| New site wizard | One column; template cards stack | Template cards two across | Same, 1040 px column |

## Site admin and platform console (framed sheet)

| | Phone (< 990) | Desktop (≥ 990) |
|---|---|---|
| Frame | Sheet is the screen; 56 px top bar with menu button, page title, account | 236 px sidebar and 48 px top bar on the tinted frame; white sheet inset 8 px, 16 px corners |
| Sidebar | Off-canvas drawer from the left, scrim, Esc closes | Always visible; site switcher at the top in site context |
| Page head | Title, one line of context, actions wrap below | Actions right-aligned with the title |
| Lists | Tables become labelled rows (`.table--stack`) or scroll inside their wrapper | Full table, numbers right-aligned in tabular figures |
| Account home | Site rows stack picture, text, actions; rail moves below | From 1200 px a 360 px right rail |
| Settings | Label above its panel | Label column 340 px beside the panel |
| Design editor | Controls, then the live preview; sticky save bar | From 1200 px controls (380 px) beside a sticky live preview with a desktop/phone switch |
| Console | Navy environment strip above the top bar | Strip spans the frame; stone-tinted frame |

## Site templates (storefronts and websites)

| | Phone | Tablet | Desktop |
|---|---|---|---|
| Header | Menu, centred brand, search / account / cart (store) or contact (website) | Same | Brand, links, tools in one row; centred variant puts the brand in the middle |
| Hero | Text then picture (Editorial: picture first) | | Text and picture side by side (Creative: type first at full width) |
| Product grid | 2 columns | 3 columns | 4 columns (Editorial 3); horizontal layout lists 1 → 2 columns; featured layout spans the first card 2×2 from 990 px |
| Product page | Picture, then buy box; sticky buy bar at the bottom | | Picture 7/12, buy box 5/12 and sticky |
| Cart, checkout | Lines then summary | | Lines beside a 380 px sticky summary |
| Account | Section links scroll sideways above the content | | 220 px side navigation |
| Project grid | 1 column | 2 columns | Creative: every third project full width |

## Checking a screen

Render the design or the live page at 1440, 768 and 390 px (`design/tools/snapshot.mjs` for the
designs) and confirm: nothing scrolls sideways, every control is reachable and at least 44 px,
navigation folds into the drawer below 990 px, tables stay readable, and sticky bars cover nothing.
