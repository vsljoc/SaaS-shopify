# The platform's own website

Sales, offer and landing pages of the platform itself are made in the page builder, like a customer's site, and
answer on the platform's own address. `App\Services\OwnSite` holds which site that is (`platform_settings`, key `own_site`).

- **Screen:** Platform console → Website (`/platform/website`, `PlatformWebsiteController`, gate `manage-templates`): set it up,
  see which drafts wait, preview them, **Put live**, and choose whose home page visitors get.
- **Addresses:** `/{slug}` on the platform's address shows a published page of the site (`PublicSiteController::page`).
  `/` shows its home page only while that is switched on; if it is not published or fails to draw, the hand-written
  `home.blade.php` is shown. Page addresses cannot collide with the tool's own routes (`PageSlugs`).
- **Forms** of those pages post to `/forms/…` on the platform's address (`InitializeSiteOrOwn`); the leads arrive in the site's inbox.
- **Links:** `Tenant::publicUrl()` gives the platform's address for this site. Its working address (`studio-site.<domain>`)
  still opens, and names the platform's address as canonical.
- **Ordinary rights do not reach it.** In the AI connector it is nobody's site (`McpSession::reaches`).

## Search engines (every live site)

`partials/site-seo.blade.php`, included by `layouts/storefront` on pages that may be indexed: canonical address, Open Graph
and Twitter tags (the share picture is the first picture of the page), and on the home page a `WebSite` entry.
`/sitemap.xml` (`SitemapController`) lists the published, visible pages of the host: a customer's site, or the platform's
home page plus its own website. `robots.txt` is a static file that nginx serves, so it names no sitemap.

## An AI app of a super admin: drafts only

Right `platform:design` (`McpKeys::PLATFORM`). Only a super admin with a verified address can tick it, it also needs
"Make and edit sites", and it is asked again at every request (`McpSession::can`).

| With it | How |
|---|---|
| Reach the own website and the workspaces of gallery templates | `McpSession::site()`, listed apart by `list_sites` (`platform_sites`) |
| Start the own website, a new gallery template (5 a day), or the workspace of a template | `Mcp/Tools/Platform/*` |
| Write pages, design, search title and description there | the ordinary site tools |
| **Never** publish there, change title, address, visibility or search text of a live page, or delete a live page | `McpSession::mayPublish()` is false for these sites whatever the key may do elsewhere |
| **Never** release a template version or show it in the gallery | no tool; Platform → Templates |

A person puts the own website live on the Website screen or in the editor, and a template by publishing its workspace
and pressing Release. Tests: `tests/Feature/Mcp/McpPlatformDesignTest.php`.
