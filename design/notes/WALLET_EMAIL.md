# Wallet and site email operations

## Wallet

- A wallet belongs to a user across all their sites and holds INR only. Amounts are stored in paise.
- A new wallet has no security hold. Super admins can set one for an individual user in Platform wallet review; the screens mention a hold only when there is one.
- A user can add ₹100–₹1,00,000 through Razorpay. A verified `payment.captured` webhook credits a matching order and amount once. Browser callbacks never credit a wallet.
- An ordinary withdrawal can use only the balance above the security hold. Requesting one reserves the amount immediately. A rejected request restores it; an approved request remains reserved until an admin records the payout as paid.
- A closure request reserves the whole remaining balance, including the hold. An admin must review the closure and make the payout manually. The request closes the wallet to new deposits and withdrawals unless rejected. Site or account deletion is a separate administrative action.
- Configure `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, and `RAZORPAY_WEBHOOK_SECRET` and register `/webhooks/platform/razorpay` with Razorpay before taking real deposits. The local development environment currently has no Razorpay credentials.

## Site email

- Site managers choose Studio email or their own SMTP in the site's Email settings. Custom SMTP credentials are encrypted in the central database; the password is never displayed after saving.
- The switch controls lead and booking notifications. Password reset messages remain enabled so visitors can recover access.
- The platform email transport is configured by `MAIL_*` environment values. With `MAIL_MAILER=log`, messages are written to the application log instead of sent.
- Super admins receive throttled alerts for HTTP 403, 419, 429 and server errors, plus suspicious webhook and scanner requests. Alert emails exclude request bodies, query strings, headers and exception messages. Configure the platform mail transport for actual delivery.
