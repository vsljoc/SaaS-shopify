# Payments, shipping charges and fulfilment — read fully before building any part

Goal: a store takes online payments through **Razorpay, Stripe and PhonePe** (the owner connects
their own accounts) and cash on delivery; charges shipping by the owner's rules or by Studio's
rate card; and records the courier and tracking number for each order so the shopper can follow
it. Courier APIs and a shipping wallet come later (user decision, 2026-12-04): for now the owner
chooses **"Studio shipping"** (platform rate card, the platform arranges couriers) or **"My own
shipping"** (owner's courier, owner's rates).

Read also: `design/notes/STORE.md` (variants, cart, checkout), `IMPLEMENT.md`, `BRIEF.md`.
Money is integer paise everywhere (`App\Support\Money::format`).

## 1. Data

Tenant migration `database/migrations/tenant/Ecommerce/2026_12_07_000001_add_payments_and_shipping.php`:

| Table | New columns |
|---|---|
| `orders` | `cod_fee_minor` (default 0), `shipping_mode` (`own`/`platform`, nullable), `payment_provider` (nullable: razorpay/stripe/phonepe/cod/mock_gateway), `paid_at`, `courier` ≤60, `tracking_number` ≤60, `tracking_url` ≤500, `shipped_at`, `delivered_at` |
| `order_payments` (new) | order_id, provider, mode (`test`/`live`), gateway_order_id (unique with provider), gateway_payment_id, amount_minor, currency, status (`created`/`paid`/`failed`/`cancelled`), error ≤300, payload jsonb (no secrets), timestamps |
| `site_products` | `weight_grams` (nullable int, 1–100000): shipping weight; variants inherit it |

Store settings in `site_settings`:
- `shipping`: `{"mode": "own|platform", "origin_state": "Rajasthan", "origin_pincode": "302001",
  "rates": {"type": "flat|weight", "flat_minor": 9900, "slabs": [{"up_to_grams": 500, "minor": 6000}, …],
  "extra_per_500g_minor": 3000, "free_over_minor": 250000|null,
  "state_extra": [{"state": "Assam", "minor": 5000}]}, "eta": "3–6 working days",
  "pincodes": {"mode": "all|only|except", "list": ["302001", "3020*"]}}`
- `cod`: `{"enabled": true, "fee_minor": 4900, "max_order_minor": 1000000|null}`
- Gateways stay in `payment_gateway_settings` (encrypted secrets). PhonePe joins as a provider:
  api_key = Client ID, api_secret = Client secret, webhook_secret = Webhook password,
  extra = `{client_version, webhook_username}`.

Central (platform rate card for Studio shipping) in `site_settings`-like central table
`platform_settings` (key/value jsonb), key `shipping`: `{"within_state_minor", "rest_of_india_minor",
"extra_per_500g_minor", "free_over_minor", "cod_fee_minor", "eta"}` edited at
Platform console → Shipping.

## 2. Price of a cart (`App\Services\Checkout\Quote`)

`subtotal` (lines) + `shipping` + `cod_fee` (only when paying cash on delivery) = `total`.
Shipping: free when `free_over_minor` is set and subtotal ≥ it; else flat, or weight slabs
(order weight = Σ quantity × product weight, unknown weight = 500 g; above the last slab add
`extra_per_500g_minor` per started 500 g); plus the state's extra. Studio shipping uses the
platform card (within the origin state / rest of India). A pincode outside the store's area
makes the cart undeliverable ("We don't deliver to 302019 yet."). COD is offered when enabled,
the pincode is served and the order (before the fee) is within the maximum.

`GET /checkout/quote?state=&pincode=&method=` (JSON, signed-in shopper with a cart) returns
`{subtotal, shipping, shipping_label, cod_fee, total, eta, deliverable, problem, cod: {available, reason}}`
with money in paise and `*_text` formatted copies; the checkout page updates its summary from it.

## 3. Paying online

Placing an order (POST /checkout, `payment_method` = `cod` | `razorpay` | `stripe` | `phonepe`
[| `mock_gateway` in local/testing only]) creates the order as today (stock taken, cart cleared),
with shipping, COD fee and total from the quote. COD orders go straight to confirmation.
Online orders go to **`GET /order/{number}/pay`** (pending, unpaid) which starts or resumes the
payment:
- **Razorpay**: server creates a Razorpay order (`POST https://api.razorpay.com/v1/orders`, basic
  auth key:secret); the pay page opens Checkout.js; its handler posts `razorpay_payment_id`,
  `razorpay_order_id`, `razorpay_signature` to `POST /order/{number}/pay/razorpay`, verified with
  HMAC-SHA256(order_id|payment_id, key secret).
- **Stripe**: server creates a Checkout Session (`POST https://api.stripe.com/v1/checkout/sessions`,
  mode payment, one line "Order {number}", currency inr, `success_url` = `/order/{number}/pay/stripe?session_id={CHECKOUT_SESSION_ID}`,
  `cancel_url` = the pay page) and redirects; the return URL reads the session and needs
  `payment_status = paid`.
- **PhonePe** (Standard Checkout v2): OAuth token (`/v1/oauth/token`, client credentials), then
  `POST /checkout/v2/pay` with `merchantOrderId` = the payment's id, amount, redirectUrl =
  `/order/{number}/pay/phonepe`; the return URL asks `GET /checkout/v2/order/{merchantOrderId}/status`
  and needs state `COMPLETED`. Hosts: test `https://api-preprod.phonepe.com/apis/pg-sandbox`,
  live `https://api.phonepe.com/apis/identity-manager` (token) and `https://api.phonepe.com/apis/pg`.
- **Webhooks** (tenant host, no CSRF, rate limited): `POST /webhooks/payments/razorpay`
  (`X-Razorpay-Signature` = HMAC-SHA256(body, webhook secret); `payment.captured`, `order.paid`),
  `/webhooks/payments/stripe` (`Stripe-Signature` t/v1 over `t.body`, 5-minute tolerance;
  `checkout.session.completed`), `/webhooks/payments/phonepe` (`Authorization` =
  SHA256(username:password); `checkout.order.completed`). Every path to "paid" is idempotent and
  checks the amount and currency.
- Paid → `payment_status` paid, `paid_at`, `payment_reference` = gateway payment id, status
  confirmed, history entry "Payment received (Razorpay)". Failed/cancelled → the pay page offers
  "Try again", the other active methods, or "Cancel order" (restocks).
- `php artisan orders:expire-unpaid` (scheduled every 10 minutes) cancels online orders still
  unpaid after 60 minutes and restocks them.

## 4. Fulfilment

Admin order page: **Mark as shipped** (courier from a list — Delhivery, Blue Dart, DTDC, Ekart,
Xpressbees, Shadowfax, India Post, Other — tracking number, tracking URL filled from the courier's
pattern when known, editable), then **Mark as delivered**. Studio-shipping orders show "Studio
arranges the courier for this order" and still accept tracking. The shopper's order page and
confirmation show payment status, courier, tracking number and a "Track parcel" link.

## 5. Screens (helper builds views to these variables; lead builds controllers)

### Store admin (central host, `layouts.admin`)
- **`admin.shipping-settings`** GET/PUT `/sites/{tenantId}/shipping` (nav `shipping`, under Store
  after Payments): `$tenant`, `$shipping` (the `shipping` document with defaults filled),
  `$platform` (the platform card, for the "Studio shipping" option's rates), `$states` (list of
  Indian states and union territories). Form fields named exactly as §1 (`mode`, `origin_state`,
  `origin_pincode`, `rates[type]`, `rates[flat]` (rupees), `rates[slabs][i][up_to_grams]`,
  `rates[slabs][i][price]` (rupees), `rates[extra_per_500g]`, `rates[free_over]`,
  `rates[state_extra][i][state]`, `rates[state_extra][i][price]`, `eta`, `pincodes[mode]`,
  `pincodes[list]` (textarea, one per line or comma separated)). Rupee inputs accept ₹ and commas.
- **`admin.payment-settings`** (existing page, extended): `$providers` now includes `phonepe`
  (fields Client ID, Client secret, Webhook password, plus `client_version`, `webhook_username`
  in `extra`), each provider's `webhook_url` (to paste into the gateway dashboard), and `$cod`
  (`enabled`, `fee` rupees, `max_order` rupees) posted to PUT `/sites/{tenantId}/payment-settings/cod`.
- **Order page** (`admin/orders/show`): new form POST `admin.orders.ship` (`courier`,
  `courier_other`, `tracking_number`, `tracking_url`) and the shipping/payment facts
  (`$order->shipping_mode`, `courier`, `tracking_*`, `cod_fee_minor`, `payment_provider`,
  `$payments` list `{provider_label, status, amount_minor, gateway_payment_id, created_at}`).
  `$couriers`: key => `{label, url_pattern}` (`{number}` placeholder).

### Platform console
- **`platform.shipping`** GET/PUT `/platform/shipping` (nav `shipping` under Platform): `$card`
  (§1 platform shipping, rupee fields `within_state`, `rest_of_india`, `extra_per_500g`, `free_over`, `cod_fee`, `eta`).

### Storefront (tenant host, `layouts.storefront`)
- **Checkout** (`storefront/checkout/index`): existing variables plus `$quote` (initial, from the
  default address), `$methods` = list `{key, label, note}` of the methods on offer (COD first when
  available), `$quoteUrl`, `$states`. Summary shows Subtotal, Shipping (or "Free"), COD fee row
  only when COD is chosen, Total, and the delivery estimate; a problem banner when undeliverable.
  JS (`resources/js/storefront.js` or a new `storefront-checkout.js`) refreshes the summary from
  `$quoteUrl` when state, pincode or payment method change; works without JS (server recomputes
  on submit).
- **Pay page** `storefront/orders/pay` GET `/order/{number}/pay`: `$order`, `$payment`
  (`{provider, provider_label, status, error}`), `$razorpay` (`null | {key, order_id, amount, currency,
  name, description, prefill: {name, email, contact}, callback_url}`), `$redirectUrl` (Stripe/PhonePe
  start URL, POST `storefront.order.pay.start`), `$otherMethods` (switch method: POST
  `storefront.order.pay.switch` with `payment_method`), cancel form POST `storefront.order.cancel`.
- **Order page / confirmation**: payment status pill, delivery estimate, and when shipped
  `courier`, `tracking_number`, "Track parcel" (`tracking_url`).

## 6. Ownership
- **Lead (backend)**: migrations, models, `Quote`, settings services/repositories, gateways
  (`App\Payments\{RazorpayGateway, StripeGateway, PhonePeGateway}` on Laravel's Http client),
  payment service, webhooks, controllers, requests, routes, scheduler, admin order ship action,
  tests (Http::fake for every gateway call and webhook signature).
- **Helper (screens)**: designs `design/pages/admin-shipping*.html`, `admin-payments*.html`,
  `admin-order--shipping.html`, `platform-shipping.html`, `store-checkout--quote.html`,
  `store-pay*.html`, `store-order-detail--tracking.html` (+ PNGs, README); the Blade views and
  their CSS (`resources/css/parts/ops.css`, `sf-commerce.css`), the admin sidebar entries, and the
  checkout/pay page JavaScript (Razorpay Checkout.js loaded only on the pay page from
  `https://checkout.razorpay.com/v1/checkout.js`).
