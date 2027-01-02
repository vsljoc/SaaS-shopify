# Plans, add-ons and paying

What a limit does is in PLAN_LIMITS.md. This is about selling: Platform → Plans & add-ons for the platform owner, and
`/billing/checkout` for buyers.

## Plans

- A plan is a code with versions. Only one version is on sale (`BillingPlanRepository::alone`).
- **On / off** is the switch in the list. Off means nobody new can buy it. Who has it keeps it, and it still renews at
  the price of their version.
- **Edit**: a plan nobody ever bought changes in place, and so do name, text and "Recommended" of any plan. New prices or
  limits for a plan somebody bought become the next version; its buyers keep the old one.
- **Copy** is switched off and gets the code `…-copy`.
- **Delete** is refused while a site has any version. A plan that was bought once only goes out of sight (`deleted_at`),
  because receipts name it.
- `FeatureCatalog::WORKS` lists the features the tool really checks. Only those are shown to buyers and sold as
  add-ons. Add a key there in the same change that starts checking it.
- "Add the suggested ones" (`SuggestedPlans`) adds twelve plans and eight add-ons, switched off.
- What would lose money cannot go on sale: TRIALS_AND_MAIL.md.

## Add-ons

More of one thing a plan limits, something switched on, or a service done by hand (no `feature_key`).

- They need a plan, end with its period and renew with it. Bought in the middle of a period they cost their part of it.
- What somebody bought is a copy with its own price and size (`billing_workspace_addons`), so editing, switching off or
  deleting an add-on changes nothing for them.
- `AiPlans::limit()` and `PlanLimits` add them to the plan's limit. A feature that is on or off counts as on.
- A service is paid once or with the plan. The platform owner gets an email, and it waits under "To do for customers".

## The plans page

- Its own layout (`layouts/pay.blade.php`) with one small stylesheet and one small script. It must stay free of the admin
  menu and its alerts: they take most of the time of every other screen.
- All prices come with the page, so choosing costs no request. `resources/js/checkout.js` counts the way
  `WalletBilling::quote()` does. **Change both together.** The server counts again, and takes only the amount the buyer
  saw; otherwise the page gets new numbers and asks them to press again.
- Unused time is counted in started hours, and the amount of an hour ago is accepted too.

## Paying

1. `PlanCheckout::start()` makes the quote. Enough money in the wallet: paid at once.
2. Otherwise a Razorpay order for exactly what is missing (₹1 at least), and a row in `billing_checkouts` with the quote.
3. The payment becomes a wallet deposit. Then `finish()` carries the order out. Two things lead there: the buyer's browser
   (signature checked, and the payment asked for at Razorpay) and the webhook `payment.captured`. The reference makes
   sure it happens once.
4. If the order cannot be carried out any more, the money stays in the wallet and the page says so.

Needs `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET` and `RAZORPAY_WEBHOOK_SECRET` on the server, and the webhook
`/webhooks/platform/razorpay` for `payment.captured`. Without them only the wallet can pay, and the page says so.

## Not done

- Renewals come from the wallet only. There is no automatic charge of a card or UPI.
- Receipts have no GST.
- Prices in dollars are stored but nobody can pay in dollars yet.

Tests: `BillingWalletTest`, `BillingCheckoutTest`, `PlanShelfTest` (all SQLite, set up by `Tests\Concerns\MakesBilling`).
