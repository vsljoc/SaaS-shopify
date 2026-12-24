# Editor AI

Updated 2026-12-23: the provider registry, metering, and setup now live at `/platform/ai`; see [AI platform operations](AI_PLATFORM_OPERATIONS.md). The old settings route redirects there. The details below describe the original single-key implementation and its unchanged narrow action scope; the new gateway supports consented OpenAI/Anthropic fallback and workspace credits. Legacy keys require explicit import and price review.

- A verified super admin configures the OpenAI API key and model at Platform → Editor AI. The key is encrypted in `platform_settings`; the page shows only whether a key is saved. Removing it disables AI.
- Enabling requires an explicit admin consent switch. The editor tells users that submitting a request sends its text to OpenAI. The request uses the Responses API with `store: false` and a limited output size.
- The only implemented AI action is proposing a new header menu link to an existing page. The model receives the submitted text, not the site's page list, page content, theme, user identity, or other tenant data. Page names returned by the model are matched locally against the current site's pages.
- The model cannot write to the site. The user reviews the proposed label and page, then applies it to the current site's draft through the editor's existing validated save route. Publishing is a separate user action.
- The plan endpoint checks site management permission and has a per-minute rate limit. API errors and invalid model output return generic messages; the key and raw provider response are not shown to the user.
- A ChatGPT subscription does not provide an API key. Use an OpenAI Platform API key with billing configured.
