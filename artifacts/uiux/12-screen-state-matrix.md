# Screen state matrix

Prototype content in this package is illustrative. These previews do not save data or perform a payment.

| Screen group | Loading | Empty | Validation or access | Success | Failure |
| --- | --- | --- | --- | --- | --- |
| Marketing and authentication | Form pending | No saved session | Invalid fields, unverified account | Session established | Generic sign-in error |
| Onboarding | Checking slug or plan | No category or site | Reserved slug, unavailable plan | Step saved | Retry without losing completed steps |
| Customer admin | Table skeleton | No site, product, page or order | Permission or entitlement denied | Server confirms saved change | Retry with stable input |
| Super-admin | Metric skeleton | No records in period | Scoped permission denied | Audited action confirmation | Incident reference |
| E-commerce storefront | Product placeholders | No published products | Invalid variant or unavailable stock | Order confirmation after provider verification | Payment pending or failed |
| Dynamic Website | Page shell | No published page | Unavailable route | Published snapshot | Safe unavailable state |
| All screens | Respect reduced motion | Explain next action | Associate errors with fields | Announce status to assistive tech | Preserve focus and provide recovery |

## Prototype coverage

The public, onboarding, customer-admin, super-admin, E-commerce storefront and Dynamic Website previews link their primary navigation and showcase state examples. Four standalone template files represent the initial catalog. The HTML prototype pages are not evidence that Laravel routes, payment operations or persistence exist.
