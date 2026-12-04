# Store depth contract (VARNAkosh-level shops) — read fully before building any part

Goal: a merchant can build a store as complete as VARNAkosh (`C:\xampp\htdocs\ecom-project`) from
a Studio template: a category tree with a mega menu (Vastra > Sarees > Chanderi), collections,
products with a picture gallery, MRP and discount, colour/size variants each with their own stock,
SKU and picture, a "Product details" table, filters and sorting on category pages, search, related
products, and cart/checkout/orders that know the exact variant bought.

Read also: `design/notes/BUILDER.md` (pages, sections, editor), `design/notes/IMPLEMENT.md`
(conventions, PostgreSQL tests, HTTP login), `design/notes/BRIEF.md` (design rules).

## 1. Data (already migrated, `database/migrations/tenant/Ecommerce/2026_12_05_00000{1..4}`)

| Table | Key columns |
|---|---|
| `site_categories` | parent_id (self, restrict delete), name ≤120, slug (unique among siblings), tagline ≤160, description, image_media_id, banner_media_id, show_in_menu, featured, visible, depth 0–3, sort_order, seo_title/description |
| `site_category_product` | category_id, product_id, is_primary (one per product), sort_order |
| `site_collections` | name, slug (unique), description, image_media_id, status draft/published, sort_order, seo |
| `site_collection_product` | collection_id, product_id, sort_order (owner's order) |
| `site_products` (+ new) | short_description ≤300, compare_at_minor (MRP, > price), tags jsonb list, details jsonb `[{label, value}]`, featured, seo_title/description |
| `site_product_images` | product_id, media_id → `site_media`, alt, sort_order (first = main picture) |
| `site_product_options` | product_id, name ≤40 (Colour, Size), position, values jsonb `[{label ≤40, swatch?: "#rrggbb"}]` (≤3 options, ≤30 values) |
| `site_product_variants` | product_id, sku ≤64 unique nullable, title ("Indigo / M", "Default"), option_values jsonb `{"Colour":"Indigo","Size":"M"}` (`{}` for Default), price_minor nullable (override), compare_at_minor nullable, stock_quantity ≥0, is_active, media_id, position (≤100 per product) |
| `cart_items` (+) | variant_id (unique per cart) |
| `order_items` (+) | variant_id (nullable on delete), variant_title, sku (snapshots) |

Models: `App\Models\SiteProduct` (relations images, options, variants, categories, collections),
`App\Models\Tenant\{SiteCategory, SiteCollection, SiteProductImage, SiteProductOption, SiteProductVariant}`.

**Invariants (every writer keeps them):** every product has ≥1 variant; a product without options
has exactly one variant titled "Default" with `{}` option values; a product with options has one
variant per combination the owner keeps (missing combinations = not sold); `site_products.stock_quantity`
= sum of stock of its active variants (update it in the same transaction whenever variant stock
changes); variant price = `price_minor ?? product.price_minor`; money is integer paise, shown with
`App\Support\Money::format()`; `App\Support\Stock` gives labels (low ≤ 5).

Further schema changes go in NEW migration files: catalogue admin `2026_12_05_1xxxxx_*`,
storefront `2026_12_05_2xxxxx_*`, commerce flow `2026_12_05_3xxxxx_*`, then `php artisan sites:migrate`.

## 2. Storefront addresses (tenant host)

| Path | Page |
|---|---|
| `/shop` | All products (filters, sort, load more) |
| `/shop/{slug}/{slug?}/{slug?}/{slug?}` | Category by full path; includes products of its descendants |
| `/collections/{slug}` | Published collection in the owner's order |
| `/search?q=` | Products matching name, short description, tags, category names, option values, SKU |
| `/products/{slug}?variant={id}` | Product page; `variant` preselects |

Listing query params: `sort` (`featured|newest|price_low|price_high|name`), `min`/`max` price in
rupees, `in_stock=1`, option filters `o[Colour][]=Indigo&o[Size][]=M`, `page` (24 per page, "Load
more" link + normal pagination fallback). Filters shown are built from the option values present
among the listed products, with counts; applied filters as removable chips; phone: filter drawer +
sort sheet. `shop` joins the reserved page slugs.

## 3. Links and pickers

`Field::link` / menu links gain kinds `category` (id), `collection` (id), `product` (id) next to
`page` and `url`; `RenderContext::href()` resolves them (maps loaded by
`SiteRenderContextFactory`). New field types: `category` (one id), `categories` (list ≤12),
`collection` (one id). Header menu items that link to a category with children open a **mega
menu** (children columns + the category picture) on desktop and an accordion in the phone drawer.

## 4. Cart / checkout

`POST /cart/add` takes `product_id`, `variant_id` (required when the product has options; the
Default variant otherwise), `quantity`. Stock is checked and decremented per variant (row locks in
variant id order), product totals kept in step; order lines store `variant_id`, `variant_title`,
`sku`; cancelling an order restocks the variants. Cart and order screens show the variant title and
the variant's picture (falls back to the product's main picture).

## 5. Ownership (parallel helpers — do not edit another helper's files; report needs instead)

- **Catalogue admin**: admin routes/controllers/requests/services for categories, collections and
  products (`SiteProductRepository`/`SiteProductService`, new category/collection repositories and
  services), admin views (`resources/views/sites/products*.blade.php`, new `sites/categories*`,
  `sites/collections*`), its CSS partial `parts/catalogue.css`, admin sidebar entries in
  `layouts/admin.blade.php` (Categories, Collections under Store), `DevDemoSitesSeeder` (a
  VARNAkosh-like demo catalogue), designs `design/pages/catalogue-*.html`, the
  `TenantProvisioningTest` migration counts.
- **Storefront**: `routes/tenant.php`, `PublicSiteController` (product/listing/search),
  new `App\Site\Catalogue\*` query classes (public reads; do not edit `SiteProductRepository`), views
  `sites/product-detail.blade.php`, new `sites/listing.blade.php`, `sites/search.blade.php`, section
  types/views for category tiles, product tabs, collection row and the featured-products sources,
  `Field`/`SectionValidator`/`RenderContext`/`SiteRenderContextFactory`/`ThemeValidator` link kinds and
  field types, the header mega menu in `sites/sections/header.blade.php` + `layouts/storefront.blade.php`,
  `parts/sf-catalogue.css`, the editor's link/field pickers in `resources/js/editor.js` +
  `resources/views/editor/partials/*`, designs `design/pages/store-listing*.html` etc.
- **Commerce flow**: `CartService`, `CheckoutService`, cart/checkout/order controllers and requests,
  `StorefrontOrderRepository`, `StoreOrderRepository`/`StoreOrderService` (restock), `Order*` models,
  `App\Support\Stock`/`CartLine`, views `storefront/cart/*`, `storefront/checkout/*`,
  `storefront/orders/*`, `admin/orders/*`, their tests.
