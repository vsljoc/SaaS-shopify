<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\InitializeActiveTenant;
use App\Repositories\SitePresentationRepository;
use App\Repositories\SiteProductRepository;
use App\Repositories\SiteProjectRepository;
use App\Site\TemplateRegistry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicSiteController extends Controller
{
    public function __construct(
        private readonly SitePresentationRepository $presentations,
        private readonly TemplateRegistry $templates,
        private readonly SiteProductRepository $products,
        private readonly SiteProjectRepository $projects,
    ) {}

    public function home(Request $request, InitializeActiveTenant $initialize): Response
    {
        if (in_array($request->getHost(), config('tenancy.central_domains'), true)) {
            return response()->view('home');
        }

        return $initialize->handle($request, fn (): Response => $this->publishedHome());
    }

    private function publishedHome(): Response
    {
        $site = tenancy()->tenant;
        $content = $this->presentations->readCurrentTenant()['published'] ?? null;
        abort_unless(is_array($content), 404);
        $template = $this->templates->forContent($content, $site->site_type);
        abort_unless($template, 404);
        $search = request()->query('q');
        $sort = request()->query('sort', 'newest');
        $products = $site->site_type === 'ecommerce' ? $this->products->publishedForCurrentTenant(50, $search, $sort) : collect();
        $projects = $site->site_type === 'dynamic_website' ? $this->projects->publishedForCurrentTenant() : collect();
        return response()->view('sites.public', compact('site', 'content', 'template', 'products', 'projects') + ['preview' => false]);
    }

    public function product(Request $request, InitializeActiveTenant $initialize, string $slug): Response
    {
        abort_if(in_array($request->getHost(), config('tenancy.central_domains'), true), 404);
        return $initialize->handle($request, fn (): Response => $this->publishedProduct($slug));
    }

    private function publishedProduct(string $slug): Response
    {
        $site = tenancy()->tenant;
        abort_unless($site->site_type === 'ecommerce', 404);
        $content = $this->presentations->readCurrentTenant()['published'] ?? null;
        abort_unless(is_array($content), 404);
        $template = $this->templates->forContent($content, 'ecommerce');
        abort_unless($template, 404);
        $product = $this->products->publishedBySlugForCurrentTenant($slug);
        return response()->view('sites.product-detail', compact('site', 'content', 'template', 'product'));
    }

    public function project(Request $request, InitializeActiveTenant $initialize, string $slug): Response
    {
        abort_if(in_array($request->getHost(), config('tenancy.central_domains'), true), 404);
        return $initialize->handle($request, fn (): Response => $this->publishedProject($slug));
    }

    private function publishedProject(string $slug): Response
    {
        $site = tenancy()->tenant;
        abort_unless($site->site_type === 'dynamic_website', 404);
        $content = $this->presentations->readCurrentTenant()['published'] ?? null;
        abort_unless(is_array($content), 404);
        $template = $this->templates->forContent($content, 'dynamic_website');
        abort_unless($template, 404);
        $project = $this->projects->publishedBySlugForCurrentTenant($slug);
        return response()->view('sites.project-detail', compact('site', 'content', 'template', 'project'));
    }
}
