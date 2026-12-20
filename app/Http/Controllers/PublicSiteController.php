<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\InitializeActiveTenant;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteProductRepository;
use App\Repositories\SiteProjectRepository;
use App\Services\SitePreviewService;
use App\Services\StorefrontContext;
use App\Services\StorefrontReviewService;
use App\Services\HotelBookingService;
use App\Site\Catalogue\ProductPage;
use App\Site\Catalogue\StoreCatalogue;
use App\Site\Projects\ProjectLinks;
use App\Site\Sections\Renderer;
use App\Site\SiteRenderContextFactory;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * The live site on a tenant host. Page-builder pages (/ and /{slug}) render their published
 * sections with the published theme; product and project pages use the same theme. Every view
 * gets $ctx (App\Site\Sections\RenderContext) plus the keys site, content (brand, contact email…
 * read from the theme) and template. Nothing is public until the owner publishes from the editor.
 */
class PublicSiteController extends Controller
{
    public function __construct(
        private readonly SiteProductRepository $products,
        private readonly SiteProjectRepository $projects,
        private readonly SitePageRepository $pages,
        private readonly SiteRenderContextFactory $contexts,
        private readonly Renderer $renderer,
        private readonly StorefrontContext $storefront,
    ) {}

    public function home(Request $request, InitializeActiveTenant $initialize): Response
    {
        if ($this->isCentral($request)) {
            return response()->view('home');
        }

        return $initialize->handle($request, fn (): Response => $this->publishedPage($request, ''));
    }

    public function page(Request $request, InitializeActiveTenant $initialize, string $slug): Response
    {
        abort_if($this->isCentral($request), 404);

        // Render a missing page while the tenant is still initialised, so the store-styled 404 applies.
        return $initialize->handle($request, function () use ($request, $slug): Response {
            try {
                return $this->publishedPage($request, $slug);
            } catch (NotFoundHttpException|ModelNotFoundException $e) {
                return app(ExceptionHandler::class)->render($request, $e);
            }
        });
    }

    private function publishedPage(Request $request, string $slug): Response
    {
        $site = tenancy()->tenant;
        $page = $this->hasPageBuilder() ? $this->pages->publishedBySlugForCurrentTenant($slug) : null;
        abort_unless($page, 404);
        if ($slug === '' && HotelBookingService::isHotelSite($site)) {
            return app(HotelPublicController::class)->render($request, $site);
        }
        $ctx = $this->contexts->forPublic($site, $request)->withPage((int) $page->id);

        return response()->view('sites.page', [
            'page' => SitePreviewService::pageData($page),
            'html' => $this->renderer->render($page->published ?? [], $ctx),
        ] + $this->storefront->branding($ctx) + ['preview' => false]);
    }

    public function product(Request $request, InitializeActiveTenant $initialize, string $slug): Response
    {
        abort_if($this->isCentral($request), 404);

        // Render a missing product while the tenant is still initialised, so the store-styled 404 applies.
        return $initialize->handle($request, function () use ($request, $slug): Response {
            try {
                return $this->publishedProduct($request, $slug);
            } catch (NotFoundHttpException|ModelNotFoundException $e) {
                return app(ExceptionHandler::class)->render($request, $e);
            }
        });
    }

    /**
     * The product page: gallery, variant pickers (?variant= preselects one), MRP and discount,
     * details table, reviews, breadcrumbs by primary category and related products.
     */
    private function publishedProduct(Request $request, string $slug): Response
    {
        $site = tenancy()->tenant;
        abort_unless($site->site_type === 'ecommerce' && $this->storefront->isPublished(), 404);
        $ctx = $this->contexts->forPublic($site, $request);
        $page = new ProductPage($ctx->catalogue() ?? StoreCatalogue::current());
        $product = $page->find($slug);
        abort_unless($product, 404);
        $gallery = $page->gallery($product);
        $variants = $page->variantData($product, $gallery, $page->preselect($product, $request->query('variant')));

        return response()->view('sites.product-detail', $this->storefront->branding($ctx) + [
            'product' => $product,
            'gallery' => $gallery,
            'variantData' => $variants,
            'details' => ProductPage::details($product),
            'crumbs' => $page->breadcrumbs($product, $ctx),
            'primary' => $page->primaryCategory($product),
            'related' => $page->related($product),
            'reviews' => app(StorefrontReviewService::class)->forProduct($product->id),
            'currentUrl' => $ctx->pageUrl('products/'.$product->slug),
        ]);
    }

    public function project(Request $request, InitializeActiveTenant $initialize, string $slug): Response
    {
        abort_if($this->isCentral($request), 404);

        return $initialize->handle($request, fn (): Response => $this->publishedProject($slug));
    }

    private function publishedProject(string $slug): Response
    {
        $site = tenancy()->tenant;
        abort_unless($site->site_type === 'dynamic_website' && $this->storefront->isPublished(), 404);
        $project = $this->projects->publishedBySlugForCurrentTenant($slug);
        $nextProject = $this->projects->nextPublishedForCurrentTenant($project);
        $moreProjects = $this->projects->publishedExceptForCurrentTenant($project->id, 2);

        $branding = $this->storefront->branding();
        $links = ProjectLinks::for($branding['ctx'], $this->hasPageBuilder() ? $this->pages->publishedSectionsForCurrentTenant() : [], (string) $project->title);

        return response()->view('sites.project-detail', $branding + compact('project', 'nextProject', 'moreProjects', 'links'));
    }

    private function isCentral(Request $request): bool
    {
        return in_array($request->getHost(), config('tenancy.central_domains'), true);
    }

    private function hasPageBuilder(): bool
    {
        try {
            return $this->pages->tablesExistForCurrentTenant();
        } catch (Throwable) {
            return false;
        }
    }
}
