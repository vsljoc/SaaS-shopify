<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SaveSiteCustomCodeRequest;
use App\Http\Requests\Editor\ManageSiteRequest;
use App\Models\Tenant;
use App\Services\SiteCustomCodeService;
use App\Services\SitePageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiteCustomCodeController extends Controller
{
    public function __construct(private readonly SiteCustomCodeService $codes, private readonly SitePageService $pages) {}

    public function edit(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $pageId = $request->query('page_id');
        abort_unless($pageId === null || (is_string($pageId) && ctype_digit($pageId)), 404);
        $pageId = $pageId === null ? null : (int) $pageId;
        $data = $this->codes->editor($request->user(), $site, $pageId);
        abort_if($pageId !== null && ! $data['pages']->contains('id', $pageId), 404);
        return view('editor.custom-code', $data + compact('site', 'pageId'));
    }

    public function update(SaveSiteCustomCodeRequest $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $data = $request->validated();
        $pageId = isset($data['page_id']) ? (int) $data['page_id'] : null;
        $this->codes->save($request->user(), $site, $pageId, [
            'html' => (string) ($data['html'] ?? ''), 'css' => (string) ($data['css'] ?? ''), 'js' => (string) ($data['js'] ?? ''),
        ]);
        return redirect()->route('sites.editor.custom-code', ['tenantId' => $tenantId] + ($pageId === null ? [] : ['page_id' => $pageId]))
            ->with('status', 'Custom code saved as draft. Publish to show it to visitors.');
    }

    public function publish(ManageSiteRequest $request, string $tenantId): RedirectResponse
    {
        $this->pages->publish($request->user(), $request->site());
        return back()->with('status', 'Published site and custom code.');
    }
}
