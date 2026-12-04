<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\InitializeActiveTenant;
use App\Repositories\SitePresentationRepository;
use App\Repositories\SiteProductRepository;
use App\Repositories\SiteProjectRepository;
use App\Services\StorefrontReviewService;
use App\Site\TemplateRegistry;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
        $search = is_string(request()->query('q')) ? trim(mb_substr(request()->query('q'), 0, 100)) : '';
        $sort = in_array(request()->query('sort'), ['newest', 'price_low', 'price_high', 'name'], true) ? request()->query('sort') : 'newest';
        $isStore = $site->site_type === 'ecommerce';
        $products = $isStore ? $this->products->publishedForCurrentTenant(50, $search !== '' ? $search : null, $sort) : collect();
        $projects = $isStore ? collect() : $this->projects->publishedForCurrentTenant(24);
        // Totals ignore the search, so "no results" and "nothing published yet" read differently.
        $productTotal = $isStore ? ($search === '' ? $products->count() : $this->products->publishedCountForCurrentTenant()) : 0;
        $projectTotal = $isStore ? 0 : $this->projects->publishedCountForCurrentTenant();
        return response()->view('sites.public', compact('site', 'content', 'template', 'products', 'projects', 'search', 'sort', 'productTotal', 'projectTotal') + ['preview' => false]);
    }

    public function product(Request $request, InitializeActiveTenant $initialize, string $slug): Response
    {
        abort_if(in_array($request->getHost(), config('tenancy.central_domains'), true), 404);

        // Render a missing product while the tenant is still initialised, so the store-styled 404 applies.
        return $initialize->handle($request, function () use ($request, $slug): Response {
            try {
                return $this->publishedProduct($slug);
            } catch (NotFoundHttpException|ModelNotFoundException $e) {
                return app(ExceptionHandler::class)->render($request, $e);
            }
        });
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
        $reviews = app(StorefrontReviewService::class)->forProduct($product->id);
        $moreProducts = $this->products->publishedExceptForCurrentTenant($product->id, 3);
        return response()->view('sites.product-detail', compact('site', 'content', 'template', 'product', 'reviews', 'moreProducts'));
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
        $nextProject = $this->projects->nextPublishedForCurrentTenant($project);
        $moreProjects = $this->projects->publishedExceptForCurrentTenant($project->id, 2);
        return response()->view('sites.project-detail', compact('site', 'content', 'template', 'project', 'nextProject', 'moreProjects'));
    }
}
