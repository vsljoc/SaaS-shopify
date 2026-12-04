# Shopper account settings — read fully before building any part

Goal: a shopper manages their own account on a store: several saved addresses (with the
recipient's name and phone) used at checkout, profile, email, password, store news opt-in,
"Forgot your password?" by email, and deleting their account (the store keeps the orders, the
shopper's personal details are removed).

Read also: `design/notes/STORE.md`, `PAYMENTS.md` (checkout), `BRIEF.md`, `IMPLEMENT.md`.

## 1. Data (tenant migration `database/migrations/tenant/2026_12_08_000001_extend_customer_accounts.php`)

| Table | Change |
|---|---|
| `customer_addresses` | + `name` (≤120, nullable), `phone` (≤20, nullable); `label` is Home / Work / Other or a short name (≤40) |
| `customers` | + `marketing_opt_in` (bool, default false), `deleted_at` (nullable: set when the account was deleted and anonymised) |

At most 20 addresses per shopper; exactly one default when there is at least one (the first one
saved becomes the default; deleting the default promotes the most recent other one).

## 2. Routes (tenant host, middleware `web` + `tenant.runtime`, signed-in shopper unless noted)

| Method | Path | Name | Notes |
|---|---|---|---|
| GET | `/account/addresses` | `storefront.addresses` | list |
| GET | `/account/addresses/new` | `storefront.addresses.create` | form |
| POST | `/account/addresses` | `storefront.addresses.store` | |
| GET | `/account/addresses/{id}/edit` | `storefront.addresses.edit` | |
| PUT | `/account/addresses/{id}` | `storefront.addresses.update` | |
| DELETE | `/account/addresses/{id}` | `storefront.addresses.destroy` | confirm dialog |
| POST | `/account/addresses/{id}/default` | `storefront.addresses.default` | |
| GET | `/account/settings` | `storefront.settings` | profile, email, password, news, delete |
| PUT | `/account/settings/profile` | `storefront.settings.profile` | `name`, `phone`, `marketing_opt_in`; error bag `profile` |
| PUT | `/account/settings/email` | `storefront.settings.email` | `email`, `current_password`; bag `email` |
| PUT | `/account/settings/password` | `storefront.settings.password` | `current_password`, `password`, `password_confirmation`; bag `password`; other sessions are signed out |
| DELETE | `/account` | `storefront.account.destroy` | `current_password`, `confirm` (must be the word DELETE); bag `delete` |
| GET | `/account/forgot-password` | `storefront.password.request` | guests |
| POST | `/account/forgot-password` | `storefront.password.email` | `email`; same answer whether or not the address has an account; throttled |
| GET | `/account/reset-password/{token}` | `storefront.password.reset` | `?email=` |
| POST | `/account/reset-password` | `storefront.password.update` | `token`, `email`, `password`, `password_confirmation`; signs the shopper in |

Address form fields: `label` (`home`/`work`/`other` radio; `label_other` text when other), `name`,
`phone`, `line_1`, `line_2`, `city`, `state` (select of `App\Shipping\IndianStates::LIST`),
`postal_code` (6 digits), `is_default` (checkbox). Passwords: at least 8 characters, not the
email address.

## 3. Views and the variables they receive (all extend `layouts.storefront` like the existing account pages)

- `storefront/partials/account-nav` (`$current`: account | orders | addresses | settings): Overview,
  Orders, Addresses, Settings, Sign out.
- `storefront/auth/account` (overview): existing + `$addressCount` (int), links to Addresses and Settings.
- `storefront/account/addresses`: `$customer`, `$addresses` (collection of `CustomerAddress`:
  `id, label, name, phone, line_1, line_2, city, state, postal_code, is_default`; default first),
  `$max` (20). Each card: label, default badge, name, lines, phone; Edit, Delete (confirm dialog),
  Make default. Empty state with "Add an address".
- `storefront/account/address-form`: `$customer`, `$address` (null = new, else the model),
  `$states` (list), `$isFirst` (bool: the first address becomes the default).
- `storefront/account/settings`: `$customer` (`name, email, phone, marketing_opt_in`), `$hasOrders`
  (bool). Four panels: Profile (name, phone, store news switch), Email (new email + current
  password), Password (current, new, confirm, with the visible rules), Delete account (danger
  panel: what happens — orders stay with the store for its records, your name, email, phone and
  addresses are removed, you are signed out — current password + type DELETE).
- `storefront/auth/forgot-password`: email field; flash `status` after sending.
- `storefront/auth/reset-password`: `$token`, `$email`; new password + confirm.
- `storefront/auth/login`: add a "Forgot your password?" link to `storefront.password.request`.
- `storefront/checkout/index`: `$addresses` (the shopper's saved addresses, default first). Above
  the delivery fields, a "Deliver to" radio list of saved addresses plus "A new address"; choosing
  one fills name, phone, address, city, state and PIN code (JS) and refreshes the quote. Without
  JS the default address is prefilled (as today). "Save this address" adds a new saved address
  when the details differ from every saved one.
- Email: `resources/views/emails/storefront-password-reset.blade.php` (markdown mail with the
  store's name and a button to the reset link, valid 60 minutes).

## 4. Ownership
- **Lead (backend)**: migration, models, `CustomerAccountService`, address/profile/password/
  delete/reset controllers and requests, routes, mail, checkout address saving, tests.
- **Helper (screens)**: designs `design/pages/store-account*.html` (overview update,
  `store-account-addresses.html`, `--empty`, `store-account-address-form.html` (+ errors),
  `store-account-settings.html` (+ errors), `store-forgot-password.html` (+ sent),
  `store-reset-password.html`, `store-checkout--saved-addresses.html`) with PNGs and README; the
  Blade views in §3 (except the mail view), their CSS (`resources/css/parts/sf-commerce.css`),
  and the checkout address-picker JS in `resources/js/storefront-checkout.js`.
