<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SiteProjectRequest;
use App\Models\Tenant;
use App\Repositories\SiteThemeRepository;
use App\Services\SiteProjectService;
use App\Support\ImageProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiteProjectController extends Controller
{
    public function __construct(
        private readonly SiteProjectService $projects,
        private readonly ImageProcessor $images,
        private readonly SiteThemeRepository $themes,
    ) {}

    public function index(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $projects = $this->projects->all($request->user(), $site);
        return view('sites.projects', [
            'site' => $site,
            'projects' => $projects,
            // Projects reach visitors only once the homepage itself has been published.
            'sitePublished' => $this->themes->isLive($site),
        ]);
    }

    public function create(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->projects->ensureCanManage($request->user(), $site);
        return view('sites.project-form', ['site' => $site, 'editing' => null]);
    }

    public function edit(Request $request, string $tenantId, int $projectId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        return view('sites.project-form', [
            'site' => $site,
            'editing' => $this->projects->find($request->user(), $site, $projectId),
        ]);
    }

    public function store(SiteProjectRequest $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $data = $request->validated();
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->images->store($request->file('image'), 'sites/'.$site->id.'/projects', 2000, 1400);
        }
        $this->projects->create($request->user(), $site, $data);
        return redirect()->route('sites.projects', ['tenantId' => $site->id])->with('status', 'Project saved.');
    }

    public function update(SiteProjectRequest $request, string $tenantId, int $projectId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $data = $request->validated();
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->images->store($request->file('image'), 'sites/'.$site->id.'/projects', 2000, 1400);
        }
        $this->projects->update($request->user(), $site, $projectId, $data);
        return redirect()->route('sites.projects', ['tenantId' => $site->id])->with('status', 'Project updated.');
    }

    public function destroy(Request $request, string $tenantId, int $projectId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $title = $this->projects->delete($request->user(), $site, $projectId);
        return redirect()->route('sites.projects', ['tenantId' => $site->id])->with('status', $title.' deleted.');
    }
}
