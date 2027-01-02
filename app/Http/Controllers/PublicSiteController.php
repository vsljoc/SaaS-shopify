<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\InitializeActiveTenant;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteProductRepository;
use App\Repositories\SiteProjectRepository;
use App\Services\OwnSite;
use App\Services\SalesSite;
use App\Services\SitePreviewService;
use App\Services\StorefrontContext;
use App\Services\StorefrontReviewService;
use App\Services\HotelBookingService;
use App\Services\ToolSwitches;
use App\Services\Calendar\OwnAddress;
use App\Site\Catalogue\ProductPage;
use App\Site\Catalogue\StoreCatalogue;
use App\Site\Projects\ProjectLinks;
use App\Site\Sections\Renderer;
use App\Site\SiteRenderContextFactory;
use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * The live site on a tenant host. Page-builder pages (/ and /{slug}) render their published
 * sections with the published theme; product and project pages use the same theme. Every view
 * gets $ctx (App\Site\Sections\RenderContext) plus the keys site, content (brand, contact email…
 * read from the theme) and template. Nothing is public until the owner publishes from the editor.
 *
 * On the platform's own address the pages of its own website answer (App\Services\OwnSite): /{slug} always, and /
 * while its home page is switched on. Whatever goes wrong there, the hand-written home page still opens.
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

    /** Asked at every request: a controller can outlive one, and the setting is remembered per request. */
    private function own(): OwnSite
    {
        return app(OwnSite::class);
    }

    public function home(Request $request, InitializeActiveTenant $initialize): Response
    {
        if ($this->isCentral($request)) {
            $own = $this->own()->homeIsOn() ? $this->own()->live() : null;
            if ($own) {
                try {
                    return $this->onOwnSite($own, fn (): Response => $this->publishedPage($request, ''));
                } catch (NotFoundHttpException|ModelNotFoundException) {
                    // Not published yet.
                } catch (Throwable $failure) {
                    report($failure);
                }
            }

            return response()->view('home', app(SalesSite::class)->home());
        }

        return $this->booking($request, '') ?? $initialize->handle($request, fn (): Response => $this->publishedPage($request, ''));
    }

    public function page(Request $request, InitializeActiveTenant $initialize, string $slug): Response
    {
        if ($this->isCentral($request)) {
            return $this->centralPage($request, $slug);
        }

        if ($booking = $this->booking($request, $slug)) {
            return $booking;
        }

        // Render a missing page while the tenant is still initialised, so the store-styled 404 applies.
        return $initialize->handle($request, function () use ($request, $slug): Response {
            try {
                return $this->publishedPage($request, $slug);
            } catch (NotFoundHttpException|ModelNotFoundException $e) {
                return app(ExceptionHandler::class)->render($request, $e);
            }
        });
    }

    /** A domain that opens a booking page: the page itself at /, and its meeting types at /{slug}. Null for the domain of a site. */
    private function booking(Request $request, string $slug): ?Response
    {
        $page = OwnAddress::pageAt($request->getHost());
        if ($page === null) {
            return null;
        }
        // While bookings are switched off, the page's own address says so.
        if ($slug === '' && app(ToolSwitches::class)->on('calendar')) {
            return Router::toResponse($request, app(PublicBookingController::class)->page($request, $page->slug));
        }
        $type = $slug === '' ? null : ($page->typeAt($slug) ?? abort(404));

        return redirect()->to(route($type ? 'book.event' : 'book.page', array_filter(['page' => $page->slug, 'type' => $type?->slug]) + $request->query()));
    }

    /** A page of the platform's own website, or else a hand-written one (App\Platform\SalesPages). */
    private function centralPage(Request $request, string $slug): Response
    {
        $written = app(SalesSite::class)->page($slug);
        if ($own = $this->own()->live()) {
            try {
                return $this->onOwnSite($own, fn (): Response => $this->publishedPage($request, $slug));
            } catch (NotFoundHttpException|ModelNotFoundException $missing) {
                $written ?? throw $missing;
            } catch (Throwable $failure) {
                $written ?? throw $failure;
                report($failure);
            }
        }
        abort_unless($written !== null, 404);

        return response()->view(...$written);
    }

    private function publishedPage(Request $request, string $slug): Response
    {
        $site = tenancy()->tenant;
        $page = $this->hasPageBuilder() ? $this->pages->publishedBySlugForCurrentTenant($slug) : null;
        if (! $page && isset(\App\Site\Policies::TITLES[$slug])) {
            $branding = $this->storefront->branding();
            $policy = app(\App\Services\SiteBusiness::class)->page($slug, $branding['content']['brand_name']);
            abort_unless($policy !== null && $this->storefront->isPublished(), 404);

            return response()->view('storefront.policy', ['policy' => $policy] + $branding + ['preview' => false]);
        }
        abort_unless($page, 404);
        if ($slug === '' && HotelBookingService::isHotelSite($site) && ! HotelBookingService::ownHome()) {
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

    /** Inside the platform's own website, for a request on the platform's own address. */
    private function onOwnSite(\App\Models\Tenant $site, Closure $render): Response
    {
        tenancy()->initialize($site);
        try {
            return app(\App\Services\SiteTraffic::class)->after($site, request(), $render());
        } finally {
            tenancy()->end();
        }
    }

    /** An address nothing answers to. It may have moved (App\Services\SiteTraffic). */
    public function lost(Request $request, InitializeActiveTenant $initialize): Response
    {
        abort_if($this->isCentral($request), 404);

        return $initialize->handle($request, fn (): Response => app(ExceptionHandler::class)->render($request, new NotFoundHttpException));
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
