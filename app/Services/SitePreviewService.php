<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Repositories\SitePageRepository;
use App\Site\Sections\Renderer;
use App\Site\SiteRenderContextFactory;
use App\Support\SiteAccess;
use App\Support\TenantScope;
use Illuminate\Http\Request;

/**
 * The owner's private preview of the draft: a page's draft sections with the draft theme, drawn
 * by the same views as the live site. Rendered inside the site's tenant context (section data
 * loaders and the media lookup read the tenant schema) and returned as HTML.
 */
class SitePreviewService
{
    public function __construct(
        private readonly SiteRenderContextFactory $contexts,
        private readonly Renderer $renderer,
        private readonly SitePageRepository $pages,
    ) {}

    public function render(User $actor, Tenant $site, ?int $pageId, bool $editing, Request $request): string
    {
        SiteAccess::authorizeManage($actor, $site);

        return TenantScope::run($site, function () use ($site, $pageId, $editing, $request): string {
            $page = $pageId === null ? $this->pages->home($site) : $this->pages->find($site, $pageId);
            abort_unless($page, 404);
            $theme = $this->contexts->draftTheme($site);
            $ctx = $this->contexts->forPreview($site, $theme, $editing, $request);

            return view('sites.page', [
                'ctx' => $ctx,
                'page' => self::pageData($page, draft: true),
                'html' => $this->renderer->render($page->draft, $ctx),
                'site' => $site,
                'content' => StorefrontContext::contentFromTheme($theme, (string) $site->store_name),
                'template' => $ctx->template,
                'preview' => true,
                'editUrl' => app(\App\Services\ToolSwitches::class)->on('design') ? route('sites.editor', ['tenantId' => $site->getKey()]) : null,
            ])->render();
        });
    }

    /** The page fields a page view reads. */
    public static function pageData(SitePage $page, bool $draft = false): array
    {
        return [
            'id' => $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'kind' => $page->kind,
            'visible' => $page->visible,
            'seo_title' => (string) $page->seo_title,
            'seo_description' => (string) $page->seo_description,
            'published_at' => $page->published_at?->toIso8601String(),
            'draft' => $draft,
        ];
    }
}
