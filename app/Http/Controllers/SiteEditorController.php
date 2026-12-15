<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Editor\CreatePageRequest;
use App\Http\Requests\Editor\ManageSiteRequest;
use App\Http\Requests\Editor\SavePageRequest;
use App\Http\Requests\Editor\SaveThemeRequest;
use App\Models\Tenant;
use App\Services\SiteEditorService;
use App\Services\SiteTemplateApplyService;
use App\Services\SitePageService;
use App\Services\SiteThemeService;
use App\Support\SiteAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The page builder: the editor screen and its JSON API (pages, theme, publish, revisions).
 * Controller → Form Request → Service (authorises, validates documents) → Repository.
 */
class SiteEditorController extends Controller
{
    public function __construct(
        private readonly SiteEditorService $editor,
        private readonly SitePageService $pages,
        private readonly SiteThemeService $themes,
        private readonly SiteTemplateApplyService $apply,
    ) {}

    public function show(Request $request, string $tenantId): View
    {
        $site = $this->site($request, $tenantId);

        $boot = $this->editor->state($request->user(), $site);

        return view('editor.index', ['site' => $site, 'boot' => $boot, 'workspaceTemplate' => $boot['workspace'] ?? null]);
    }

    /** The old design screen now lives in the editor. */
    public function design(Request $request, string $tenantId): RedirectResponse
    {
        $site = $this->site($request, $tenantId);
        $template = $request->query('template');

        return redirect()->route('sites.editor', array_filter([
            'tenantId' => $site->id,
            'template' => is_string($template) && preg_match('/^[a-z0-9-]{1,80}$/', $template) ? $template : null,
        ]));
    }

    public function state(Request $request, string $tenantId): JsonResponse
    {
        return response()->json($this->editor->state($request->user(), $this->site($request, $tenantId)));
    }

    /** Products picker: ?q=name or ?ids=1,2 → {data: [{id, name, price_minor, thumb, status}]}. */
    public function products(Request $request, string $tenantId): JsonResponse
    {
        $site = $this->site($request, $tenantId);
        $q = $request->query('q');
        $ids = $request->query('ids');
        $ids = is_string($ids) && $ids !== '' ? array_map('intval', array_filter(explode(',', $ids), 'ctype_digit')) : [];

        return response()->json(['data' => $this->editor->products($request->user(), $site, is_string($q) ? $q : null, $ids)]);
    }

    public function page(Request $request, string $tenantId, int $pageId): JsonResponse
    {
        return response()->json($this->pages->show($request->user(), $this->site($request, $tenantId), $pageId));
    }

    public function storePage(CreatePageRequest $request, string $tenantId): JsonResponse
    {
        return response()->json($this->pages->create($request->user(), $request->site(), $request->validated()), 201);
    }

    public function updatePage(SavePageRequest $request, string $tenantId, int $pageId): JsonResponse
    {
        return response()->json($this->pages->save($request->user(), $request->site(), $pageId, $request->validated()));
    }

    public function destroyPage(ManageSiteRequest $request, string $tenantId, int $pageId): JsonResponse
    {
        $this->pages->delete($request->user(), $request->site(), $pageId);

        return response()->json(['deleted' => true]);
    }

    public function updateTheme(SaveThemeRequest $request, string $tenantId): JsonResponse
    {
        return response()->json($this->themes->save($request->user(), $request->site(), $request->validated()));
    }

    public function publish(ManageSiteRequest $request, string $tenantId): JsonResponse
    {
        return response()->json($this->pages->publish($request->user(), $request->site()));
    }

    public function revisions(Request $request, string $tenantId): JsonResponse
    {
        $target = $request->query('page', 'theme');
        if ($target !== 'theme' && ! (is_string($target) && ctype_digit($target))) {
            throw ValidationException::withMessages(['page' => 'Choose a page or the theme.']);
        }
        $site = $this->site($request, $tenantId);

        return response()->json(['data' => $this->pages->revisions($request->user(), $site, $target === 'theme' ? null : (int) $target)]);
    }

    public function restore(ManageSiteRequest $request, string $tenantId, int $revisionId): JsonResponse
    {
        return response()->json($this->pages->restore($request->user(), $request->site(), $revisionId));
    }

    /** Puts a template on the site: its pages and theme (replace), its pages (add) or its look. */
    public function applyTemplate(Request $request, string $tenantId): JsonResponse
    {
        $site = $this->site($request, $tenantId);
        $data = $request->validate([
            'template_key' => ['required', 'string', 'max:80'],
            'mode' => ['required', 'in:'.implode(',', SiteTemplateApplyService::MODES)],
        ], ['mode.*' => 'Choose how to use the template.', 'template_key.*' => 'Choose a template for this kind of site.']);

        return response()->json($this->apply->apply($request->user(), $site, $data['template_key'], $data['mode']));
    }

    /** Puts back the drafts from before the last template was applied. */
    public function undoTemplate(Request $request, string $tenantId): JsonResponse
    {
        return response()->json($this->apply->undo($request->user(), $this->site($request, $tenantId)));
    }

    private function site(Request $request, string $tenantId): Tenant
    {
        $site = Tenant::query()->find($tenantId);
        SiteAccess::authorizeManage($request->user(), $site);

        return $site;
    }
}
