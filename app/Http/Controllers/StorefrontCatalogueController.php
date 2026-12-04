<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\InitializeActiveTenant;
use App\Models\SiteProduct;
use App\Services\StorefrontContext;
use App\Site\Catalogue\ListingSource;
use App\Site\Catalogue\ProductListing;
use App\Site\Catalogue\ProductSearch;
use App\Site\Sections\MediaLookup;
use App\Site\Sections\RenderContext;
use App\Site\SiteRenderContextFactory;
use App\Support\SiteContent;
use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The store's catalogue pages on a tenant host (STORE.md §2): all products (/shop), a category by
 * its full path with everything below it (/shop/cloth/wear), a published collection in the owner's
 * order (/collections/{slug}) and search (/search?q=). Each is a filtered, sorted, paged listing
 * (App\Site\Catalogue\ProductListing) in the published theme. Nothing shows until the owner has
 * published the site; hidden categories, draft collections and unpublished products are 404s.
 */
class StorefrontCatalogueController extends Controller
{
    public function __construct(
        private readonly ProductListing $listing,
        private readonly SiteRenderContextFactory $contexts,
        private readonly StorefrontContext $storefront,
        private readonly MediaLookup $media,
    ) {}

    public function shop(Request $request, InitializeActiveTenant $initialize): Response
    {
        return $this->page($request, $initialize, function (RenderContext $ctx) use ($request): Response {
            $tree = $ctx->catalogue()->tree();
            $listing = $this->listing->run(ListingSource::all(), $request->query(), $ctx->pageUrl('shop'));
            $chips = array_map(fn (array $n) => ['label' => $n['name'], 'url' => $ctx->pageUrl('shop/'.$n['path']), 'current' => false], $tree->roots());

            return $this->view($ctx, $listing, [
                'kind' => 'shop',
                'title' => 'All products',
                'intro' => '',
                'crumbs' => [],
                'chips' => $chips,
                'chipsLabel' => 'Categories',
                'tree' => ['up' => null, 'current' => null, 'items' => $chips],
                'emptyTitle' => 'Nothing in the shop yet',
                'emptyText' => 'New pieces are on their way. Come back soon.',
                'currentUrl' => $ctx->pageUrl('shop'),
            ]);
        });
    }

    public function category(Request $request, InitializeActiveTenant $initialize, string $path): Response
    {
        return $this->page($request, $initialize, function (RenderContext $ctx) use ($request, $path): Response {
            $tree = $ctx->catalogue()->tree();
            $node = $tree->byPath(explode('/', $path));
            abort_unless($node, 404);
            $url = fn (array $n): string => $ctx->pageUrl('shop/'.$n['path']);
            $listing = $this->listing->run(ListingSource::category($node['id'], $tree->descendantIds($node['id'])), $request->query(), $url($node));

            $children = $tree->children($node['id']);
            $parent = $node['parent_id'] !== null ? $tree->node($node['parent_id']) : null;
            // A category with sub-categories offers them; a last-level one offers its siblings.
            $chipNodes = $children !== [] ? $children : ($parent ? $tree->children($parent['id']) : $tree->roots());
            $chips = array_map(fn (array $n) => ['label' => $n['name'], 'url' => $url($n), 'current' => $n['id'] === $node['id']], $chipNodes);
            $crumbs = [['label' => 'Shop', 'url' => $ctx->pageUrl('shop')]];
            foreach ($tree->ancestors($node['id']) as $ancestor) {
                $crumbs[] = ['label' => $ancestor['name'], 'url' => $url($ancestor)];
            }
            $banner = $node['banner_media_id'] ? ($this->media->resolve([$node['banner_media_id']])[$node['banner_media_id']] ?? null) : null;

            return $this->view($ctx, $listing, [
                'kind' => 'category',
                'title' => $node['name'],
                'intro' => $node['tagline'] !== '' ? $node['tagline'] : $node['description'],
                'banner' => $banner,
                'crumbs' => $crumbs,
                'chips' => count($chips) > 1 || $children !== [] ? $chips : [],
                'chipsLabel' => $children !== [] ? 'Categories in '.$node['name'] : 'Other categories',
                'tree' => [
                    'up' => $parent ? ['label' => $parent['name'], 'url' => $url($parent)] : ['label' => 'All products', 'url' => $ctx->pageUrl('shop')],
                    'current' => ['label' => $node['name'], 'url' => $url($node)],
                    'items' => array_map(fn (array $n) => ['label' => $n['name'], 'url' => $url($n), 'current' => false], $children),
                ],
                'seoTitle' => $node['seo_title'],
                'seoDescription' => $node['seo_description'] !== '' ? $node['seo_description'] : SiteContent::excerpt($node['tagline'] !== '' ? $node['tagline'] : $node['description'], 155),
                'emptyTitle' => 'Nothing in '.$node['name'].' yet',
                'emptyText' => 'New pieces are on their way. Have a look at the rest of the shop meanwhile.',
                'otherCategories' => array_map(fn (array $n) => ['label' => $n['name'], 'url' => $url($n)], array_values(array_filter($tree->roots(), static fn (array $n) => $n['id'] !== $node['id']))),
                'currentUrl' => $url($node),
            ]);
        });
    }

    public function collection(Request $request, InitializeActiveTenant $initialize, string $slug): Response
    {
        return $this->page($request, $initialize, function (RenderContext $ctx) use ($request, $slug): Response {
            $collection = $ctx->catalogue()->collectionBySlug($slug);
            abort_unless($collection, 404);
            $here = $ctx->pageUrl('collections/'.$collection['slug']);
            $listing = $this->listing->run(ListingSource::collection($collection['id']), $request->query(), $here);
            $banner = $collection['image_media_id'] ? ($this->media->resolve([$collection['image_media_id']])[$collection['image_media_id']] ?? null) : null;

            return $this->view($ctx, $listing, [
                'kind' => 'collection',
                'title' => $collection['name'],
                'intro' => $collection['description'],
                'banner' => $banner,
                'crumbs' => [['label' => 'Shop', 'url' => $ctx->pageUrl('shop')]],
                'chips' => [],
                'tree' => null,
                'seoTitle' => $collection['seo_title'],
                'seoDescription' => $collection['seo_description'] !== '' ? $collection['seo_description'] : SiteContent::excerpt($collection['description'], 155),
                'emptyTitle' => 'Nothing in '.$collection['name'].' yet',
                'emptyText' => 'This collection is still being put together. Have a look at the rest of the shop meanwhile.',
                'currentUrl' => $here,
            ]);
        });
    }

    public function search(Request $request, InitializeActiveTenant $initialize): Response
    {
        return $this->page($request, $initialize, function (RenderContext $ctx) use ($request): Response {
            $q = ProductSearch::clean($request->query('q'));
            $tree = $ctx->catalogue()->tree();
            $listing = $q !== ''
                ? $this->listing->run(ListingSource::search($q, array_column($tree->all(), 'id')), $request->query(), $ctx->pageUrl('search'), ['q' => $q])
                : null;
            $suggestions = array_map(fn (array $n) => ['label' => $n['name'], 'url' => $ctx->pageUrl('shop/'.$n['path'])], array_slice($tree->all(), 0, 8));
            $newest = $listing === null || $listing['total'] === 0
                ? SiteProduct::query()->where('status', 'published')->with(ProductListing::cardRelations())->orderByDesc('id')->limit(3)->get()
                : collect();

            return response()->view('sites.search', $this->storefront->branding($ctx) + [
                'q' => $q,
                'listing' => $listing,
                'suggestions' => $suggestions,
                'newest' => $newest,
                'noindex' => true,
                'currentUrl' => $ctx->pageUrl('search'),
            ]);
        });
    }

    /** @param Closure(RenderContext): Response $render */
    private function page(Request $request, InitializeActiveTenant $initialize, Closure $render): Response
    {
        abort_if(in_array($request->getHost(), config('tenancy.central_domains'), true), 404);

        // Render a missing page while the tenant is still initialised, so the store-styled 404 applies.
        return $initialize->handle($request, function () use ($request, $render): Response {
            try {
                $site = tenancy()->tenant;
                abort_unless($site->site_type === 'ecommerce' && $this->storefront->isPublished(), 404);
                $ctx = $this->contexts->forPublic($site, $request);
                abort_unless($ctx->catalogue()?->available(), 404);

                return $render($ctx);
            } catch (NotFoundHttpException|ModelNotFoundException $e) {
                return app(ExceptionHandler::class)->render($request, $e);
            }
        });
    }

    private function view(RenderContext $ctx, array $listing, array $data): Response
    {
        // Filtered, re-sorted and later pages repeat the first page's products: keep them out of search engines.
        $noindex = $listing['filtered'] || $listing['page'] > 1 || $listing['sort'] !== array_key_first($listing['sorts']);

        return response()->view('sites.listing', $this->storefront->branding($ctx) + $data + [
            'listing' => $listing,
            'banner' => null,
            'otherCategories' => [],
            'seoTitle' => '',
            'seoDescription' => '',
            'noindex' => $noindex,
        ]);
    }
}
