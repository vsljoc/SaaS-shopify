<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteProductRepository;
use App\Repositories\SiteProjectRepository;
use App\Models\SiteProduct;
use App\Site\Catalogue\CataloguePicker;
use App\Support\SiteContent;
use App\Site\Sections\Registry;
use App\Site\SiteRenderContextFactory;
use App\Site\TemplateRegistry;
use App\Support\CanonicalJson;
use App\Support\SiteAccess;
use App\Support\TenantScope;

/**
 * Everything the editor needs to start: the site, its pages with their publish state, the draft
 * theme, the section library for this kind of site, accent presets, templates and the API URLs.
 * The same document is served by GET /sites/{id}/editor/state and embedded in the editor page.
 */
class SiteEditorService
{
    public function __construct(
        private readonly SitePageRepository $pages,
        private readonly SitePageService $pageService,
        private readonly SiteRenderContextFactory $contexts,
        private readonly Registry $registry,
        private readonly TemplateRegistry $templates,
        private readonly SiteProjectRepository $projects,
        private readonly SiteProductRepository $products,
        private readonly ToolSwitches $tools,
    ) {}

    public function state(User $actor, Tenant $site): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $kind = (string) $site->site_type;
        $snapshot = TenantScope::run($site, function () use ($site, $kind): array {
            $snapshot = $this->pages->snapshot($site);
            $snapshot['draft'] = is_array($snapshot['theme']['draft'] ?? null) ? $snapshot['theme']['draft'] : $this->contexts->defaultTheme($site);
            $snapshot['media'] = $this->pageService->mediaFor([], $snapshot['draft']);
            $snapshot['projects'] = $kind === 'dynamic_website' ? $this->projects->pickerForCurrentTenant() : [];
            // Stores: every category and collection, for link pickers and catalogue fields.
            $snapshot['catalogue'] = $kind === 'ecommerce' ? CataloguePicker::forCurrentTenant() : ['categories' => [], 'collections' => []];
            $snapshot['template_undo'] = app(SiteTemplateApplyService::class)->undoInfoForCurrentTenant();

            return $snapshot;
        });
        $document = $snapshot['theme'];
        $published = is_array($document['published'] ?? null) ? $document['published'] : null;
        $themeStatus = $published === null ? 'draft' : (CanonicalJson::same($snapshot['draft'], $published) ? 'live' : 'changed');
        $template = $this->templates->forContent($snapshot['draft'], $kind)
            ?? $this->templates->get((string) array_key_first($this->templates->allFor($kind)), $kind);
        $presets = [];
        foreach (array_keys($this->registry->forKind($kind)) as $key) {
            $presets[$key] = $this->registry->make($key);
        }

        return [
            'site' => [
                'id' => $site->id,
                'name' => $site->store_name,
                'kind' => $kind,
                'host' => $site->platform_host,
                'url' => $site->publicUrl('/'),
                'template_key' => $snapshot['draft']['template_key'] ?? null,
            ],
            'pages' => $snapshot['pages']->map(fn (SitePage $page): array => $this->pageService->summary($site, $page))->values()->all(),
            'theme' => $snapshot['draft'],
            'theme_status' => $themeStatus,
            'theme_saved_at' => $document['draft_saved_at'] ?? null,
            'published_at' => $document['published_at'] ?? null,
            // A Booking section that is already on a page can still be edited while booking is switched off, but not added.
            'definitions' => array_map(fn (array $d): array => $d['key'] === 'booking' && ! ($this->tools->on('calendar') && $this->tools->on('connections'))
                ? $d + ['off' => true] : $d, $this->registry->definitions($kind)),
            // A new section of each type, with its defaults, ready to insert.
            'presets' => (object) $presets,
            // The current template's colours with the chosen accent applied.
            'template_theme' => array_intersect_key($template['theme'] ?? [], array_flip(['canvas', 'ink', 'accent', 'surface'])),
            'projects' => $snapshot['projects'],
            'categories' => $snapshot['catalogue']['categories'],
            'collections' => $snapshot['catalogue']['collections'],
            // Booking pages of the calendar, for a page or section that shows one.
            'booking_pages' => $this->tools->on('calendar') && $this->tools->on('connections') ? app(SiteConnections::class)->sectionPages($actor, $site) : [],
            'media' => $snapshot['media'],
            'accents' => $this->accents($template),
            // Fonts for the Style tab and Site style (design/notes/STYLE.md §3).
            'fonts' => \App\Site\Fonts::forEditor(),
            'templates' => array_values(array_map(static fn (array $t): array => [
                'key' => $t['key'], 'name' => $t['name'], 'description' => $t['description'],
                'thumbnail' => global_asset($t['thumbnail']), 'accent' => $t['theme']['accent'],
            ], ($workspace = $this->workspaceTemplate($site)) !== null ? [$workspace] : array_values($this->templates->allFor($kind)))),
            'workspace' => $workspace !== null ? self::workspaceSummary($workspace) : null,
            // The last template put on the site that can still be undone (SiteTemplateApplyService).
            'template_undo' => $snapshot['template_undo'],
            'urls' => $this->urls($site),
        ];
    }

    /**
     * The editor's products picker: up to 20 products by id (in the order given) or by name,
     * newest first, drafts included.
     *
     * @param  list<int>  $ids
     * @return list<array{id: int, name: string, price_minor: int, thumb: ?string, status: string}>
     */
    public function products(User $actor, Tenant $site, ?string $search, array $ids): array
    {
        SiteAccess::authorizeManage($actor, $site);
        abort_unless($site->site_type === 'ecommerce', 404);
        $search = $search !== null ? mb_substr(trim($search), 0, 100) : null;
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0))), 0, 50);

        return TenantScope::run($site, function () use ($search, $ids): array {
            $products = $this->products->pickerForCurrentTenant($search, $ids, 20);
            // The main gallery picture for the whole page in two queries; the old single picture otherwise.
            $thumbs = $this->products->galleryThumbsForCurrentTenant($products->pluck('id')->all());

            return $products->map(static fn (SiteProduct $p): array => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'price_minor' => (int) $p->price_minor,
                'thumb' => $thumbs[(int) $p->id] ?? SiteContent::imageUrl($p),
                'status' => (string) $p->status,
            ])->values()->all();
        });
    }

    /** The template this site is the workspace of (Platform console → Templates), or null. */
    public function workspaceTemplate(Tenant $site): ?array
    {
        foreach ($this->templates->everyFor((string) $site->site_type) as $template) {
            if ($template['workspace_tenant_id'] === (string) $site->getKey()) {
                return $template;
            }
        }

        return null;
    }

    /** @return array{name: string, url: string, version_label: string} */
    public static function workspaceSummary(array $template): array
    {
        $version = (int) $template['version'];

        return [
            'name' => $template['name'],
            'url' => route('platform.templates.show', ['template' => $template['key']]),
            'version_label' => $template['builtin'] && $version <= 1 ? 'Built in' : ($version >= 1 ? 'Version '.$version.' released' : 'Not released yet'),
        ];
    }

    /** @return list<array{key: string, name: string, color: string}> */
    private function accents(?array $template): array
    {
        $base = $template ? $this->templates->get($template['key'], $template['category']) : null;
        $accents = [['key' => 'template', 'name' => 'Template colour', 'color' => $base['theme']['accent'] ?? '#000000']];
        foreach (TemplateRegistry::ACCENTS as $key => $color) {
            $accents[] = ['key' => $key, 'name' => ucfirst($key), 'color' => $color];
        }

        return $accents;
    }

    /** API addresses; "{id}" is replaced by the page, revision or media id. */
    private function urls(Tenant $site): array
    {
        $id = ['tenantId' => $site->id];
        $base = route('sites.editor', $id);

        return [
            'editor' => $base,
            'ai_plan' => route('sites.editor.ai.plan', $id),
            'state' => route('sites.editor.state', $id),
            'pages' => route('sites.editor.pages.store', $id),
            'page' => $base.'/pages/{id}',
            'theme' => route('sites.editor.theme', $id),
            'template' => route('sites.editor.template', $id),
            'template_undo' => route('sites.editor.template.undo', $id),
            'publish' => route('sites.editor.publish', $id),
            'revisions' => route('sites.editor.revisions', $id),
            'restore' => $base.'/revisions/{id}/restore',
            'media' => route('sites.media.index', $id),
            'media_item' => route('sites.media.index', $id).'/{id}',
            'preview' => route('sites.preview', $id),
            'preview_page' => route('sites.preview', $id).'/{id}',
            'live' => $site->publicUrl('/'),
            'dashboard' => route('dashboard'),
            // Products picker (JSON: ?q= or ?ids=1,2); the admin lists are manage_*.
            'products' => $site->site_type === 'ecommerce' ? route('sites.editor.products', $id) : null,
            'manage_products' => $site->site_type === 'ecommerce' && $this->tools->on('products') ? route('sites.products', $id) : null,
            'manage_projects' => $site->site_type === 'dynamic_website' && $this->tools->on('projects') ? route('sites.projects', $id) : null,
        ];
    }
}
