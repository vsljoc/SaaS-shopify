# Security test matrix

| Scenario | Baseline | Required proof |
| --- | --- | --- |
| Anonymous provisioning | Route inspection found missing auth | GET and POST rejected before database work |
| Wrong role or site | Request authorize returned true | Direct request denied for a different owner and unprivileged account |
| Host boundary | Central routes lacked host restrictions | Unknown and tenant hosts cannot access central provisioning |
| Tenant identifiers | Store name influenced schema SQL | Internally generated identifier and canonical, unique domain |
| Context cleanup | Teardown followed the migration call | Inject failure and verify the next operation uses its own context |
| Two-tenant data separation | No baseline test | Same table and row keys resolve to each tenant's own data |
| Retry after failure | No baseline state machine | Retry converges without duplicate domains or destructive recreation |

ProvisioningAccessTest now verifies authenticated central-host access across four endpoints and denies unverified accounts, guests and other roles. FailedLoginAuditTest checks which fields appear in the failed-login event and verifies throttling across differently cased email inputs.

The full disposable PostgreSQL test run on 2026-11-30 passed 30 tests and 190 assertions. Existing legacy tenant schemas remain an outstanding recovery task.

The local live E-commerce provisioning request completed through the HTTP form and database queue. The created tenant reached active state with one domain and a distinct UUID-derived schema. Legacy records with null status remain blocked by the active-tenant middleware. Dynamic Website provisioning and two-tenant isolation passed in the disposable PostgreSQL test suite.

The Phase 2 membership test covers owner/admin/staff/nonmember site visibility, management denial, and immediate revocation after a membership row is removed. The provisioning test also checks policy access while tenant context is initialized. Public registration ignores submitted privileged roles, and unverified accounts cannot provision.

The invitation test denies nonowners and forbidden `owner` role assignment, confirms no visibility before acceptance, rejects the wrong recipient, accepts the matching verified account once, and rejects replay. The browser confirmed the verification and acceptance journey using local log mail.

Member removal tests protect the owner membership and immediately remove a revoked member's site visibility. The browser confirmed the revoked account receives 404 on the former site's status URL.

Platform webhook inbox tests verify Stripe and Razorpay signatures over raw bytes, duplicate delivery, conflicting payload under one event ID, missing secret and wrong central host. These tests prove intake authentication and deduplication only; payment activation and provider reconciliation remain unimplemented.
