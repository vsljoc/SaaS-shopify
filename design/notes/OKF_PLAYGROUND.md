# Published-knowledge chatbot playground

Implemented 2026-12-23. Open **AI assistants → Playground**, or **Manage knowledge → Test in playground**.

## Enable and test

1. Enable `ai.storefront_chatbot` on the workspace plan, with assistant/source/storage allowances. Grant or purchase sufficient AI credits.
2. In Super admin → AI, enable a provider and model. Explicitly enable the new **questions and published knowledge excerpts** consent checkbox for every primary/fallback credential. Existing editor consent does not enable knowledge processing automatically.
3. Upload sources, review each version and publish a release. Mark visitor-safe sources Public. Editor-only sources stay excluded from visitor tests.
4. Open Playground. Choose visitor mode (default) or private editor mode. Enter a question, confirm provider processing, and estimate its maximum credit charge. Estimates do not call providers or charge credits.
5. Send the test within five minutes. Review the answer, source quotations, model, time and actual credits. The header balance refreshes and AI Usage records the operation and assistant ID.

Migration: `2026_12_23_000003_add_ai_playground.php`. Run normal Laravel migrations and rebuild Vite assets during deployment. Keep the Laravel scheduler running; `ai:expire-playground` removes encrypted retry results older than 24 hours hourly. Billing totals remain. The original question is not persisted by this service. Application/APM request-body logging must exclude playground endpoints and provider payloads; provider retention is governed by the selected provider/account. OpenAI calls set `store: false`.

## Flow and boundaries

- Authenticated workspace owners/admins and super admins only; no visitor endpoint or script embed is exposed yet.
- Each question is independent. The page retains up to 20 answers in memory, with no localStorage. Clearing/leaving removes the visible session; switching audience clears visible results. Clearing is not a server-side deletion request. Encrypted retry results expire separately.
- Retrieval searches eligible sources in the current published manifest. It uses up to 12 significant question tokens, 32 candidate documents and six excerpts, each at most 2,400 UTF-8 bytes. It does not read drafts or fetch source links. No match returns an insufficient-information answer at zero cost and without any provider call.
- Keyword matching is a bounded initial implementation; it may miss synonyms, multilingual equivalents or facts outside selected excerpts. It is not semantic search. Improve documents with clear titles and FAQs; evaluate real questions before deployment.
- Estimates bind user, assistant, audience, question, release/revision, exact selected context, routing and rates. Expired/stale estimates require review again. Credits reserve the most expensive eligible fallback bound; actual charge is capped to that reservation. Failed attempts are absorbed by the platform.
- The existing provider client handles OpenAI Responses structured output and Anthropic tool-shaped output. The forced tool is an output container only; nothing executes. Models must support the configured schema/output mode. At most three eligible models are attempted; transport/rate-limit/server failures can fall back. Refusals or malformed/unsupported answers fail closed.
- Questions/source text are treated as untrusted data. Answers require known source IDs and exact quotations from supplied excerpts. Titles/quotes are returned from server-approved sources and rendered as text. Exact quotes demonstrate provenance, not semantic proof of every generated claim; human evaluation remains necessary.
- Public mode filters both the published version audience and the source's current audience. Provider consent and current knowledge are checked before each provider attempt. Knowledge/permissions/plan eligibility are checked again before settlement. Revocations and changes invalidate cached replay. Data already transmitted or displayed cannot be recalled.
- One stable request ID survives a network retry, preventing duplicate billing/provider calls. Results are encrypted at rest for retry and hidden after 24 hours, even before scheduled physical cleanup. No source or answer text is included in billing exports.

## Validation and remaining work

Feature tests use isolated SQLite and fake provider HTTP responses. They cover successful citations and one-time charging, private/draft exclusion, no-evidence abstention, invalid citations, consent, plan/workspace access, changed pricing, revocation during generation/replay, provider fallback, insufficient credits, retention, and rendered views. Existing AI/editor/unit tests remain part of the regression run. Local validation passed 61 tests (293 assertions), the Vite production build, view compilation and route registration; the additive migration is applied locally.

Live provider smoke tests, PostgreSQL concurrent-request/load tests and visual browser/device checks are separate deployment gates. Browser automation currently fails to start on this Windows host. This playground phase does not add persistent conversations, multi-turn context, streaming, or editor content generation. Public visitor sessions and embed scripts are now implemented in phase 6; see OKF_EMBEDDING.md. Provider spending budgets and other previously documented production hardening remain outstanding.

Provider references: [OpenAI structured outputs](https://developers.openai.com/api/docs/guides/structured-outputs) and [Anthropic tool definitions](https://platform.claude.com/docs/en/agents-and-tools/tool-use/define-tools). These document output formats; source authorization and billing are enforced locally.
