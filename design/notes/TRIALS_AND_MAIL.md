# Costs, free trial and reminder mails

## Nothing on sale loses money

- `PlanCosts` counts what a plan or add-on costs when a buyer uses all of it, and what is left of the price after GST and
  the payment fee. The numbers are the platform owner's (Platform → Plans & add-ons → Costs & free trial, setting
  `plan_costs`). The defaults are guesses, not bills.
- What would lose money cannot be switched on or saved as on sale, and AI credits cannot be sold below their cost. What is
  on already and loses money after a cost changed is listed in red on both screens. Nothing is switched off by itself.
- Sites, pictures, people, AI credits, video minutes, marketplaces and their orders need a limit in a plan that costs money.
- A price of 0 is let through. Services done by hand are not counted: they cost time.
- Who changes the plan gets unused time back, but not AI credits and video minutes that were used
  (`WalletBilling::credit`).

## Free trial

- `Trials`: a subscription with the status `trialing` and no price. Once for a person (`billing_trials`, by user and by a hash
  of the address), only for people who never paid, and it ends by itself.
- What costs money is smaller than in the plan (`Trials::CAPS`, setting `free_trial`). `PlanLimits` and `AiPlans` apply it.
- Trial credits have the source `trial:…`. They do not stand in the way of the credits of a plan that is paid later.
- Paying during a trial starts a full period at once. The days left of the trial are gone.

## Reminders

- `DripMails::RULES` are the five reminders; `mail:reminders` sends them every hour at :25. Switch, days and words are in
  the setting `drip_mails` (Platform → Mail).
- Each occasion is one row in `platform_mails` (unique), written before the mail is queued. One of these in 20 hours at
  most; a missed day is sent later if it is still true.
- Low wallet: once, then again only after there was enough in between (`closed_at`). Not in the three days after a plan was
  paid, because the wallet is often empty then.
- The reminder before a renewal used to be in `WalletBilling`. "Could not renew" and the receipt still are.

## Mail server

- `MailServer` (setting `mail_server`) replaces MAIL_* when it is on. It is applied when the mail manager is first made, so
  workers are restarted after a change. Signing in is tried before saving. The password is encrypted, never shown, and never
  sent to another server than the one it was saved for.
- Production still refuses to start without a complete MAIL_* in the settings file.

Tests: `tests/Feature/TrialAndMailTest.php`.
