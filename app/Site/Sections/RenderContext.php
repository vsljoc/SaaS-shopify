<?php

declare(strict_types=1);

namespace App\Site\Sections;

use App\Models\Tenant;
use App\Site\Catalogue\StoreCatalogue;

/**
 * Everything a section view needs besides its own settings: the site, its template and theme,
 * how to turn stored image and link values into URLs, and whether the page is being edited.
 * Stores also carry their catalogue (categories, collections, product addresses; null in
 * template demos), which resolves category, collection and product links.
 */
final class RenderContext
{
    /**
     * @param array $template  TemplateRegistry manifest (key, theme, fonts, …)
     * @param array $theme     the theme document in use (draft in previews, published otherwise)
     * @param array<int, string> $pageSlugs  page id => slug ('' is the home page)
     * @param array<int, array{url: string, srcset: string, alt: string, width: ?int, height: ?int}> $media  media id => resolved image
     * @param StoreCatalogue|null $catalogue  the store's public catalogue, loaded lazily inside the tenant
     * @param array<string, array{url: string, srcset: string, alt: string, width: ?int, height: ?int}> $assets  template pictures ("asset:<name>" values) in template demos
     */
    public function __construct(
        public readonly Tenant $site,
        public readonly array $template,
        public readonly array $theme = [],
        public readonly bool $editing = false,
        public readonly bool $preview = false,
        public readonly bool $demo = false,
        private readonly array $pageSlugs = [],
        private array $media = [],
        public readonly array $query = [],
        private readonly string $baseUrl = '',
        private readonly ?StoreCatalogue $catalogue = null,
        private readonly array $assets = [],
    ) {}

    /** Id of the published page being rendered on the live site (set by PublicSiteController). */
    private ?int $pageId = null;

    public function withPage(?int $pageId): self
    {
        $clone = clone $this;
        $clone->pageId = $pageId;

        return $clone;
    }

    /**
     * Where a section's form sends its messages (design/notes/LEADS.md), or null when it must not
     * send: the editor, previews, template demos and pages that are not a live published page.
     */
    public function leadAction(string $sectionId): ?string
    {
        if ($this->editing || $this->preview || $this->demo || $this->pageId === null) {
            return null;
        }

        return route('tenant.leads.store', ['pageId' => $this->pageId, 'sectionId' => $sectionId], false);
    }

    /** The store's catalogue, or null (websites, template demos). */
    public function catalogue(): ?StoreCatalogue
    {
        return $this->catalogue;
    }

    public function kind(): string
    {
        return (string) $this->site->site_type;
    }

    public function isStore(): bool
    {
        return $this->kind() === SectionType::KIND_STORE;
    }

    /** @param array<int, array{url: string, srcset: string, alt: string, width: ?int, height: ?int}> $media */
    public function withMedia(array $media): self
    {
        $clone = clone $this;
        $clone->media = $media + $this->media;

        return $clone;
    }

    /** Resolved image for an image field value (media id, "demo:name" or a template's "asset:name"), or null. */
    public function image(mixed $value): ?array
    {
        if (is_string($value) && str_starts_with($value, 'asset:')) {
            return $this->assets[substr($value, 6)] ?? null;
        }
        if (is_string($value) && preg_match('/^demo:([a-z0-9-]{1,60})$/', $value, $m)) {
            $url = global_asset('images/demo/'.$m[1].'.svg');

            return ['url' => $url, 'srcset' => '', 'alt' => '', 'width' => 800, 'height' => 800];
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return $this->media[(int) $value] ?? null;
        }

        return null;
    }

    /**
     * href for a link field value, or null when it points nowhere: a page that is not published,
     * a hidden category, a draft collection or an unpublished product all point nowhere.
     * Addresses on the store itself ("/shop", "/products/mug") follow siteHref().
     */
    public function href(mixed $link): ?string
    {
        if (! is_array($link)) {
            return null;
        }
        $id = is_numeric($link['id'] ?? null) ? (int) $link['id'] : 0;

        return match ($link['kind'] ?? 'none') {
            'page' => array_key_exists((int) ($link['page'] ?? 0), $this->pageSlugs)
                ? $this->baseUrl.'/'.ltrim($this->pageSlugs[(int) $link['page']], '/')
                : null,
            'url' => is_string($link['url'] ?? null) && $link['url'] !== '' ? $this->siteHref($link['url']) : null,
            'category' => ($path = $id > 0 ? $this->catalogue?->categoryPath($id) : null) !== null ? $this->siteHref($this->baseUrl.'/shop/'.$path) : null,
            'collection' => ($collection = $id > 0 ? $this->catalogue?->collection($id) : null) !== null ? $this->siteHref($this->baseUrl.'/collections/'.$collection['slug']) : null,
            'product' => ($slug = $id > 0 ? $this->catalogue?->productSlug($id) : null) !== null ? $this->siteHref($this->baseUrl.'/products/'.$slug) : null,
            default => null,
        };
    }

    /**
     * href() for a button that opens a form about one thing (a property, a room, a class): the
     * address carries ?about=<the thing>, and a Contact form there picks the matching choice or shows
     * and sends the words (App\Site\Leads\LeadForm::about). Links that leave the site stay as they are.
     */
    public function hrefAbout(mixed $link, ?string $about): ?string
    {
        $href = $this->href($link);
        $about = \App\Site\Leads\LeadForm::about($about);
        $own = is_array($link) && (($link['kind'] ?? '') === 'page' || preg_match('#^/(?!/)#', (string) ($link['url'] ?? '')));
        if ($href === null || $about === '' || ! $own) {
            return $href;
        }
        [$address, $fragment] = array_pad(explode('#', $href, 2), 2, null);

        return $address.(str_contains($address, '?') ? '&' : '?').'about='.rawurlencode($about).($fragment !== null ? '#'.$fragment : '');
    }

    /**
     * An address on the store itself ("/shop", "/search?q=…", "/products/mug") as this context can
     * open it. The live site keeps it. An owner's draft preview runs on the central host, so it
     * opens the store's real address. A template demo has no store: /shop and /search go to the
     * demo home's product section, the home page ("/", "/#about") and the template's own pages
     * ("/contact#faq"; theme '_pages') to their demo pages with the query kept, and anything else is not a link (null), never a 404 on the central host. Other URLs (https://, mailto:,
     * tel:, #anchor) are kept as they are.
     */
    public function siteHref(string $url): ?string
    {
        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return $url;
        }
        if ($this->demo) {
            $home = is_string($this->theme['_home'] ?? null) && $this->theme['_home'] !== '' ? $this->theme['_home'] : null;
            $path = (string) parse_url($url, PHP_URL_PATH);
            $fragment = (string) parse_url($url, PHP_URL_FRAGMENT);
            if ($home === null) {
                return null;
            }
            if (in_array(rtrim($path, '/'), ['/shop', '/search'], true)) {
                return $home.'#shop';
            }

            $pages = is_array($this->theme['_pages'] ?? null) ? $this->theme['_pages'] : [];
            $page = $path === '/' ? $home : ($pages[trim($path, '/')] ?? null);
            if (! is_string($page)) {
                return null;
            }
            $query = (string) parse_url($url, PHP_URL_QUERY);

            return $page.($query !== '' ? (str_contains($page, '?') ? '&' : '?').$query : '').($fragment !== '' ? '#'.$fragment : '');
        }
        if ($this->preview) {
            return $this->site->publicUrl($url);
        }

        return $url;
    }

    /**
     * URL of a path on this site ("products/mug", "shop/cloth"; '' is the home page). An owner's
     * draft preview opens the store's real address; demos keep the path as is (their views check
     * RenderContext::demo before linking).
     */
    public function pageUrl(string $slug = ''): string
    {
        $path = $this->baseUrl.'/'.ltrim($slug, '/');

        return $this->preview && ! $this->demo ? $this->site->publicUrl($path) : $path;
    }

    /**
     * A project's own page. A template demo shows the sample's page when the preview can open one
     * (theme '_work': sample slug => address), and null otherwise.
     */
    public function projectUrl(object $project): ?string
    {
        if ($this->demo) {
            $url = is_array($this->theme['_work'] ?? null) ? ($this->theme['_work'][$project->slug ?? ''] ?? null) : null;

            return is_string($url) ? $url : null;
        }

        return $this->pageUrl('work/'.$project->slug);
    }

    /**
     * Attribute that marks an element as editable in place: data-field="headline" or, inside a
     * repeatable block, data-field="blocks.2.question". Empty outside the editor.
     */
    public function edit(string $field, ?int $block = null): string
    {
        if (! $this->editing) {
            return '';
        }
        $path = $block === null ? $field : 'blocks.'.$block.'.'.$field;

        return ' data-field="'.e($path).'"';
    }
}
