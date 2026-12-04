<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SitePresentationRequest;
use App\Models\Tenant;
use App\Services\SitePresentationService;
use App\Site\TemplateRegistry;
use App\Support\ImageProcessor;
use App\Repositories\SiteProductRepository;
use App\Repositories\SiteProjectRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SitePresentationController extends Controller
{
    public function __construct(
        private readonly SitePresentationService $presentations,
        private readonly TemplateRegistry $templates,
        private readonly SiteProductRepository $products,
        private readonly SiteProjectRepository $projects,
        private readonly ImageProcessor $images,
    ) {}

    public function edit(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $state = $this->presentations->editorState($request->user(), $site);
        return view('sites.design', [
            'site' => $site, 'state' => $state,
            'templates' => $this->templates->allFor($site->site_type),
            'accents' => TemplateRegistry::ACCENTS,
        ]);
    }

    public function update(SitePresentationRequest $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $data = $request->validated();
        $dir = 'sites/'.$site->id.'/design';
        if ($request->hasFile('logo')) {
            $data['logo_path'] = $this->images->store($request->file('logo'), $dir, 600, 240, preserveAlpha: true);
        }
        if ($request->hasFile('hero_image')) {
            $data['hero_image_path'] = $this->images->store($request->file('hero_image'), $dir, 2000, 1400);
        }
        unset($data['logo'], $data['hero_image']);
        $this->presentations->save($request->user(), $site, $data);
        return redirect()->route('sites.design', ['tenantId' => $site->id])->with('status', 'Draft saved. Review the preview before publishing.');
    }

    public function preview(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $draft = $this->presentations->read($request->user(), $site)['draft'] ?? null;
        abort_unless(is_array($draft), 404);
        $template = $this->templates->forContent($draft, $site->site_type);
        abort_unless($template, 404);
        $products = $site->site_type === 'ecommerce' ? $this->products->all($site)->where('status', 'published') : collect();
        $projects = $site->site_type === 'dynamic_website' ? $this->projects->all($site)->where('status', 'published') : collect();
        return view('sites.public', [
            'site' => $site, 'content' => $draft, 'template' => $template, 'preview' => true,
            'products' => $products->values(), 'projects' => $projects->values(),
            'editUrl' => route('sites.design', ['tenantId' => $site->id]),
            'ownerAddUrl' => route($site->site_type === 'ecommerce' ? 'sites.products' : 'sites.projects', ['tenantId' => $site->id]),
        ]);
    }

    public function publish(Request $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->presentations->publish($request->user(), $site);
        return redirect()->route('sites.design', ['tenantId' => $site->id])->with('status', 'Site published.');
    }
}
