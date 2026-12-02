# Information architecture and access

IDs follow the UI specification B1–B12. Each ID denotes a navigable page, tab, panel or explicit state. Use the same ID in implementation tickets and the [state matrix](12-screen-state-matrix.md).

| Prototype | Entry and onward journey |
|---|---|
| 04 Public marketing and auth | B1 → B2 → verified account |
| 05 Onboarding | B3 → B4 My websites → B5 setup |
| 06 Customer admin | B4–B9 → site preview → publish |
| 07 Super-admin | B10 → tenant detail → audited scoped intervention |
| 08 E-commerce storefront | B11 → merchant order status |
| 09 Dynamic Website | B12 → service/project → enquiry receipt |

## Access and shell transitions

Guest visitors enter central marketing or a verified tenant domain. Customer owners administer their own workspace, subscriptions and sites. Customer admins manage assigned sites within grants. Staff receive only delegated site actions. Support admins have explicit scopes, with read-only impersonation by default. Super admins use a separately protected shell. Search, switchers, counts, exports, nested resources and direct route requests all apply the same boundaries. Resolve membership, site category, policy, entitlement and quota again on writes. Hide irrelevant category navigation. For an authorized member with an unavailable feature, show an explanation and a billing-owner action.

The mobile menu retains the desktop group order. Mark the current destination, include a skip link, and return focus to the menu trigger. Site switching takes the member to the new site's overview. Ending impersonation restores the privileged session. Tenant themes apply only inside the site renderer.

## Repository integration baseline

| Observed declaration | Current behavior | Design dependency |
|---|---|---|
| GET / (unnamed) | home view | Public shell and real catalogue |
| GET auth.register.show, POST auth.register | AuthRequest, redirect to dashboard | Currently requires city, state, country and postal code. Coordinate request and view changes before shortened signup |
| GET auth.login.show and login, POST auth.login | Duplicate GET path, AuthRequest email/password, intended dashboard redirect | Resolve canonical GET name and restrict redirect destination |
| GET dashboard | auth group, common.dashboard | Resolve permitted workspace/site or operations destination |
| GET makecommerce / makewebsite, POST buildecommerce / buildwebsite | Tanent module form, TenantRequest validates unique store_name and domain. Controller returns JSON status/message | Module provider registers web routes and routes/web.php also includes module routes under auth. Verify effective middleware before reuse. Replace synchronous creation and raw exception messages with scoped operation status |

Source inspection covers routes/web.php, Modules/Tanent/routes/web.php, its RouteServiceProvider, TenantController and TenantRequest, and app/Http/Controllers/Auth/AuthController.php. These declarations are baseline evidence. Future action names in the matrix are design contracts.

## B1. Public platform website

Public header → Solutions, Templates, Pricing, Help. Legal destinations live in the footer. Public central domain.

- **B1.1** Landing / home
- **B1.2** Product features overview
- **B1.3** E-commerce solution page
- **B1.4** Dynamic Website solution page
- **B1.5** Pricing overview
- **B1.6** Category-specific pricing comparison
- **B1.7** Template gallery
- **B1.8** Template detail/preview
- **B1.9** How it works / onboarding explanation
- **B1.10** FAQ/help centre landing
- **B1.11** Contact sales/support form
- **B1.12** Terms, privacy, refund/cancellation and acceptable-use pages (content supplied by platform owner/legal counsel; do not invent legal claims)

## B2. Authentication and account security

Public account entry → verification or MFA → authorized workspace or operations. Profile and Security require the signed-in account.

- **B2.1** Sign up
- **B2.2** Login
- **B2.3** Forgot password
- **B2.4** Reset password
- **B2.5** Verify email notice
- **B2.6** Verification success/expired link state
- **B2.7** Resend verification
- **B2.8** MFA setup
- **B2.9** MFA challenge
- **B2.10** Recovery code view (one-time display)
- **B2.11** Account profile
- **B2.12** Change password
- **B2.13** Active sessions/security activity
- **B2.14** Logout confirmation/redirect behavior

## B3. Onboarding wizard

Verified owner → Create site. Stepper retains completed choices and supports back/resume. Eligibility is rechecked at checkout.

- **B3.1** Welcome / create first site
- **B3.2** Select category (E-commerce / Dynamic Website)
- **B3.3** Enter business/site basics
- **B3.4** Choose subdomain slug and live availability status
- **B3.5** Select billing currency (INR/USD) and billing cycle
- **B3.6** Choose plan with limits/features/advertisement policy
- **B3.7** Compare plans / feature detail
- **B3.8** Select template (only two for chosen category initially)
- **B3.9** Preview chosen template
- **B3.10** Configure initial logo/site name/brand colors
- **B3.11** Review order and taxes/renewal terms
- **B3.12** Checkout/payment pending
- **B3.13** Payment success/failure/cancel state
- **B3.14** Provisioning progress and recoverable failure
- **B3.15** Site ready / launch checklist

## B4. Customer account portal (central platform account)

Central customer shell → My websites, Workspace, Team, Billing, Security. Workspace membership gates reads. Billing and deletion require separate grants.

- **B4.1** Account overview
- **B4.2** My websites/sites list
- **B4.3** Create new site (only if plan/account policy permits)
- **B4.4** Workspace profile
- **B4.5** Team members/invitations
- **B4.6** Current plan and entitlements
- **B4.7** Usage and quota overview
- **B4.8** Billing history/invoices
- **B4.9** Payment method management (provider-supported)
- **B4.10** Upgrade/downgrade
- **B4.11** Cancel subscription
- **B4.12** Add-ons/credit top-ups
- **B4.13** Notifications/preferences
- **B4.14** Account security/MFA/sessions
- **B4.15** Data export/deletion request

## B5. Shared customer admin shell

Customer shell → Overview, Design & Content, Marketing/SEO, Team, Settings, Billing/Plan. Current site and preview/live status persist in the header.

- **B5.1** Overview dashboard
- **B5.2** Site setup checklist
- **B5.3** Site profile and branding
- **B5.4** Theme/template selection
- **B5.5** Visual website builder
- **B5.6** Header settings
- **B5.7** Footer settings
- **B5.8** Navigation/menu manager
- **B5.9** Media library
- **B5.10** Domains/subdomain status
- **B5.11** SEO overview/settings
- **B5.12** Staff/team list
- **B5.13** Invite staff
- **B5.14** Edit staff role/permissions
- **B5.15** Activity history
- **B5.16** Notifications centre
- **B5.17** Help/support
- **B5.18** Subscription/plan summary
- **B5.19** Feature locked/upgrade screen
- **B5.20** Site publish status, maintenance/unpublished state

## B6. E-commerce admin pages

Customer shell → Store → Catalogue, Inventory, Orders, Customers, Marketing, Reports, Settings. E-commerce category and site-specific grants required.

- **B6.1** E-commerce overview dashboard
- **B6.2** Product list
- **B6.3** Create product
- **B6.4** Edit product
- **B6.5** Product detail/preview
- **B6.6** Product variants/options
- **B6.7** Categories/collections list
- **B6.8** Category create/edit
- **B6.9** Inventory overview
- **B6.10** Stock movements/adjustment
- **B6.11** Low-stock alerts
- **B6.12** Orders list
- **B6.13** Order detail and status timeline
- **B6.14** Fulfillment/shipping details
- **B6.15** Refund/return/cancel flow
- **B6.16** Customers list
- **B6.17** Customer detail and order history
- **B6.18** Coupons/discounts list
- **B6.19** Create/edit coupon
- **B6.20** Banner/promotion manager
- **B6.21** Reviews/moderation
- **B6.22** Abandoned carts
- **B6.23** Shipping zones/rates
- **B6.24** Tax configuration
- **B6.25** Payment gateway connection/settings
- **B6.26** Product CSV import/export
- **B6.27** Sales reports
- **B6.28** Product performance reports
- **B6.29** Storefront customization/preview
- **B6.30** Store settings and checkout settings

## B7. Dynamic Website admin pages

Customer shell → Website → Content, Enquiries, Media, SEO, Publishing. Dynamic Website category and site-specific grants required.

- **B7.1** Dynamic website overview
- **B7.2** Pages list
- **B7.3** Create page
- **B7.4** Visual page editor
- **B7.5** Page settings/SEO
- **B7.6** Menus/navigation manager
- **B7.7** Blog posts list
- **B7.8** Create/edit blog post
- **B7.9** Blog categories/tags
- **B7.10** Author profiles
- **B7.11** Media library
- **B7.12** Forms list
- **B7.13** Form builder
- **B7.14** Form submissions/enquiries
- **B7.15** Gallery/portfolio projects
- **B7.16** Testimonials
- **B7.17** FAQ manager
- **B7.18** Landing pages
- **B7.19** Redirect manager
- **B7.20** SEO settings/sitemap/robots controls
- **B7.21** Website theme settings/preview
- **B7.22** Contact and business details
- **B7.23** Publishing schedule/revision history

## B8. Visual website builder pages and panels

Customer shell → Design & Content → Builder. Authors can edit draft. Publish and restore have distinct grants.

- **B8.1** Template gallery
- **B8.2** Template preview
- **B8.3** Builder canvas (desktop/tablet/mobile)
- **B8.4** Left block/section library
- **B8.5** Selected section settings panel
- **B8.6** Site-wide theme settings
- **B8.7** Header editor
- **B8.8** Footer editor
- **B8.9** Navigation editor
- **B8.10** Typography/color/spacing controls
- **B8.11** Page settings and SEO
- **B8.12** Preview mode
- **B8.13** Publish confirmation
- **B8.14** Version history/restore
- **B8.15** Unsaved changes warning
- **B8.16** Component unavailable/upgrade state

## B9. AI and analytics pages (only where plan enables them)

Customer shell → AI or Analytics. Resolve feature, credit balance and permitted data scope on the server before loading details.

- **B9.1** AI assistant entry point
- **B9.2** AI chatbot configuration
- **B9.3** Chatbot knowledge sources/content selection
- **B9.4** Chatbot preview/test
- **B9.5** AI usage/credits
- **B9.6** AI request history (tenant-owned only)
- **B9.7** Basic analytics dashboard
- **B9.8** Advanced analytics dashboard
- **B9.9** Traffic/source report
- **B9.10** Conversion funnel report
- **B9.11** Product/page performance report
- **B9.12** Export analytics
- **B9.13** Plan locked/upgrade explanation

## B10. Super-admin console

Protected operations shell → Overview, Customers, Websites/Tenants, Billing, Plans, Marketing, AI, Analytics, Security, Operations, System Settings. Require privileged session, MFA and action-specific grant.

- **B10.1** Platform overview dashboard
- **B10.2** Customer/user list
- **B10.3** Customer profile/detail
- **B10.4** User activity and authentication history
- **B10.5** Account suspend/reactivate flow
- **B10.6** Tenant/site list
- **B10.7** Tenant/site detail and lifecycle status
- **B10.8** Tenant health/provisioning timeline
- **B10.9** Tenant domain/subdomain manager
- **B10.10** Retry failed provisioning
- **B10.11** Tenant usage/storage detail
- **B10.12** Plan list
- **B10.13** Create/edit plan
- **B10.14** Feature/entitlement catalogue
- **B10.15** Plan comparison/preview
- **B10.16** Subscription list/detail
- **B10.17** Payment transactions
- **B10.18** Failed payments/reconciliation
- **B10.19** Refund management where supported
- **B10.20** Invoice history
- **B10.21** Platform coupons and campaign rules
- **B10.22** Advertisement campaigns
- **B10.23** Advertisement placements/preview
- **B10.24** Advertisement analytics
- **B10.25** AI provider configuration (masked secrets only)
- **B10.26** AI usage/cost dashboards
- **B10.27** AI provider health/errors
- **B10.28** Platform analytics
- **B10.29** Tenant/category/plan growth analytics
- **B10.30** Security centre/events
- **B10.31** Login and abuse monitoring
- **B10.32** Technical error log viewer
- **B10.33** Queue/jobs monitoring
- **B10.34** Domain/SSL/uptime monitoring
- **B10.35** Backup list/status
- **B10.36** Backup restore workflow
- **B10.37** Admin audit log
- **B10.38** Support impersonation start screen
- **B10.39** Active impersonation sessions/revoke
- **B10.40** Admin role/permission management
- **B10.41** Notification templates/settings
- **B10.42** Platform configuration/settings
- **B10.43** System health/deployment information
- **B10.44** Incident/maintenance mode controls

## B11. Public E-commerce storefront pages

Verified merchant domain → Shop, Search, Cart, Account. Checkout belongs to merchant. Account, addresses and orders require a store-scoped shopper session.

- **B11.1** Store homepage
- **B11.2** Product/category listing
- **B11.3** Search results
- **B11.4** Product detail
- **B11.5** Cart
- **B11.6** Checkout/contact/address step
- **B11.7** Payment status
- **B11.8** Order confirmation
- **B11.9** Customer signup/login/forgot password
- **B11.10** Customer account/profile
- **B11.11** Customer addresses
- **B11.12** Order history
- **B11.13** Order detail/tracking
- **B11.14** Wishlist (only if enabled)
- **B11.15** Contact/about/policy pages
- **B11.16** 404/out-of-stock/unavailable product states

## B12. Public Dynamic Website pages

Verified site domain → published navigation → pages, services, work, blog and enquiry. Draft preview requires separate authorization.

- **B12.1** Home page
- **B12.2** About
- **B12.3** Services
- **B12.4** Service detail
- **B12.5** Portfolio/gallery
- **B12.6** Blog listing
- **B12.7** Blog detail
- **B12.8** Contact/enquiry form
- **B12.9** FAQ/testimonials as appropriate
- **B12.10** Custom published pages
- **B12.11** Search/404 page
