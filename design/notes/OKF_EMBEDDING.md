# Public chatbot embedding — phase 6

Implemented 2026-12-24. Open **AI assistants → Embed on a website**, also available from the playground.

## Setup

1. The workspace plan needs `ai.storefront_chatbot`, `ai.deployments`, assistant/source/storage allowances, and sufficient credits. Provider keys/models must be enabled, with knowledge-processing consent.
2. Publish reviewed sources marked Public. Visitor requests always use the latest eligible published public release. Private and draft sources are excluded even if a visitor submits an `audience` field.
3. Create a deployment for an exact HTTPS origin, for example `https://www.example.com`. Set its greeting, palette, left/right position, and daily/monthly credit caps. New deployments are paused.
4. Add the displayed DNS TXT record at `_studio-chat.<host>` and click **Check DNS verification**. The value binds the deployment and its random verification challenge. HTTP localhost/127.0.0.1 may be verified without DNS only in local/testing environments. `www` and other subdomains are separate origins/deployments.
5. Enable the deployment and copy its script before `</body>` on the registered website. The Studio script/frame URLs must be publicly reachable over HTTPS; a localhost URL is not an Internet deployment.
6. Open the launcher, accept the processing notice, and ask questions. Confirm answer quality and quotations before public rollout. Uncheck Enable and save to pause. Saving invalidates existing visitor sessions; changing the origin also clears verification.

Example (use the real snippet generated in the deployment screen):

```html
<script async src="https://studio.example.com/widget/v1.js"
        data-chatbot="DEPLOYMENT_UUID" data-position="right"></script>
```

For a host Content Security Policy, allow the Studio origin in `script-src` and `frame-src`. The launcher sets inline style properties. The iframe has its own restrictive CSP and exact `frame-ancestors` origin. Ensure the reverse proxy does not add `X-Frame-Options: DENY/SAMEORIGIN` to `/widget/{deployment}`, or override the frame CSP. Keep restrictive framing policies on management pages. The loader/frame paths currently assume Studio is served at the URL root.

## Runtime and billing

- A versioned static loader creates an isolated iframe on the Studio origin. Parent/iframe messages check exact origin, source window, type, and deployment ID. The launcher stays closable if the frame fails. Layout fits narrow/mobile viewports; three palettes, keyboard close/focus states and accessible labels are included.
- The iframe API uses `credentials: omit`, no session/CSRF cookies, and no cross-origin CORS access. Public endpoints separately enforce the Studio Origin header, explicit visitor consent on session creation, and encrypted deployment/session-scoped bearer tokens. Admin routes retain normal authentication/CSRF protections. Tokens live only in page memory.
- Sessions last 60 minutes, permit 20 questions, and are revoked by deployment edits/removal, expiry, plan loss or assistant suspension. Questions are independent; prior messages are not provider context. Visible history is bounded to 20 groups and disappears on reset/navigation.
- Origin/DNS checks restrict browsers and establish the manager's domain control. They do not authenticate visitors or defeat forged non-browser requests. Never treat the public deployment ID as a secret. No visitor uploads, website edits, private account/order tools or provider keys are exposed.
- The shared grounded-answer service validates exact source quotations, checks permissions/knowledge before fallback and settlement, and reuses the shared provider client/credit ledger. Public responses contain only answer status, answer text and citation titles/quotes. Model IDs, prices, balances and internal source IDs stay server-side.
- Billing uses the deployment workspace, platform model defaults and its allowed model group. The workspace owner is retained internally as billing attribution; the UI/CSV labels the actor Website visitor and records deployment ID. Individual authenticated-user discounts never apply to anonymous traffic.
- Credit reservations and budget admission run under the workspace row lock. Caps include in-flight requests, including those spanning a period boundary. Duplicate logical requests cannot charge twice; retries are bound to visitor session and current knowledge. Failures release reserved credits.
- Failed requests conservatively consume their maximum estimate against deployment/workspace spending allowances (but do not deduct credits), reducing the cost of repeated failing provider calls. Successful requests count actual charged credits. Platform provider budgets/invoice reconciliation remain separate hardening work.

## Default limits and operation

`config/ai_widget.php` defines finite platform ceilings: 100 credits/workspace/day, 1,000/month, 5/request, two concurrent visitor requests/workspace. Deployment defaults are 10/day and 100/month, editable within the ceilings. Caps reset at day/month boundaries in `config('app.timezone')`. A single question can be rejected when its conservative fallback reservation exceeds the remaining cap even if its eventual charge might be lower.

Rate limits: five questions/session/minute, 30/deployment/minute, 60/workspace/minute, plus the route's shared 20 API requests/IP/minute. Session creation is bounded to 300/workspace/hour. Use a shared cache backend and correct trusted proxy configuration for multi-node production. Add edge/WAF bot protection and operational monitoring before broad traffic.

Deployment slots count stored deployments, including paused records, to bound resource creation. On downgrade, the oldest records within the new allowance remain eligible; others stop serving without deletion. Remove unused records to free slots. A manager can still pause or remove records after plan loss. A configurable grace/selection workflow remains future work.

Migration: `2026_12_23_000004_create_ai_deployments.php`. Publish `public/widget/v1.js`, `frame-v1.js` and `frame-v1.css` with the app; these are static assets, not Vite inputs. Rebuild the platform assets normally. Run Laravel's scheduler:

- `ai:recover-reservations`: release abandoned credit holds.
- `ai:expire-playground`: also removes visitor encrypted retry results older than 24 hours, retaining financial totals.
- `ai:expire-widget-sessions`: deletes expired bearer-session records hourly.

Original questions are not persisted by the service. Retry answers are encrypted; source changes block replay, and expired sessions cannot retrieve results. Cleanup runs hourly, so physical deletion can lag the 24-hour threshold by up to an hour. Existing backup retention is separate. Exclude bodies, bearer tokens and provider payloads from proxy/APM logs. Provider retention follows provider/account terms; OpenAI requests set `store: false`.

Set `AI_WIDGET_ENABLED=false` and refresh config caches for a platform-wide shutdown. Deployment-level pause is immediate. No deployment or real provider was enabled by this implementation.

## Validation and remaining gates

70 isolated SQLite tests passed (382 assertions), including existing AI/editor regressions and new visitor/DNS/budget/transport tests. Real middleware tests confirm no cookies are set and error details are redacted. Both widget scripts pass Node syntax checks. Tests fake provider HTTP and DNS responses; they do not spend real provider credits or contact customer domains.

Browser automation still fails to start on this Windows host, so visual cross-origin/mobile verification remains outstanding. Live-provider smoke tests, real DNS propagation, PostgreSQL concurrent/load testing and the existing provider-account spending/reconciliation hardening remain rollout gates. Multi-turn context, streaming, inline embedding, analytics/conversation management, dedicated widget-origin deployment and generalized editor generation are future extensions.
