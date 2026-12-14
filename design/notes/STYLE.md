# Design controls (Elementor-style) — read fully before building any part

Goal: an owner styles every section like in Elementor: background (colour, gradient, picture
with overlay), text and heading colours, fonts, sizes, weight, alignment, spacing, width, corner
radius and per-device visibility; sets site-wide colours and fonts; and formats rich text with a
full toolbar (underline, strike, colour, highlight, size, alignment, quote, clear). The house
rules (no gradients etc.) apply to Studio's own screens, not to what owners choose for their sites.

Read also: `design/notes/BUILDER.md` (sections, editor), `design/notes/BRIEF.md`, `IMPLEMENT.md`.

## 1. Section style document

Every page section and the global `announcement` and `footer` sections may carry `style` next to
`settings` (`{id, type, hidden, settings, blocks, style}`). Every key is optional; the server drops
defaults, so an unstyled section has no `style` key (or `[]`).

```json
"style": {
  "background": {
    "type": "none | color | gradient | image",
    "color": "#rrggbb",
    "gradient": {"from": "#rrggbb", "to": "#rrggbb", "angle": 0-360, "kind": "linear | radial"},
    "image": 123 | "demo:name" | "asset:name",
    "size": "cover | contain", "position": "center | top | bottom | left | right", "fixed": false,
    "overlay": {"color": "#rrggbb", "opacity": 0-90}
  },
  "text": {"color": "auto | #rrggbb", "heading": "#rrggbb", "accent": "#rrggbb", "align": "left | center | right"},
  "type": {"heading_font": "<font key>", "heading_size": 16-120, "heading_weight": 300-900 (step 100),
           "heading_case": "upper | none", "heading_spacing": -5..20 (hundredths of an em),
           "body_font": "<font key>", "body_size": 12-24, "line_height": 110-200 (percent)},
  "spacing": {"top": 0-240, "bottom": 0-240, "width": "narrow | wide | full", "radius": 0-32},
  "visibility": {"phone": false, "tablet": false, "desktop": false}
}
```

Missing key = template default. `visibility` lists only the devices the section is HIDDEN on
(`false` = hidden). The header global accepts only `text` and `type` and a background `color`
(it is sticky; no wrapper box). Validation errors come back by path, e.g.
`sections.2.style.background.color`. Fonts come from the catalogue (§3).

## 2. How a style renders (server `App\Site\Sections\SectionStyle::attributes()`; the editor's
JS port `resources/js/section-style.js` must produce the SAME classes and variables)

The renderer wraps the section's HTML: `<div class="sf-sx {classes}" style="{vars}">…</div>`.
In the editor every section is wrapped (even unstyled) so the frame can restyle it live; on the
live site only styled sections are. The header uses `class="sf-sx sf-sx--contents"`
(`display: contents`).

| Style | Classes | Variables |
|---|---|---|
| background color | `sf-sx--bg` | `--sx-bg:#hex; --canvas:#hex` |
| background gradient | `sf-sx--bg` | `--sx-bg:linear-gradient(<angle>deg, from, to)` or `radial-gradient(circle at center, from, to)`; `--canvas:<from>` |
| background image | `sf-sx--bg sf-sx--img` (+ `sf-sx--fixed`) | `--sx-bg:url("<url>"); --sx-bg-size:<cover/contain>; --sx-bg-pos:<position>; --sx-overlay:rgba(r,g,b,a)` (a = opacity/100; `rgba(0,0,0,0)` without overlay); `--canvas:<overlay color>` when opacity ≥ 40 |
| text color #hex | `sf-sx--ink` | `--ink:#hex` |
| text color auto (or unset) with a background | `sf-sx--ink` only when the effective ground is dark | `--ink:#ffffff` |
| heading color | `sf-sx--hc` | `--sx-heading:#hex` |
| accent | — | `--accent:#hex; --accent-ink:#ffffff` (or `#111111` when white has contrast < 4.5) |
| align | `sf-sx--align-<left/center/right>` | — |
| heading font | — | `--font-display:<stack>` |
| body font | — | `--font-text:<stack>` |
| heading size | `sf-sx--hs` | `--sx-h:<n>px` |
| heading weight | — | `--display-weight:<n>` |
| heading case | — | `--display-case:uppercase` or `none` |
| heading spacing | — | `--display-track:<n/100>em` |
| body size | `sf-sx--bs` | `--sx-b:<n>px` |
| line height | `sf-sx--lh` | `--sx-lh:<n/100>` |
| spacing top / bottom | `sf-sx--pt` / `sf-sx--pb` | `--sx-pt:<n>px` / `--sx-pb:<n>px` |
| width | `sf-sx--w-<narrow/wide/full>` | — |
| radius | — | `--radius:<n>px` |
| hidden on a device | `sf-sx--hide-<phone/tablet/desktop>` | — |

"Effective ground is dark": the colour (or gradient `from`, or overlay colour when opacity ≥ 40;
an image with overlay < 40 counts as dark) has relative luminance < 0.4. Classes and variables are
emitted in the order of the table. Image URLs are the media's main URL (demo art and template
assets resolve like image fields).

## 3. Fonts

`App\Site\Fonts::CATALOG`: key => name, CSS stack, Google family query, category (sans, serif,
display, script, devanagari). The editor state carries `fonts: [{key, name, category, stack, url}]`
(`url` = a Google Fonts css2 URL for that one family, for live preview). Pages load one combined
URL for the fonts they use (`Fonts::url($keys)`).

## 4. Site style (Theme → "Site style")

The theme document gains `style`: `{"palette": {"canvas","ink","accent","surface"} (all four or
none), "heading_font", "body_font", "base_size": 14-20, "radius": 0-24, "button": "default | pill | square"}`.
Applied on `<body>` as variables (palette overrides the template's colours and the accent token;
`--font-display`, `--font-text`, `--radius`; base size via `--sx-base`; button via class
`sf-btn-pill` / `sf-btn-square` on body). The editor warns (does not block) when text/background
contrast is below 4.5.

`"motion": "fade-up | fade | zoom"` (absent = off; editor "Animation on scroll") adds
`sf-motion--<value>` to body. `resources/js/storefront.js` then gives each section's heading and
content, and a grid's cards with a stagger, the class `sf-reveal` and adds `is-in` as they enter the
screen (`resources/css/parts/sf-style.css`). It does nothing in the editor (`is-editing`), without
script, or when the visitor prefers reduced motion.

Product cards (online stores; editor "Badge on products on sale" and "Add to cart on product cards"):
`"card_badge": "sale | off | hot"` puts "Sale", "34% off" or "Hot pick" in the picture's corner of
every card whose product has an MRP above its price (not when sold out). `"quick_add": true` adds the
body class `sf-quick-add` and an "Add to cart" button on each card (`sites/catalogue/card.blade.php`):
a product without options posts straight to `/cart/add`; one with options opens its page ("Choose
options"). On computers the button shows when the card is pointed at or focused and the card lifts;
in the editor, previews and the template gallery the button shows but goes nowhere.

Section headings (editor "Section headings"): `"heading_line": "before | split | sides"` adds the body
class `sf-heads--<value>`: a short line before each section heading, the heading with a line before it
and its text beside it on computers, or the heading centred between two lines.

## 5. Rich text

Allowed HTML grows to: p, br, strong, b, em, i, u, s, a[href|title], ul, ol, li, h2, h3, h4,
blockquote, span; `style` on span, p, h2–h4, li with only `color`, `background-color`,
`font-size` (px 10–96 or em 0.5–4), `text-align` (left/center/right/justify),
`text-decoration` (underline, line-through). Toolbar: Bold, Italic, Underline, Strike, Heading 2,
Heading 3, Quote, Bulleted, Numbered, Align left/center/right, Text colour, Highlight, Size
(Small 0.875em / Normal / Large 1.25em / Huge 1.75em), Link, Clear formatting.

## 6. Ownership

- **Backend (lead)**: `SectionStyle`, `Fonts`, `SectionValidator`/`ThemeValidator` (style keys),
  `SectionWalker` (style background image is an image value everywhere: media usage, releases,
  installs, previews), `Renderer` wrapping, `RichText` allowlist, storefront CSS
  `resources/css/parts/sf-style.css`, layout font links and body variables, editor state `fonts`,
  tests.
- **Editor (helper)**: designs `design/pages/editor--style*.html`, `editor--site-style.html`,
  `editor--text-toolbar.html` (+ PNGs, gallery); the right panel's **Content / Style** tabs and every
  style control (colour inputs with theme swatches and hex field, gradient preview, media picker for
  the background picture, sliders with "Default", font selects grouped by category, device
  visibility toggles, Reset style); the Site style panel; the extended rich text toolbar;
  `resources/js/section-style.js` (§2 port) and live preview through `editor-frame.js`
  (postMessage `{type: 'style', id, className, style, fontUrls}` → the frame replaces the wrapper's
  class and style and adds font `<link>`s); `resources/js/editor.js`, `editor-frame.js`,
  `resources/views/editor/**`, `resources/css/parts/editor.css`.
