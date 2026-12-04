<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\Tenant;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteThemeRepository;
use App\Site\Catalogue\StoreCatalogue;
use App\Site\Sections\RenderContext;
use Illuminate\Http\Request;
use Throwable;

/**
 * The one place a RenderContext is built: the site, its template manifest (accent applied), the
 * theme document in use, which pages links may point to and where those links go.
 *
 *   forPublic()   live site, inside the tenant: published theme, published visible pages, links
 *                 relative to the site host ('/about').
 *   forPreview()  owner's draft preview on the central host, inside the tenant: draft theme, every
 *                 page; page links open that page's preview (/sites/{id}/preview/{pageId}). Other
 *                 addresses on the store (url links such as /shop, catalogue links,
 *                 $ctx->pageUrl()) open the store's real address (Tenant::publicUrl).
 *   forDemo()     template demo on the central host: base URL '', page slugs as given. /shop and
 *                 /search go to the demo home's product section (theme '_home' + #shop); other
 *                 addresses on the store are not links (RenderContext::siteHref).
 */
final class SiteRenderContextFactory
{
    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly SitePresets $presets,
        private readonly SiteThemeRepository $themes,
        private readonly SitePageRepository $pages,
    ) {}

    /** Call inside the site's tenant context. */
    public function forPublic(Tenant $site, ?Request $request = null): RenderContext
    {
        $hasPages = $this->hasPageBuilder();
        $theme = ($hasPages ? $this->publishedTheme() : null) ?? $this->defaultTheme($site);
        $slugs = $hasPages ? $this->pages->publishedSlugMapForCurrentTenant() : [];

        return $this->make($site, $theme, $slugs, query: $this->query($request));
    }

    /** Call inside the site's tenant context. $theme is the draft theme document. */
    public function forPreview(Tenant $site, array $theme, bool $editing = false, ?Request $request = null): RenderContext
    {
        $slugs = [];
        foreach ($this->pages->slugMapForCurrentTenant() as $id => $slug) {
            $slugs[$id] = ltrim((string) parse_url(route('sites.preview', ['tenantId' => $site->getKey(), 'pageId' => $id]), PHP_URL_PATH), '/');
        }
        // Render hint (never stored): the header's home link opens the home page's preview.
        $theme['_home'] = (string) parse_url(route('sites.preview', ['tenantId' => $site->getKey()]), PHP_URL_PATH);

        return $this->make($site, $theme, $slugs, editing: $editing, preview: true, query: $this->query($request));
    }

    /**
     * A template demo. $pageSlugs maps the preset's page ids to the paths their links should open
     * (e.g. "templates/{key}/preview?page=about"); the base URL is ''.
     *
     * $assets are the template's pictures (TemplateAssets::resolve) and $samples its preview
     * products and projects (null: the built-in samples of its style, TemplateDemo).
     *
     * @param  array<int, string>  $pageSlugs
     */
    public function forDemo(Tenant $site, array $theme, array $pageSlugs = [], array $query = [], array $assets = [], ?array $samples = null): RenderContext
    {
        return $this->make($site, $theme, $pageSlugs, demo: true, query: $query, assets: $assets, samples: $samples);
    }

    /** @param array<int, string> $pageSlugs */
    public function make(
        Tenant $site,
        array $theme,
        array $pageSlugs = [],
        bool $editing = false,
        bool $preview = false,
        bool $demo = false,
        array $query = [],
        string $baseUrl = '',
        array $assets = [],
        ?array $samples = null,
    ): RenderContext {
        $kind = (string) $site->site_type;
        $template = $this->templates->forContent($theme, $kind)
            ?? $this->templates->get((string) array_key_first($this->templates->allFor($kind)), $kind)
            ?? throw new \InvalidArgumentException('No template for this kind of site.');
        if ($samples !== null) {
            $template['samples'] = $samples;
        }
        // A store rendered inside its own tenant resolves category, collection and product links
        // from its catalogue (loaded on first use, once per render context).
        $catalogue = ! $demo && $kind === 'ecommerce' && tenancy()->initialized
            && (string) tenancy()->tenant?->getTenantKey() === (string) $site->getKey()
            ? StoreCatalogue::current() : null;

        return new RenderContext(
            site: $site,
            template: $template,
            theme: $theme,
            editing: $editing,
            preview: $preview,
            demo: $demo,
            pageSlugs: $pageSlugs,
            media: [],
            query: $query,
            baseUrl: $baseUrl,
            catalogue: $catalogue,
            assets: $assets,
        );
    }

    /** The minimal preset's theme with the site's name, for sites with no theme yet. */
    public function defaultTheme(Tenant $site): array
    {
        $kind = (string) $site->site_type;
        $key = is_string($site->template_key ?? null) && $this->templates->get($site->template_key, $kind)
            ? $site->template_key : (string) array_key_first($this->templates->allFor($kind));
        $theme = $this->presets->minimal($key, $kind, ['brand' => (string) $site->store_name])['theme'];

        return app(PresetInstaller::class)->remapTheme($theme, []);
    }

    /** Draft theme of the current tenant, or the default one. Call inside the tenant context. */
    public function draftTheme(Tenant $site): array
    {
        $document = $this->hasPageBuilder() ? $this->themes->readCurrentTenant() : [];

        return is_array($document['draft'] ?? null) ? $document['draft'] : $this->defaultTheme($site);
    }

    /** Request query values a section may read (strings only, bounded). */
    private function query(?Request $request): array
    {
        if (! $request) {
            return [];
        }
        $out = [];
        foreach ($request->query() as $key => $value) {
            if (is_string($key) && preg_match('/^[a-z0-9_]{1,40}$/', $key) && is_string($value)) {
                $out[$key] = mb_substr($value, 0, 200);
            }
            if (count($out) >= 20) {
                break;
            }
        }

        return $out;
    }

    private function publishedTheme(): ?array
    {
        $document = $this->themes->readCurrentTenant();

        return is_array($document['published'] ?? null) ? $document['published'] : null;
    }


    private function hasPageBuilder(): bool
    {
        try {
            return $this->pages->tablesExistForCurrentTenant();
        } catch (Throwable) {
            return false;
        }
    }
}
