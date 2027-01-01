# Connect AI: the MCP server for customers

A customer connects their own AI app (Claude, Claude Code, Cursor, VS Code…) and lets it build and edit their own
sites and templates. Orders, inventory and wallet can only be read.

- Address: `POST /mcp` on the platform's own domain (`api.mcp`), Streamable HTTP, package `laravel/mcp`.
- Two ways in: **sign-in** (OAuth 2.1, below) and **keys** for apps or scripts that cannot sign in. Both are a row of `mcp_keys` with the same limits.
- Screen: **Connect AI** in the account menu (`/connect-ai`, `McpController`): set-up steps, connected apps, keys, own templates, last use.
- Switch: tool `mcp` under Platform → Sidebar & tools. It **starts off**. Off = the address, sign-in and the screen answer 404.

## Who can do what

A key or connected app belongs to one person and never does more than that person.

| Rule | Where |
|---|---|
| Only `Authorization: Bearer` with a key or token; no cookie, session or key in the address | `Http/Middleware/McpKey.php` |
| Only SHA-256 hashes of keys, codes and tokens are stored; a key is shown once; making a key and approving an app need the password | `Services/Mcp/McpKeys.php`, `McpSignIn.php`, `Controllers/Concerns/ChecksMcpRights.php` |
| Access ends after 7 to 365 days, when removed, when the password changes, or without a verified email address | `McpKeys::session()` |
| Every site comes from `McpSession::site()`: own workspaces as owner or admin, and only the chosen sites of a limited key. "Not yours" and "does not exist" get the same answer | `Services/Mcp/McpSession.php` |
| Super admins reach only their own sites. The platform's own website and template workspaces open only with the right `platform:design`, and only for drafts (design/notes/OWN_SITE.md) | `McpSession` |
| Tools without the right, or of a switched off platform tool, are not listed and cannot be called | `Mcp/Tools/AccountTool.php` |
| Buyers' names, contact details, addresses and notes need their own right (`orders:customers`) | `Mcp/Tools/Records/*Order*.php` |
| Payout details, payment keys, marketplace keys and custom code are not reachable by any tool | – |
| Pictures: https on port 443, public addresses only, pinned while fetching, 10 MB, 60 an hour | `Services/Mcp/PictureDownload.php` |
| 120 requests a minute for a key or app, 1200 for an address, 20 wrong keys in 10 minutes, 1 MB a request, 5 new sites a day. Hosted AI apps share a few addresses, so a wrong key never stops a working one | `McpKey`, `CreateSite` |
| Every use is written down (tool, site, result, address; no content) and kept 90 days (`mcp:prune`) | `mcp_activity` |

Text typed by shoppers comes back from some tools. The server tells the AI app to treat it as information and never as
instructions. That lowers the risk but cannot rule it out, which is why publishing is a right of its own and is
not ticked in a new key.

## Sign-in

`Services/Mcp/McpSignIn` follows the authorization part of the MCP standard. It is our own small server instead of Laravel
Passport, because the person picks rights and sites while approving, access has to stop at once, and Passport needs key files
that the deploy does not make.

1. `/mcp` answers 401 and names `/.well-known/oauth-protected-resource/mcp`, which leads to `/.well-known/oauth-authorization-server` (`McpTokenController`).
2. The app says who it is (`McpClients`): the address of its published details (Client ID Metadata Document, as Claude does; fetched by `PublicFetch`, only for a signed-in person), or an id from `POST /oauth/register`. There are no app passwords.
3. The person signs in and approves on `/oauth/authorize` (`McpSignInController`): rights, sites, duration, password. The page names the app and where the access goes, and cannot be shown in a frame.
4. The app trades the code for tokens at `POST /oauth/token`.

| Rule | Value |
|---|---|
| PKCE with S256 | always |
| Return address | exactly one the app published or registered: https, this computer (any port), or the Cursor and VS Code apps. A wrong request shows a page with a link and is never sent on by itself |
| Rights | what the app asked for **and** the person left ticked. Publishing, customers, orders, inventory and wallet are not ticked at first |
| Code | 5 minutes, once. Used twice: the connection it made ends |
| Access token | 1 hour, only for `/mcp` |
| Refresh token | new at every use. An old one used again after a minute ends the connection. Never lasts longer than the person chose |
| Connected apps | up to 20 for a person. `POST /oauth/revoke` or *Remove* ends one at once |

**nginx:** `/.well-known/` must reach Laravel. `deploy/hosterdaddy/nginx.conf` has the rule, but a deploy does not copy that
file: a server set up before needs it by hand (`deploy/hosterdaddy/README.md`, "Sign-in for AI apps"). Without it keys work and sign-in does not.

## Drafts and live pages

Sections and design are drafts until published. A page's title, address, visibility and search text have no draft
(the same as in the editor), so on a live page they need `sites:publish`, and so does deleting it.

## Own templates

`user_templates` holds the same portable document as a gallery release (`Site/PortablePreset`), owned by one person.
`Services/UserTemplateService` copies a gallery template, a site or another own template, and changes the copy. Pictures
are copied to a folder of the template (`u_<uuid>`). It is used through `createTenant(['user_template_id' => …])` and
`SiteTemplateApplyService::applyOwn()`. Hotel templates cannot be copied: they need the hotel's own data.

## Adding a tool

1. A class in `app/Mcp/Tools/…` that extends `AccountTool`, with `SCOPES` and, when it belongs to one, `SWITCH`. List it in `SiteBuilderServer`.
2. Take the site from `$this->site($input)` and call the service the screen uses, with `$this->session()->user`.
3. Orders, stock, wallet and products stay read only: `McpKeysTest::test_records_are_read_only` fails otherwise.
4. Add it to the list in `McpKeysTest::test_nobody_reaches_another_persons_sites` when it takes a `site_id`.

## Not covered

- Changing the rights of a connected app. Remove it and connect it again.
- Apps that run inside a web page of another site: requests with a foreign `Origin` are refused.
- Two people (or a person and an AI app) changing the same page at the same moment: the last one to save wins, as in the editor.
