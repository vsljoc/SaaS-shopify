# Graph Report - SaaS-shopify-main  (2026-12-14)

## Corpus Check
- Large corpus: 1312 files · ~538,198 words. Semantic extraction will be expensive (many Claude tokens). Consider running on a subfolder.

## Summary
- 3826 nodes · 9032 edges · 302 communities (118 shown, 184 thin omitted)
- Extraction: 91% EXTRACTED · 9% INFERRED · 0% AMBIGUOUS · INFERRED: 776 edges (avg confidence: 0.86)
- Token cost: 972,683 input · 0 output

## Community Hubs (Navigation)
- Editor JS Core
- Onboarding & Provisioning Design
- Storefront Checkout & Listing Design
- Eloquent Models
- Billing Entitlements & Subscriptions
- Site Page Service & Rendering
- Auth & Site Content Controllers
- Store Shipping Settings
- Page & Theme Repositories
- Template Release Service
- Section Types & Renderer
- Design Account Generator
- Storefront Product & Account Design
- Storefront Auth & Orders Controllers
- Category & Product Repositories
- Editor Section Styling JS
- Cart & Checkout Controllers
- Storefront Catalogue Listing
- Design Editor Generator
- Category Tree & Store Catalogue
- Presentation & Section Validation
- Site Media & Image Processing
- Editor JS Panels
- Public Site Controller
- Payment Gateways (Stripe/Razorpay)
- Template Demo Content
- Collections & Store Settings
- Product Page & Search Sections
- Site Page Service Internals
- Cart Lines & Checkout Service
- Product Listing Links
- Site Projects
- Category & Collection Services
- Preset Installer & Section Walker
- Workspace Invitations
- Site Product Repository
- Admin Auth & Shell
- Store Payment Settings
- Console Commands
- Template Registry & Editor Service
- Editor JS Library
- Variant Stock
- Account & Payment Controllers
- Tenancy & App Providers
- Site Conversion & Presets
- Product Card & Site Content
- Site Media Repository
- Section Views & Store Menu
- Site Presets & Page Slugs
- Template Release Media Copy
- Design Snapshot Tool
- Storefront Customers
- Section Style, Fonts & Contrast
- Design Auth Generator
- Template Packs
- Store Order Payments
- Design Payments Generator
- Editor & Webhook Controllers
- Storefront Orders
- Product Reviews
- Product & Media Editor Glue
- Editor JS Media
- Category Admin Requests
- Admin Orders & Payments Design
- Site Product Service
- Template Assets & Preview
- Cart Stock & Line Pictures
- Store Design Notes
- Editor JS Menus
- Account & Team Requests
- Store Orders & Site Overview
- Payments Design Notes
- Editor JS Pages
- Editor Page Requests
- Editor Frame & Checkout JS
- Platform Settings Requests
- Platform Template Admin
- Admin Store Orders
- Mail Notifications
- Tenant Migrations
- Billing Plans
- PhonePe Gateway
- Platform Template Design
- Editor JS Publish
- Checkout Intents & Price Verify
- Catalogue Requests
- Payment & Cart Requests
- Testimonials & Hero Sections
- Design README & Invitations
- Editor Design Pages
- Design Build & Style Generator
- Editor JS Style
- Platform Webhooks
- Customer Account Controller
- Rupees Money Requests
- Form Requests (Projects/Addresses)
- Customer Addresses
- Gateway Shared Helpers
- Provider Prices
- Countdown Section
- Design Brief & Style Notes
- Builder Design Notes
- Product & Project Form Design
- Address Save Flow
- Home & Login Design
- Variant Planner
- Slideshow Section
- Rich Text Section
- Templates Design Notes
- Create Site Design
- Editor Style Design Pages
- Video Section
- Template Picker Design
- Couriers & Shipping Orders
- Category Tiles Section
- Featured Project Section
- Showcase Section
- Product Form State
- Plans Design
- Product Form View
- Place Order Request
- Legacy Render Context
- Collection Row Section
- FAQ Section
- Features Section
- Gallery Section
- Logo Strip Section
- Projects Section
- Promo Banners Section
- Proof Section
- Team Section
- Order Labels
- Search & Template Preview Design
- Team Design
- Index Views
- Collection Requests
- Mock Payment Gateway
- Product Search
- Contact Section
- Image Banner Section
- Image With Text Section
- Product Tabs Section
- Rich Text Fields
- Account Design Notes
- Design Overview Notes
- New Template & Plan Errors
- Billing Plan Request
- Add To Cart Request
- Customer Register Request
- Submit Review Request
- Store Template Request
- Order Status Update
- Footer Section
- Editor Publish Design
- Error Pages Design
- Provisioning Result Design
- Show Views
- Customer Login Request
- Update Profile Request
- Verify Email Design
- Editor Panel View
- Admin Layout
- Editor JS Helpers
- Category Form View
- Collection Form View
- editor--phone (small)
- store-404--unavailable (small)
- index (small)
- register (small)
- product-detail (small)
- search (small)
- features (small)
- gallery (small)
- settings (small)
- 429 (small)
- team (small)
- editor--text-toolbar (small)
- overflow (small)
- wizard (small)
- login (small)
- verify-email (small)
- accept-invitation (small)
- menu-item (small)
- results (small)
- listing (small)
- category-tiles (small)
- footer (small)
- projects (small)
- address-form (small)
- addresses (small)
- account (small)
- index (small) 2
- shipping (small)
- inspect-all (small)
- home (small)
- payment-settings (small)
- shipping-settings (small)
- field (small)
- mail-fragment (small)
- create (small)
- index (small) 3
- dashboard (small)
- settings (small) 2
- field (small) 2
- style (small)
- 403 (small)
- 404 (small)
- 419 (small)
- 500 (small)
- 503 (small)
- too-many (small)
- auth (small)
- public (small)
- shipping (small) 2
- create (small) 2
- index (small) 4
- show (small)
- categories (small)
- collections (small)
- page (small)
- products (small)
- option (small)
- project-detail (small)
- project-form (small)
- projects (small) 2
- collection-row (small)
- contact (small)
- countdown (small)
- featured-products (small)
- header (small)
- image-banner (small)
- image-with-text (small)
- header-nav (small)
- social-icon (small)
- product-tabs (small)
- promo-banners (small)
- showcase (small)
- slideshow (small)
- team (small) 2
- video (small)
- forgot-password (small)
- login (small) 2
- register (small) 2
- reset-password (small)
- index (small) 5
- index (small) 6
- 404 (small) 2
- confirmation (small)
- pay (small)
- show (small) 2

## God Nodes (most connected - your core abstractions)
1. `Tenant` - 266 edges
2. `User` - 149 edges
3. `RenderContext` - 81 edges
4. `SectionType` - 76 edges
5. `Order` - 73 edges
6. `Field` - 73 edges
7. `SiteProduct` - 59 edges
8. `SitePageRepository` - 46 edges
9. `SiteThemeRepository` - 44 edges
10. `TemplateRegistry` - 43 edges

## Surprising Connections (you probably didn't know these)
- `open()` --indirect_call--> `state()`  [INFERRED]
  resources/js/catalogue.js → design/tools/generators/gen-account.mjs
- `Checkout 'Deliver to' saved address picker` --calls--> `App\Services\Checkout\Quote (cart price)`  [INFERRED]
  design/notes/ACCOUNT.md → design/notes/PAYMENTS.md
- `Live address hero (business name to subdomain preview)` --semantically_similar_to--> `Site subdomain address (*.studiosites.in)`  [INFERRED] [semantically similar]
  design/pages/home.html → design/pages/create-site.html
- `Template workspace provisioning states (setting up, setup failed)` --semantically_similar_to--> `Site provisioning steps (reserve address, create database schema, add store tables, connect address, ready to design)`  [INFERRED] [semantically similar]
  design/pages/platform-template--blocked.html → design/pages/provisioning--failed.html
- `Case study article with contact aside` --semantically_similar_to--> `Creative project detail (Monsoon Display)`  [INFERRED] [semantically similar]
  design/pages/site-business-project.html → design/pages/site-project-detail.html

## Import Cycles
- None detected.

## Hyperedges (group relationships)
- **Online payment gateways and checkout payment flow** — design_notes_payments_razorpay_gateway, design_notes_payments_stripe_gateway, design_notes_payments_phonepe_gateway, design_notes_payments_payment_webhooks, design_notes_payments_order_payments, design_notes_payments_pay_page [EXTRACTED 1.00]
- **Four storefront template styles** — design_readme_modern_store_template, design_readme_editorial_boutique_template, design_readme_business_professional_template, design_readme_creative_portfolio_template, design_notes_templates_template_styles [INFERRED 0.95]
- **Catalogue admin screens (categories, collections, products)** — design_pages_catalogue_categories_page, design_pages_catalogue_category_form__new_page, design_pages_catalogue_category_form_page, design_pages_catalogue_collections_page, design_pages_catalogue_collection_form_page, design_pages_catalogue_products_page, design_pages_catalogue_product_form__new_page, design_pages_catalogue_product_form_page [INFERRED 0.95]
- **Draft, save, publish and restore lifecycle** — design_pages_editor_save_state, design_pages_editor_draft_publish_model, design_pages_editor__publish_publish_dialog, design_pages_editor__publish_published_versions [INFERRED 0.85]
- **Section and site styling controls** — design_pages_editor__style_section_style_tab, design_pages_editor__style_gradient_gradient_background, design_pages_editor__style_background_picture_overlay, design_pages_editor__site_style_site_style_panel, design_pages_editor_accent_presets [INFERRED 0.85]
- **Four starter templates** — design_pages_create_site_ecommerce_modern_store, design_pages_create_site_ecommerce_editorial_boutique, design_pages_create_site__website_dynamic_business_professional, design_pages_create_site__website_dynamic_creative_portfolio [EXTRACTED 1.00]
- **Order fulfilment flow across orders list, detail and payments** — design_pages_orders_waiting_on_you_queue, design_pages_order_detail_order_status_workflow, design_pages_order_detail_admin_orders_update_status, design_pages_order_detail_cancel_order, design_pages_order_detail_customer_status_note, design_pages_payment_settings_simulated_test_gateway, design_pages_payment_settings_cash_on_delivery [INFERRED 0.85]
- **Template lifecycle: create, workspace, release, gallery** — design_pages_platform_template_new_platform_templates_store, design_pages_platform_template__blocked_template_workspace_provisioning, design_pages_platform_template__blocked_platform_templates_workspace, design_pages_platform_template_platform_templates_release, design_pages_platform_template_template_release, design_pages_platform_template_template_gallery_visibility, design_pages_platform_template__builtin_builtin_template [INFERRED 0.85]
- **Plan versioning model (version, minor-unit prices, feature catalogue)** — design_pages_plan_create_plan_version, design_pages_plan_create_minor_unit_pricing, design_pages_plan_create_feature_catalogue, design_pages_plans_versioned_plans_list, design_pages_plan_create_platform_plans_store [INFERRED 0.85]
- **Design editor control sections** — design_pages_site_design_template_switcher, design_pages_site_design_accent_colour_tokens, design_pages_site_design_hero_focal_point, design_pages_site_design_block_order_list, design_pages_site_design_card_layout_options, design_pages_site_design_draft_preview_canvas [EXTRACTED 1.00]
- **Storefront customer account area** — design_pages_store_account, design_pages_store_account_addresses, design_pages_store_account_address_form, design_pages_store_account_settings, design_pages_store_account_account_nav [EXTRACTED 1.00]
- **Register, provision, first design flow** — design_pages_register, design_pages_provisioning, design_pages_site_design__first, design_pages_provisioning_onboarding_wizard [INFERRED 0.85]
- **Checkout to payment to confirmation flow** — design_pages_store_checkout__quote_page, design_pages_store_pay_page, design_pages_store_pay__failed_page, design_pages_store_confirmation_page, design_pages_store_pay_razorpay_checkout_modal [EXTRACTED 1.00]
- **Storefront payment methods** — payment_method_cod, payment_method_razorpay, payment_method_stripe, payment_method_phonepe, design_pages_store_checkout_mock_gateway [EXTRACTED 1.00]
- **Catalogue browsing UI (filters, sort, load more, mega menu)** — design_pages_store_listing_filter_panel, design_pages_store_listing_sort_sheet, design_pages_store_listing_load_more, design_pages_store_listing__phone_filter_sort_dock, storefront_mega_menu, storefront_catalogue_js_script [INFERRED 0.85]
- **Storefront cart-to-confirmation checkout flow** — design_tools_generators_sf_commerce_bodies_store_cart_body, design_tools_generators_sf_commerce_bodies_store_login_body, design_tools_generators_sf_commerce_bodies_store_checkout_body, design_tools_generators_sf_commerce_bodies_store_confirmation_body, design_tools_generators_sf_commerce_bodies_store_order_detail_body [EXTRACTED 1.00]
- **Customer account area (overview, orders, order detail)** — design_tools_generators_sf_commerce_bodies_store_account_body, design_tools_generators_sf_commerce_bodies_store_orders_body, design_tools_generators_sf_commerce_bodies_store_order_detail_body, design_tools_generators_sf_commerce_bodies_store_order_detail__shipped_body [EXTRACTED 1.00]
- **Team roles and access control (owner/admin/staff)** — design_pages_team_page, design_pages_team__not_owner_page, design_pages_team_roles_table, design_pages_team_invite_form, design_pages_team__not_owner_locked_notice [INFERRED 0.85]

## Communities (302 total, 184 thin omitted)

### Community 0 - "Editor JS Core"
Cohesion: 0.02
Nodes (36): accentName(), addTitleInput(), ago(), ART, blockSub(), CATALOGUE_KINDS, categoryLabel(), collectionName() (+28 more)

### Community 1 - "Onboarding & Provisioning Design"
Cohesion: 0.06
Nodes (70): Provisioning page (Setting up Hari Tea), Hari Tea (store being provisioned), Onboarding wizard steps (account, email, name/template/address, design), Platform stylesheet/script (resources/css/platform.css, resources/js/platform.js), Register page (Create your account), Register page (validation errors state), Error summary with anchored field links, Where you are based (billing location) fieldset (+62 more)

### Community 2 - "Storefront Checkout & Listing Design"
Cohesion: 0.09
Nodes (70): Checkout page, validation errors state (Kora Ceramics), Checkout quote endpoint (GET ?state=&pincode=&method=), Cash on delivery handling fee (₹49), Free shipping threshold (order over ₹7,500), Checkout page with live shipping quote (Varnam Handlooms), Place button dynamic labels (COD / online / blocked), Checkout page with saved addresses picker (Varnam Handlooms), Saved addresses 'Deliver to' picker (data-fill) (+62 more)

### Community 3 - "Eloquent Models"
Cohesion: 0.04
Nodes (10): {closure#1}(), BillingPlanFeature, BillingPlanPrice, PlatformWebhookEvent, SiteTemplateVersion, OrderStatusHistory, SiteProductImage, SiteProductOption (+2 more)

### Community 4 - "Billing Entitlements & Subscriptions"
Cohesion: 0.06
Nodes (14): EntitlementDecision, FeatureCatalog, BillingSubscription, Workspace, BillingRepository, {closure#1}(), {closure#2}(), {closure#3}() (+6 more)

### Community 5 - "Site Page Service & Rendering"
Cohesion: 0.07
Nodes (18): RetireShopPage, SiteMediaRepository, {closure#1}(), SitePageRepository, SiteThemeRepository, {closure#1}(), {closure#1}(), {closure#2}() (+10 more)

### Community 6 - "Auth & Site Content Controllers"
Cohesion: 0.07
Nodes (8): AuthController, BillingPlanController, SiteCollectionController, SitePreviewController, SiteProjectController, StoreOrderController, ManageCatalogueRequest, {closure#1}()

### Community 7 - "Store Shipping Settings"
Cohesion: 0.06
Nodes (10): PlatformShippingController, StoreShippingController, {closure#5}(), UpdateShippingSettingsRequest, PlatformSettingsRepository, StoreSettingsRepository, StoreShippingService, IndianStates (+2 more)

### Community 8 - "Page & Theme Repositories"
Cohesion: 0.05
Nodes (20): {closure#1}(), SitePage, SiteRevision, {closure#10}(), {closure#12}(), {closure#13}(), {closure#16}(), {closure#17}() (+12 more)

### Community 9 - "Template Release Service"
Cohesion: 0.08
Nodes (11): SiteTemplate, SiteTemplateRepository, {closure#1}(), {closure#2}(), {closure#3}(), {closure#5}(), SiteTemplateService, {closure#2}() (+3 more)

### Community 10 - "Section Types & Renderer"
Cohesion: 0.07
Nodes (10): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), Renderer, {closure#1}(), {closure#3}(), SectionType (+2 more)

### Community 11 - "Design Account Generator"
Cohesion: 0.06
Nodes (40): accountPage(), ADDR, addressCard(), addresses, addressesEmpty, addressForm(), addressFormErrors, addressFormPage (+32 more)

### Community 12 - "Storefront Product & Account Design"
Cohesion: 0.06
Nodes (48): Add to cart form (POST /cart/add) with quantity stepper, Store product page (simple product, Kora Ceramics), Customer reviews section, Product page states: low stock cap, adding to cart pending, Thumbnail product gallery (cat-gallery--thumbs), Category mega menu and mobile accordion (cat-mega, cat-acc), Variant option picker (Glaze swatches, Size buttons, fallback select), Store product variants page (Sage serving bowl, Kora Ceramics) (+40 more)

### Community 13 - "Storefront Auth & Orders Controllers"
Cohesion: 0.08
Nodes (7): AuthController, OrderController, PasswordResetController, {closure#2}(), StorefrontContext, StorefrontOrderService, SafeRedirect

### Community 14 - "Category & Product Repositories"
Cohesion: 0.06
Nodes (12): SiteCategory, {closure#1}(), {closure#12}(), {closure#14}(), {closure#15}(), {closure#4}(), {closure#6}(), {closure#7}() (+4 more)

### Community 16 - "Editor Section Styling JS"
Cohesion: 0.08
Nodes (45): accentHex(), clampInt(), cleanSite(), cleanStyle(), fontInfo(), fontSample(), getPath(), gradCss() (+37 more)

### Community 17 - "Cart & Checkout Controllers"
Cohesion: 0.09
Nodes (8): CartController, CheckoutController, CartService, Quote, QuoteCalculator, CheckoutService, Money, StorefrontComposer

### Community 18 - "Storefront Catalogue Listing"
Cohesion: 0.08
Nodes (10): {closure#3}(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#2}(), {closure#3}(), {closure#4}() (+2 more)

### Community 19 - "Design Editor Generator"
Cohesion: 0.10
Nodes (40): ACCENTS, addPageDialog(), ART, bottomBar(), canvas(), count(), editor(), files (+32 more)

### Community 21 - "Presentation & Section Validation"
Cohesion: 0.10
Nodes (4): PresentationConverter, Registry, SectionValidator, ThemeValidator

### Community 22 - "Site Media & Image Processing"
Cohesion: 0.08
Nodes (8): SiteMediaController, ManageSiteRequest, UpdateMediaRequest, UploadMediaRequest, {closure#1}(), SiteMediaService, ImageProcessor, MediaImageProcessor

### Community 23 - "Editor JS Panels"
Cohesion: 0.12
Nodes (40): api(), ApiError, applyState(), ask(), cacheMedia(), commit(), deletePage(), duplicatePage() (+32 more)

### Community 24 - "Public Site Controller"
Cohesion: 0.12
Nodes (9): {closure#1}(), {closure#2}(), PublicSiteController, StorefrontCatalogueController, EnsureCentralDomain, ForceJsonResponse, InitializeActiveTenant, RoleMiddleware (+1 more)

### Community 25 - "Payment Gateways (Stripe/Razorpay)"
Cohesion: 0.11
Nodes (7): OrderPayment, GatewayException, GatewayResult, PaymentGateway, PaymentService, RazorpayGateway, StripeGateway

### Community 26 - "Template Demo Content"
Cohesion: 0.10
Nodes (5): StoreMenu, TopCategories, RenderContext, Header, TemplateDemo

### Community 27 - "Collections & Store Settings"
Cohesion: 0.08
Nodes (16): SiteCollection, {closure#5}(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#2}(), {closure#3}(), {closure#4}() (+8 more)

### Community 28 - "Product Page & Search Sections"
Cohesion: 0.07
Nodes (12): {closure#10}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), {closure#6}(), {closure#8}(), {closure#4}() (+4 more)

### Community 29 - "Site Page Service Internals"
Cohesion: 0.13
Nodes (3): Tenant, {closure#3}(), {closure#2}()

### Community 30 - "Cart Lines & Checkout Service"
Cohesion: 0.10
Nodes (9): CartItem, {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#2}(), {closure#3}() (+1 more)

### Community 31 - "Product Listing Links"
Cohesion: 0.12
Nodes (5): ListingLinks, ListingSource, {closure#1}(), {closure#8}(), ProductListing

### Community 32 - "Site Projects"
Cohesion: 0.12
Nodes (10): {closure#4}(), SiteProject, {closure#1}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+2 more)

### Community 33 - "Category & Collection Services"
Cohesion: 0.13
Nodes (7): User, TenantPolicy, {closure#4}(), {closure#5}(), {closure#6}(), SiteCategoryService, SiteCollectionService

### Community 34 - "Preset Installer & Section Walker"
Cohesion: 0.10
Nodes (7): {closure#1}(), {closure#2}(), {closure#3}(), Field, {closure#1}(), {closure#2}(), {closure#3}()

### Community 35 - "Workspace Invitations"
Cohesion: 0.10
Nodes (3): WorkspaceInvitation, WorkspaceInvitationRepository, WorkspaceInvitationService

### Community 37 - "Admin Auth & Shell"
Cohesion: 0.09
Nodes (6): AuthRequest, {closure#3}(), AuthInterface, AuthRepository, AuthService, AdminShellComposer

### Community 38 - "Store Payment Settings"
Cohesion: 0.13
Nodes (6): StorePaymentSettingsController, PaymentGatewaySetting, {closure#3}(), PaymentSettingsRepository, {closure#1}(), PaymentSettingsService

### Community 39 - "Console Commands"
Cohesion: 0.11
Nodes (8): ConvertSitesToPages, {closure#1}(), ExpireUnpaidOrders, ExportTemplatePacks, ImportTemplatePacks, {closure#1}(), {closure#2}(), RecordFailedLogin

### Community 41 - "Editor JS Library"
Cohesion: 0.13
Nodes (29): addMenuItem(), addSection(), closeDialog(), commitNow(), defName(), dropErrors(), duplicateSection(), fontUrls() (+21 more)

### Community 42 - "Variant Stock"
Cohesion: 0.11
Nodes (7): SiteProductVariant, {closure#22}(), {closure#29}(), {closure#30}(), {closure#2}(), {closure#3}(), Stock

### Community 43 - "Account & Payment Controllers"
Cohesion: 0.16
Nodes (3): AccountSettingsController, PaymentController, WorkspaceInvitationController

### Community 44 - "Tenancy & App Providers"
Cohesion: 0.09
Nodes (4): AppServiceProvider, {closure#1}(), TenancyServiceProvider, ProductionMailConfiguration

### Community 45 - "Site Conversion & Presets"
Cohesion: 0.12
Nodes (8): {closure#1}(), SitePresentationRepository, {closure#1}(), {closure#2}(), {closure#4}(), SiteConversionService, PresetInstaller, TenantScope

### Community 46 - "Product Card & Site Content"
Cohesion: 0.17
Nodes (5): SiteProduct, {closure#6}(), ProductCard, ProductPage, SiteContent

### Community 47 - "Site Media Repository"
Cohesion: 0.13
Nodes (5): SiteMedia, {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}()

### Community 48 - "Section Views & Store Menu"
Cohesion: 0.08
Nodes (3): {closure#4}(), MediaLookup, SectionView

### Community 49 - "Site Presets & Page Slugs"
Cohesion: 0.11
Nodes (6): {closure#1}(), {closure#6}(), PageSlugs, {closure#1}(), {closure#7}(), {closure#8}()

### Community 50 - "Template Release Media Copy"
Cohesion: 0.11
Nodes (6): {closure#9}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#5}(), SectionWalker

### Community 51 - "Design Snapshot Tool"
Cohesion: 0.09
Nodes (21): all, args, base, browser, candidates, card(), design, esc() (+13 more)

### Community 53 - "Section Style, Fonts & Contrast"
Cohesion: 0.14
Nodes (3): Fonts, SectionStyle, Contrast

### Community 54 - "Design Auth Generator"
Cohesion: 0.14
Nodes (21): authPage(), createBody(), field(), head(), I, invite(), inviteMail, login() (+13 more)

### Community 56 - "Store Order Payments"
Cohesion: 0.19
Nodes (8): Order, {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 57 - "Design Payments Generator"
Cohesion: 0.14
Nodes (17): admin(), checkout(), consoleShell(), courierJson, couriers, hook(), ic, methods() (+9 more)

### Community 58 - "Editor & Webhook Controllers"
Cohesion: 0.20
Nodes (3): Controller, SiteEditorController, PaymentWebhookController

### Community 60 - "Product Reviews"
Cohesion: 0.14
Nodes (3): Review, ReviewRepository, StorefrontReviewService

### Community 61 - "Product & Media Editor Glue"
Cohesion: 0.13
Nodes (3): {closure#4}(), SiteProductRepository, {closure#5}()

### Community 62 - "Editor JS Media"
Cohesion: 0.14
Nodes (22): cleanRichHtml(), rename(), rpopClose(), rtCss(), rteAlign(), rteBlockOf(), rteBlocks(), rteClear() (+14 more)

### Community 63 - "Category Admin Requests"
Cohesion: 0.14
Nodes (3): SiteCategoryController, MoveCategoryRequest, SiteCategoryRequest

### Community 64 - "Admin Orders & Payments Design"
Cohesion: 0.15
Nodes (21): Order detail page, Order detail page (status updated state), Order status updated confirmation alert, Route admin.orders.update-status (PATCH), Cancel order action, Status note for customer (max 500 chars), Order history timeline, Order status workflow (pending, confirmed, processing, shipped, out for delivery, delivered, cancelled, returned) (+13 more)

### Community 67 - "Cart Stock & Line Pictures"
Cohesion: 0.18
Nodes (5): Cart, LinePictureRepository, VariantStockRepository, {closure#1}(), {closure#7}()

### Community 68 - "Store Design Notes"
Cohesion: 0.17
Nodes (19): Header mega menu for categories, site_categories table (tree, depth 0–3), site_collections table, site_product_options table (≤3 options, ≤30 values), site_product_variants table, Store depth contract (VARNAkosh-level shops), Storefront listing routes (/shop, /collections, /search, /products), Per-variant cart/checkout stock with row locks (+11 more)

### Community 69 - "Editor JS Menus"
Cohesion: 0.13
Nodes (20): hexBlur(), hexInput(), loadMedia(), mdPick(), mdSyncAlt(), openDialog(), openLibrary(), openMedia() (+12 more)

### Community 70 - "Account & Team Requests"
Cohesion: 0.13
Nodes (4): RemoveWorkspaceMemberRequest, RevokeWorkspaceInvitationRequest, UpdatePasswordRequest, WorkspaceInvitationRequest

### Community 71 - "Store Orders & Site Overview"
Cohesion: 0.15
Nodes (5): {closure#4}(), {closure#1}(), {closure#3}(), {closure#4}(), SiteOverviewService

### Community 72 - "Payments Design Notes"
Cohesion: 0.22
Nodes (18): App\Services\Checkout\Quote (cart price), Cash on delivery settings (fee, max order), Fulfilment: Mark as shipped / delivered with courier tracking, order_payments table, orders:expire-unpaid command, Storefront pay page /order/{number}/pay, Payment webhooks (signature-verified, idempotent), Payments, shipping charges and fulfilment contract (+10 more)

### Community 73 - "Editor JS Pages"
Cohesion: 0.16
Nodes (19): addBlock(), blockCount(), blockDefs(), blockLabel(), blockTypes(), frameFields(), makeSection(), newId() (+11 more)

### Community 74 - "Editor Page Requests"
Cohesion: 0.14
Nodes (4): CreatePageRequest, EditorRequest, SavePageRequest, SaveThemeRequest

### Community 75 - "Editor Frame & Checkout JS"
Cohesion: 0.17
Nodes (11): place(), prepare(), redraw(), select(), start(), typeOf(), relabel(), render() (+3 more)

### Community 76 - "Platform Settings Requests"
Cohesion: 0.16
Nodes (5): {closure#1}(), {closure#1}(), {closure#6}(), SiteProductRequest, {closure#2}()

### Community 80 - "Tenant Migrations"
Cohesion: 0.20
Nodes (3): MigrateSites, {closure#1}(), TenantMigrator

### Community 81 - "Billing Plans"
Cohesion: 0.18
Nodes (5): {closure#1}(), BillingPlan, BillingPlanRepository, {closure#1}(), BillingPlanService

### Community 82 - "PhonePe Gateway"
Cohesion: 0.22
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), PhonePeGateway

### Community 83 - "Platform Template Design"
Cohesion: 0.23
Nodes (16): Platform shipping rate card page, Route platform.shipping (PUT, @can manage-templates), Platform template detail page, Platform template page (not released / workspace blocked), Route platform.templates.workspace (POST), Template workspace provisioning states (setting up, setup failed), Platform template page (built-in template), Built-in template (ships with Studio, version 1, no workspace) (+8 more)

### Community 84 - "Editor JS Publish"
Cohesion: 0.18
Nodes (16): cacheProducts(), closeSheet(), focusField(), loadProducts(), onFrameMessage(), onKey(), openMediaFromFrame(), redo() (+8 more)

### Community 85 - "Checkout Intents & Price Verify"
Cohesion: 0.21
Nodes (5): ProviderPriceVerifier, BillingCheckoutIntent, CheckoutIntentRepository, {closure#1}(), CheckoutIntentService

### Community 89 - "Design README & Invitations"
Cohesion: 0.17
Nodes (13): Design gallery: every page with desktop and phone renders, Demo data (Aarti Shah, Kora Ceramics, Northline Studio, Hari Tea), layouts/admin.blade.php framed-sheet shell, Backend gap: accept() answers 404 instead of unavailable page, Invitation unavailable page, Backend gap: showAccept() passes only the token, Accept invitation page (Join Kora Ceramics), Account settings page (profile, password) (+5 more)

### Community 90 - "Editor Design Pages"
Cohesion: 0.17
Nodes (15): Site Editor Page (Editing Home), Editor: Add a Section Dialog Page, Add a section library (11 types: Hero, Banner, Text, Columns, Q&A, Image with text, Gallery, Product grid, Featured product, Testimonials, Contact), Editor: Choose a Picture Dialog Page, Media library dialog (upload, alt text, delete), Site editor shell (pages/sections panel, live canvas, settings panel), Server validation error on field and section dot, Site-wide sections (Announcement bar, Header, Footer) (+7 more)

### Community 91 - "Design Build & Style Generator"
Cohesion: 0.14
Nodes (6): helperFile, mine, pages, shell, src, [bodiesDir, outDir]

### Community 92 - "Editor JS Style"
Cohesion: 0.19
Nodes (15): addListValue(), clearErr(), fieldInput(), inlineEdit(), moveListValue(), moveProduct(), pageInput(), removeListValue() (+7 more)

### Community 93 - "Platform Webhooks"
Cohesion: 0.22
Nodes (4): PlatformWebhookSignatures, PlatformWebhookController, PlatformWebhookRepository, PlatformWebhookService

### Community 97 - "Customer Addresses"
Cohesion: 0.27
Nodes (6): CustomerAddress, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}()

### Community 98 - "Gateway Shared Helpers"
Cohesion: 0.23
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#2}()

### Community 99 - "Provider Prices"
Cohesion: 0.22
Nodes (3): BillingProviderPrice, ProviderPriceRepository, ProviderPriceService

### Community 101 - "Design Brief & Style Notes"
Cohesion: 0.19
Nodes (10): Design brief for every page group, Responsive rules (phone first, 750/990/1200/1400, 44px targets), Implementation brief: build designed pages as Blade views, SiteOverviewService::openOrders (admin nav badge), layouts/storefront.blade.php tenant site shell, Design controls (Elementor-style) contract, App\Site\Fonts::CATALOG, Rich text allowlist and toolbar (+2 more)

### Community 102 - "Builder Design Notes"
Cohesion: 0.23
Nodes (13): Editor JSON API (/sites/{id}/editor), Food store options (storebar header, promo banners, countdown), App\Support\ImageProcessor (webp widths 400–1600), Motion and full-bleed section options, Page builder contract, SiteRenderContextFactory / RenderContext, App\Site\Sections\Renderer, Section document (id, type, settings, blocks) (+5 more)

### Community 103 - "Product & Project Form Design"
Cohesion: 0.26
Nodes (13): Add product form page, Edit product form page, PUT /sites/{tenantId}/products/{productId}, Add product form (validation errors), Draft / Published visibility, Product web address made from name on save, POST /sites/{tenantId}/products, Products list page (+5 more)

### Community 105 - "Home & Login Design"
Cohesion: 0.18
Nodes (12): Studio Marketing Home Page, Live address hero (business name to subdomain preview), Pricing: first site costs Rs 0, Team invites (admin and staff roles), Two kinds of site (online store, business website), Login Page, Login Page (wrong credentials state), Wrong email/password alert (+4 more)

### Community 109 - "Templates Design Notes"
Cohesion: 0.25
Nodes (11): Hotel options (slideshow video, features overlap/slider/carousel), Starter content presets resources/templates/{key}.json, Theme document (draft/published, sections, menus, seo), Site style (palette, fonts, radius, button, motion), Preset document (theme, pages, assets, samples), Template release flow, site_template_versions table, site_templates table (+3 more)

### Community 110 - "Create Site Design"
Cohesion: 0.29
Nodes (11): Create Store Page, Create Store Page (validation errors state), Form error summary (role=alert, links to fields), Create Website Page, POST /build-website (buildwebsite), POST /build-ecommerce (buildecommerce), Site kind switch (Online store / Business website), Site subdomain address (*.studiosites.in) (+3 more)

### Community 111 - "Editor Style Design Pages"
Cohesion: 0.25
Nodes (11): Editor: Site Style Page, Site style panel (own colours, fonts, shapes, every page), Editor: Section Style Tab Page, Background picture with overlay strength and fixed scroll, Font catalogue (Latin and Hindi/Devanagari fonts), Editor: Gradient Background Style Page, Gradient background (linear/radial, start/end colour, angle), Section Style tab (background, text and colours, typography, spacing, visibility) (+3 more)

### Community 113 - "Template Picker Design"
Cohesion: 0.22
Nodes (9): Business Professional template (dynamic-business-professional), Creative Portfolio template (dynamic-creative-portfolio), Editorial Boutique template (ecommerce-editorial-boutique), Modern Store template (ecommerce-modern-store), Template picker (template_key radio with preview), Site list with status (Live / Not published / Setting up), Accent colour presets (Forest, Navy, Plum, Teal, Sunset, Berry, Slate), Theme panel (template, accent colour, site SEO) (+1 more)

### Community 119 - "Plans Design"
Cohesion: 0.47
Nodes (9): New plan version page, New plan version page (validation errors), Feature catalogue (20 feature grants and limits), Prices in minor units (paise INR, cents USD; four separate prices), Plan version (unique code + category + version), Route platform.plans.store (POST), Plans page (platform console), Plans page (empty) (+1 more)

### Community 120 - "Product Form View"
Cohesion: 0.22
Nodes (8): layouts.admin, sites.products-parts.library, sites.products-parts.script, sites.products-parts.value-row, sites.products-parts.detail-row, sites.products-parts.gallery-item, sites.products-parts.option, sites.products-parts.variant-row

### Community 133 - "Search & Template Preview Design"
Cohesion: 0.25
Nodes (8): Mobile filter/sort dock (cat-dock), Search filter sidebar (Colour swatches, Size pills, Price range, In stock), No results state with tips, category chips and New in, Store search results page (Maison Lune, query indigo), Sort control and mobile sort sheet (relevance, newest, price, name), ecommerce-editorial-boutique template, Template preview page (Editorial Boutique / Maison Lune demo), Template preview ribbon (Back, Use this template / Switch to this template)

### Community 134 - "Team Design"
Cohesion: 0.32
Nodes (8): Only the owner can manage the team (locked section), Team page, not-owner view (locked), Role permissions table (Owner, Admin, Staff), Remove team member confirm dialog (data-confirm), Invite someone form (POST /sites/{tenantId}/invitations), role admin/staff, Team members list with remove action (POST /sites/{tenantId}/team/{memberId}/remove), Team page, owner view (Kora Ceramics, Studio), Role permissions table (Owner, Admin, Staff)

### Community 135 - "Index Views"
Cohesion: 0.25
Nodes (7): editor.partials.canvas, editor.partials.dialogs, editor.partials.icons, editor.partials.left, editor.partials.panel, editor.partials.top, partials.head

### Community 144 - "Account Design Notes"
Cohesion: 0.33
Nodes (5): Checkout 'Deliver to' saved address picker, CustomerAccountService, customer_addresses table (name, phone, label), Storefront forgot/reset password flow, Shopper account settings contract

### Community 145 - "Design Overview Notes"
Cohesion: 0.57
Nodes (7): Four storefront templates via body data-template, TemplateRegistry::STYLES (four design families), Business Professional template, Creative Portfolio template, Editorial Boutique template, Modern Store template, Template tokens per data-template (storefront-core.css)

### Community 146 - "New Template & Plan Errors"
Cohesion: 0.43
Nodes (7): Validation error summary with anchors to fields, New template page, New template page (validation errors), Starting point filter by site kind (based_on optgroups), Template key auto-suggest from name (keyify) script, Route platform.templates.store (POST), Unique product name validation; picture not kept on error

### Community 154 - "Editor Publish Design"
Cohesion: 0.40
Nodes (5): Editor: Publish Dialog Page, Add a page dialog (blank or copy of another page), Publish changes dialog (lists changed pages and site-wide parts), Published versions with restore (newest 30 kept), Save state indicator (saved, saving, unsaved, not saved)

### Community 155 - "Error Pages Design"
Cohesion: 0.33
Nodes (4): 403 No Access Page, State page pattern (code, message, actions), 404 Page Not Found Page, 419 Page Expired Page

### Community 156 - "Provisioning Result Design"
Cohesion: 0.40
Nodes (6): Provisioning failed page, Incident ID reference (never show exception message), Provisioning rollback (database, store tables, address), Site provisioning steps (reserve address, create database schema, add store tables, connect address, ready to design), Provisioning ready page, Route sites.design (tenantId, template)

### Community 157 - "Show Views"
Cohesion: 0.40
Nodes (4): admin.orders.partials.shipping, admin.orders.partials.payment, admin.orders.partials.status, layouts.admin

### Community 160 - "Verify Email Design"
Cohesion: 0.50
Nodes (5): Verify email, link sent state (flash: Verification link sent), Local testing verify shortcut (POST /email/verify-local, APP_ENV local + MAIL_MAILER log), Verify Email Address email preview (mail-ui), Verify email page (Check your inbox, Studio), Resend verification link (POST /email/verification-notification, throttle 6,1)

### Community 161 - "Editor Panel View"
Cohesion: 0.40
Nodes (4): editor.partials.field, editor.partials.style, editor.partials.menu-item, editor.partials.style-control

### Community 162 - "Admin Layout"
Cohesion: 0.40
Nodes (4): partials.confirm-dialog, partials.flash, layouts.admin, partials.head

### Community 164 - "Editor JS Helpers"
Cohesion: 0.40
Nodes (5): csrf(), formatBytes(), mdFacts(), mdFiles(), mdUpload()

### Community 166 - "Category Form View"
Cohesion: 0.40
Nodes (4): layouts.admin, sites.products-parts.library, sites.products-parts.media-field, sites.products-parts.script

### Community 167 - "Collection Form View"
Cohesion: 0.40
Nodes (4): layouts.admin, sites.products-parts.library, sites.products-parts.media-field, sites.products-parts.script

### Community 168 - "editor--phone (small)"
Cohesion: 0.50
Nodes (4): Editor on a Phone Page, Phone editor sheets (Pages, Sections, Settings), Editor: Style on a Phone Page, Settings sheet on phone with sticky tabs

### Community 169 - "store-404--unavailable (small)"
Cohesion: 0.50
Nodes (4): Generator body: shop closed / unavailable page, This shop is closed for now (chrome none), Generator body: store 404 not found page, Not-found search form (GET /?q=)

### Community 170 - "index (small)"
Cohesion: 0.50
Nodes (3): admin.orders.partials.payment, admin.orders.partials.status, layouts.admin

### Community 171 - "register (small)"
Cohesion: 0.50
Nodes (3): auth.partials.field, auth.partials.site-fragment, layouts.auth

### Community 172 - "product-detail (small)"
Cohesion: 0.50
Nodes (3): layouts.storefront, sites.catalogue.card, sites.catalogue.glyph

### Community 173 - "search (small)"
Cohesion: 0.50
Nodes (3): layouts.storefront, sites.catalogue.card, sites.catalogue.results

### Community 174 - "features (small)"
Cohesion: 0.50
Nodes (3): sites.sections.partials.carousel-nav, sites.sections.partials.head-link, sites.sections.partials.img

### Community 175 - "gallery (small)"
Cohesion: 0.50
Nodes (3): sites.sections.partials.carousel-nav, sites.sections.partials.head-link, sites.sections.partials.img

### Community 176 - "settings (small)"
Cohesion: 0.50
Nodes (3): layouts.storefront, storefront.partials.account-nav, storefront.account.partials.error-summary

### Community 179 - "editor--text-toolbar (small)"
Cohesion: 0.67
Nodes (3): Editor: Text Formatting Toolbar Page, Extended text toolbar (underline, strike, H2/H3, quote, align, colour, highlight, size, clear), Rich text editor (ed-rte) with formatting toolbar

## Knowledge Gaps
- **235 isolated node(s):** `layouts.admin`, `admin.orders.partials.payment`, `admin.orders.partials.status`, `admin.orders.partials.ship-form`, `layouts.admin` (+230 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1125 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **184 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Tenant` connect `Site Page Service Internals` to `Billing Entitlements & Subscriptions`, `Site Page Service & Rendering`, `Auth & Site Content Controllers`, `Store Shipping Settings`, `Page & Theme Repositories`, `Template Release Service`, `Category & Product Repositories`, `Storefront Catalogue Listing`, `Category Tree & Store Catalogue`, `Presentation & Section Validation`, `Site Media & Image Processing`, `Public Site Controller`, `Order Status Update`, `Template Demo Content`, `Collections & Store Settings`, `Site Projects`, `Category & Collection Services`, `Workspace Invitations`, `Site Product Repository`, `Store Payment Settings`, `Console Commands`, `Template Registry & Editor Service`, `Site Conversion & Presets`, `Site Media Repository`, `Site Presets & Page Slugs`, `Template Release Media Copy`, `Store Order Payments`, `Editor & Webhook Controllers`, `Product & Media Editor Glue`, `Category Admin Requests`, `Site Product Service`, `Template Assets & Preview`, `Account & Team Requests`, `Store Orders & Site Overview`, `Editor Page Requests`, `Platform Template Admin`, `Admin Store Orders`, `Tenant Migrations`, `Checkout Intents & Price Verify`, `Catalogue Requests`, `Payment & Cart Requests`, `Form Requests (Projects/Addresses)`, `Legacy Render Context`?**
  _High betweenness centrality (0.176) - this node is a cross-community bridge._
- **What connects `layouts.admin`, `admin.orders.partials.payment`, `admin.orders.partials.status` to the rest of the system?**
  _235 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `Editor JS Core` be split into smaller, more focused modules?**
  _Cohesion score 0.02493708533516358 - nodes in this community are weakly interconnected._
- **Why does `RenderContext` connect `Template Demo Content` to `Projects Section`, `Promo Banners Section`, `Proof Section`, `Site Page Service & Rendering`, `Auth & Site Content Controllers`, `Section Types & Renderer`, `Contact Section`, `Storefront Auth & Orders Controllers`, `Cart & Checkout Controllers`, `Storefront Catalogue Listing`, `Category Tree & Store Catalogue`, `Product Page & Search Sections`, `Site Page Service Internals`, `Product Listing Links`, `Template Registry & Editor Service`, `Product Card & Site Content`, `Section Views & Store Menu`, `Countdown Section`, `Slideshow Section`, `Video Section`, `Category Tiles Section`, `Featured Project Section`, `Showcase Section`, `Legacy Render Context`, `Collection Row Section`?**
  _High betweenness centrality (0.050) - this node is a cross-community bridge._
- **Should `Onboarding & Provisioning Design` be split into smaller, more focused modules?**
  _Cohesion score 0.06293285155073773 - nodes in this community are weakly interconnected._
- **Why does `User` connect `Category & Collection Services` to `Billing Entitlements & Subscriptions`, `Site Page Service & Rendering`, `Auth & Site Content Controllers`, `Store Shipping Settings`, `Template Release Service`, `Site Media & Image Processing`, `Collections & Store Settings`, `Site Page Service Internals`, `Site Projects`, `Workspace Invitations`, `Admin Auth & Shell`, `Store Payment Settings`, `Template Registry & Editor Service`, `Template Release Media Copy`, `Storefront Customers`, `Template Packs`, `Store Order Payments`, `Product & Media Editor Glue`, `Site Product Service`, `Platform Template Admin`, `Admin Store Orders`, `Billing Plans`, `Checkout Intents & Price Verify`, `Provider Prices`?**
  _High betweenness centrality (0.029) - this node is a cross-community bridge._
- **Should `Storefront Checkout & Listing Design` be split into smaller, more focused modules?**
  _Cohesion score 0.09218807848944835 - nodes in this community are weakly interconnected._