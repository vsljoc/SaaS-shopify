# Starter template catalogue

The first release has four registry entries. Choose a category to see its two cards. Each card contains name, thumbnail, description, best fit, Preview and Choose template. The preview labels all sample material “Demo content”, offers desktop and mobile widths and explains which elements the owner can edit. Choosing a template records its key/version in the onboarding draft.

| Key · display name | Category · card description | Thumbnail brief and proposed local asset |
|---|---|---|
| ecommerce-modern-store · Modern Store | E-commerce · A compact catalogue for shops with a broad range and frequent new arrivals | Category tiles beneath product hero, modern-store.webp |
| ecommerce-editorial-boutique · Editorial Boutique | E-commerce · Image-led collections for a fashion or lifestyle brand | Asymmetric campaign spread, editorial-boutique.webp |
| dynamic-business-professional · Business Professional | Dynamic Website · A service-led company site with a direct enquiry path | Service grid and contact action, business-professional.webp |
| dynamic-creative-portfolio · Creative Portfolio | Dynamic Website · A project-led portfolio for studios and independent creatives | Large project cover and typographic title, creative-portfolio.webp |

## Proposed manifest and renderer contract

Each record supplies stable key, category, name, description, local thumbnail, preview reference, version (initial design version 1.0.0), status, default theme settings, ordered page defaults and supported block types. Publish the record to the selector only once its renderer and demo fixtures pass review. Store site overrides and selected version separately. Validate category, availability and entitlement when choosing and again on activation.

Rendering path for all four entries is registry lookup by key/version → load demo fixture, authorized draft or immutable published snapshot → merge validated site overrides over defaults → resolve allowed block types and schema versions → render escaped Blade components in layouts.storefront. Each block declares editable fields, defaults, size and nesting limits, validation and responsive behavior. Scope media, links and collection queries to the current site. Private previews require authorization and noindex. Unknown blocks have recoverable editor placeholders. Block publication on incompatible data, retain the last good snapshot, migrate a copy before upgrading and allow restoration as a new revision.

Shared supported blocks are header, footer, breadcrumbs, rich-text, image-text, CTA and testimonials. Additional allowed blocks and default order follow below. Header/footer settings include logo, navigation, alignment, spacing, social and legal links. Validate colors, URLs and media IDs. Tokens apply within the tenant theme root.

### Modern Store

- **Defaults:** white canvas, #182623 ink, #075B50 action with white text, system sans, 6px radius, 1200px container, 24px section gaps, square catalogue images.
- **Homepage order:** announcement → header with category navigation, search, account and cart → hero → category-tiles → featured product-grid → promotion-banner → best-seller product-grid → delivery/payment trust-strip → testimonials → newsletter → footer.
- **Product detail:** breadcrumbs → product-details with gallery, variant, quantity, live stock and store-currency prices → related-products. Recheck availability and price at cart entry and checkout. Sold-out choices carry text and a disabled purchase action.
- **Narrow view:** two-up product grid when labels fit, then one column. Gallery precedes purchase controls. Keep search and cart reachable.

### Editorial Boutique

- **Defaults:** #FAF6F1 canvas, #302423 ink, #623044 action with white text, Georgia display/system sans body, 2px radius, 1360px container, 48px gaps, portrait 4:5 imagery.
- **Homepage order:** header → split-hero → campaign-story → curated collection-cards → editorial product-grid → image-text brand story → campaign-banner → footer. Products link directly from collection spreads.
- **Product detail:** gallery-led product-details, materials/fit rich-text, variant and availability controls, related-products. Use a mobile sticky purchase CTA only when it clears content and points to variant selection if required.
- **Narrow view:** campaign image precedes headline, collections become a single reading column, captions stay attached to images.

### Business Professional

- **Defaults:** #FFFFFF canvas, #182B3B ink, #194C71 action with white text, system sans, 8px radius, 1120px container, 32px gaps, 3:2 service images.
- **Homepage order:** header with contact CTA → value-statement hero → trust-strip → service-cards → company image-text → process-steps → case-study → testimonials → FAQ → contact-form with business details → footer.
- **Service detail:** breadcrumbs, service description, process and enquiry CTA. Carry selected service into a validated form. Preserve safe fields on errors and show a receipt on persistence.
- **Narrow view:** stack service cards and process steps, expose contact details beside the form in reading order, use keyboard-operable FAQ disclosure.

### Creative Portfolio

- **Defaults:** #F8F5ED canvas, #25221F ink, #493E77 action with white text, Georgia display/system sans body, square corners, 1440px container, 56px gaps, mixed cover ratios with intrinsic dimensions.
- **Homepage order:** header → typographic project-hero → selected project-grid → approach image-text → capability-list → featured case-study → client-logo-strip/testimonials → team → enquiry CTA → editorial footer with social links.
- **Project detail:** project title and role, gallery, narrative, results supplied by the owner, next project and contact-form. Optional blog-list links to published posts.
- **Narrow view:** preserve project sequence in one column. Title and links remain visible without hover. Provide alt text and captions independent of the crop.

## Review mapping

Prototype 08 represents both store keys and B11.1–16. Prototype 09 represents both website keys and B12.1–11. Prototype 05 uses the same category/key pairs in B3.8–10. Check identical block order for a given fixture across preview widths and published rendering. Verify tenant overrides survive a draft save, a template preview leaves the live snapshot intact, and unavailable blocks offer a recovery path.
