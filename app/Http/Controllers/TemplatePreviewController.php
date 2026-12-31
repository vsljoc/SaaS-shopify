<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Site\Sections\Renderer;
use App\Site\SitePresets;
use App\Site\SiteRenderContextFactory;
use App\Site\TemplateAssets;
use App\Site\TemplateDemo;
use App\Site\TemplateRegistry;
use App\Site\HotelDemo;
use App\Services\HotelBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Shows a template's starter site (its released preset, SitePresets) with its pictures, in
 * memory: no site is created. ?page=<slug> shows another page of the preset; menus and buttons
 * link between the preset's pages. Product and project sections show the template's samples
 * (snapshotted from its workspace) or TemplateDemo's (RenderContext::demo). Templates that are
 * not in the gallery can be previewed by the platform owner only.
 * The ribbon's two actions depend on where the owner came from:
 *   ?from=onboarding (default)           Back to templates / Use this template (new site form)
 *   ?from=editor&site={uuid they manage} Back to the editor / Switch to this template
 *   ?from=console (platform owner)       Back to the template / Open in editor (its workspace)
 * Any other value, or a site the user cannot manage, falls back to the onboarding actions.
 */
class TemplatePreviewController extends Controller
{
    public function __invoke(
        Request $request,
        string $key,
        TemplateRegistry $templates,
        SitePresets $presets,
        SiteRenderContextFactory $contexts,
        Renderer $renderer,
        TemplateAssets $assets,
    ): View {
        $template = $templates->find($key);
        abort_unless($template && ($template['status'] === 'published' || $request->user()?->can('manage-templates')), 404);
        if (in_array($key, HotelBookingService::TEMPLATE_KEYS, true)) {
            $site = new Tenant();
            $site->site_type = 'dynamic_website';
            $site->template_key = $key;
            $site->store_name = $key === 'hotel-house-of-noor' ? 'House of Noor' : 'Grand Atlas';
            $new = app(\App\Services\ToolSwitches::class)->on('new.website');
            $backUrl = $request->query('from') === 'console' && $request->user()?->can('manage-templates')
                ? route('platform.templates.show', ['template' => $key]) : route($new ? 'makewebsite' : 'dashboard');

            return view('sites.hotel-public', HotelDemo::data() + [
                'site' => $site, 'filters' => [], 'preview' => true,
                'palette' => $key === 'hotel-house-of-noor' ? 'amber' : 'gold',
                'backUrl' => $backUrl,
                'useUrl' => $new ? route('makewebsite', ['template' => $key]) : null,
            ]);
        }
        $category = $template['category'];

        $preset = $presets->buildOrFallback($key, $category);
        $slug = $request->query('page');
        $slug = is_string($slug) ? trim($slug, '/') : '';
        // A sample project's own page: ?page=work/sample-3.
        $work = str_starts_with($slug, 'work/') ? substr($slug, 5) : null;
        $page = collect($preset['pages'])->firstWhere('slug', $slug);
        abort_unless(is_array($page) || $work !== null, 404);

        // Links between the preset's pages stay inside the preview (and keep the ribbon's origin).
        $keep = $this->ribbonQuery($request, $category);
        $path = static function (string $slug) use ($key, $keep): string {
            $url = route('templates.preview', ['key' => $key] + $keep + ($slug === '' ? [] : ['page' => $slug]));
            $query = (string) parse_url($url, PHP_URL_QUERY);

            return ltrim((string) parse_url($url, PHP_URL_PATH), '/').($query !== '' ? '?'.$query : '');
        };
        $slugs = [];
        foreach ($preset['pages'] as $item) {
            $slugs[(int) $item['id']] = $path((string) $item['slug']);
        }
        $theme = $preset['theme'];
        $theme['_home'] = '/'.$path('');
        $theme['_pages'] = array_map(static fn (string $p): string => '/'.$p, array_combine(array_column($preset['pages'], 'slug'), array_values($slugs)));
        if ($category !== 'ecommerce') {
            $samples = max(6, count($preset['samples']['projects'] ?? []));
            for ($n = 1; $n <= $samples; $n++) {
                $theme['_work']['sample-'.$n] = '/'.$path('work/sample-'.$n);
            }
        }

        // What a button tells the page it opens: the thing a form is about, or a property filter.
        $query = array_filter($request->only(['about', 'deal', 'beds', 'budget', 'q', 'sort']), 'is_string');

        $site = new Tenant();
        $site->site_type = $category;
        $site->platform_host = $request->getHost();
        $site->store_name = (string) ($theme['sections']['header']['settings']['brand'] ?? $template['name']);

        $ctx = $contexts->forDemo($site, $theme, $slugs, $query, $assets->resolve($preset['assets'] ?? []), $preset['samples'] ?? null);

        if ($work !== null) {
            $sample = TemplateDemo::projectPage($ctx, $preset['pages'], $work);
            abort_if($sample === null, 404);

            return view('sites.project-detail', $sample + ['currentUrl' => '/'.$path($slug), 'ribbon' => $this->ribbon($request, $key, $category, $template)]);
        }

        return view('sites.page', [
            'ctx' => $ctx,
            'html' => $renderer->render($page['sections'], $ctx),
            'page' => $page,
            'currentUrl' => '/'.$path($slug),
            'ribbon' => $this->ribbon($request, $key, $category, $template),
        ]);
    }

    /** The ribbon's origin parameters, only in the shapes the ribbon accepts. */
    private function ribbonQuery(Request $request, string $category): array
    {
        // The site id travels between preview pages only for a site this user may edit.
        $site = $this->managedSite($request, $category);
        if ($site) {
            return ['from' => 'editor', 'site' => $site->id];
        }

        if ($request->query('from') === 'console' && $request->user()?->can('manage-templates')) {
            return ['from' => 'console'];
        }

        return $request->query('from') === 'onboarding' ? ['from' => 'onboarding'] : [];
    }

    /** The ?site= the user came from in the editor, when it is theirs to manage and of this kind. */
    private function managedSite(Request $request, string $category): ?Tenant
    {
        $siteId = $request->query('site');
        if ($request->query('from') !== 'editor' || ! is_string($siteId) || ! Str::isUuid($siteId) || ! app(\App\Services\ToolSwitches::class)->on('design')) {
            return null;
        }
        $site = Tenant::query()->find($siteId);

        return $site && $site->site_type === $category && $request->user()?->can('manage', $site) ? $site : null;
    }

    /** @return array{back: string, backLabel: string, use: ?string, useLabel: ?string} */
    private function ribbon(Request $request, string $key, string $category, array $template): array
    {
        if ($request->query('from') === 'console' && $request->user()?->can('manage-templates')) {
            $back = route('platform.templates.show', ['template' => $key]);
            $workspace = is_string($template['workspace_tenant_id'] ?? null) ? $template['workspace_tenant_id'] : null;

            return [
                'back' => $back, 'backLabel' => 'Back to the template',
                'use' => $workspace ? route('sites.editor', ['tenantId' => $workspace]) : $back,
                'useLabel' => $workspace ? 'Open in editor' : 'Template settings',
            ];
        }
        $site = $this->managedSite($request, $category);
        if ($site) {
            return [
                'back' => route('sites.design', ['tenantId' => $site->id]), 'backLabel' => 'Back to the editor',
                'use' => route('sites.design', ['tenantId' => $site->id, 'template' => $key]), 'useLabel' => 'Switch to this template',
            ];
        }
        $create = $category === 'ecommerce' ? 'makecommerce' : 'makewebsite';
        if (app(\App\Services\ToolSwitches::class)->blocking($create) !== null) {
            return ['back' => route('dashboard'), 'backLabel' => 'Back to your sites', 'use' => null, 'useLabel' => null];
        }

        return [
            'back' => route($create), 'backLabel' => 'Back to templates',
            'use' => route($create, ['template' => $key]), 'useLabel' => 'Use this template',
        ];
    }
}
