<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SiteProductRequest;
use App\Models\Tenant;
use App\Repositories\SiteThemeRepository;
use App\Services\SiteProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Products in the site admin: the filtered list and the product form. */
class SiteProductController extends Controller
{
    public function __construct(
        private readonly SiteProductService $products,
        private readonly SiteThemeRepository $themes,
    ) {}

    public function index(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $filters = [
            'q' => mb_substr(trim((string) (is_string($request->query('q')) ? $request->query('q') : '')), 0, 100),
            'status' => in_array($request->query('status'), ['draft', 'published'], true) ? $request->query('status') : '',
            'category' => is_string($request->query('category')) && ctype_digit($request->query('category')) ? (int) $request->query('category') : 0,
            'stock' => in_array($request->query('stock'), ['in', 'low', 'out'], true) ? $request->query('stock') : '',
        ];
        $page = is_string($request->query('page')) && ctype_digit($request->query('page')) ? min((int) $request->query('page'), 100_000) : 1;

        return view('sites.products', [
            'site' => $site,
            'list' => $this->products->list($request->user(), $site, $filters, $page),
            'filters' => $filters,
        ]);
    }

    public function create(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('sites.product-form', [
            'site' => $site,
            'editing' => null,
            'form' => $this->products->form($request->user(), $site, null, $this->oldMediaIds($request)),
            'room' => $this->products->room($request->user(), $site),
        ]);
    }

    public function edit(Request $request, string $tenantId, int $productId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $form = $this->products->form($request->user(), $site, $productId, $this->oldMediaIds($request));

        return view('sites.product-form', [
            'site' => $site,
            'editing' => $form['product'],
            'form' => $form,
            // A product page is public only when the product and the homepage are both published.
            'sitePublished' => $this->themes->isLive($site),
        ]);
    }

    public function store(SiteProductRequest $request, string $tenantId): RedirectResponse
    {
        $site = $request->site();
        $result = $this->products->create($request->user(), $site, $request->product(), $this->uploads($request));

        return $this->saved($site, $result, 'Product saved.');
    }

    public function update(SiteProductRequest $request, string $tenantId, int $productId): RedirectResponse
    {
        $site = $request->site();
        $result = $this->products->update($request->user(), $site, $productId, $request->product(), $this->uploads($request));

        return $this->saved($site, $result, 'Product updated.');
    }

    public function destroy(Request $request, string $tenantId, int $productId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $name = $this->products->delete($request->user(), $site, $productId);

        return redirect()->route('sites.products', ['tenantId' => $site->id])->with('status', $name.' deleted. Orders that include it stay as they are.');
    }

    private function saved(Tenant $site, array $result, string $message): RedirectResponse
    {
        if ($result['review']) {
            return redirect()->route('sites.products.edit', ['tenantId' => $site->id, 'productId' => $result['product']->id])
                ->with('status', $message.' New variants start with 0 in stock: check the stock of each one below.');
        }

        return redirect()->route('sites.products', ['tenantId' => $site->id])->with('status', $message);
    }

    /** @return list<\Illuminate\Http\UploadedFile> */
    private function uploads(SiteProductRequest $request): array
    {
        $files = $request->file('new_images', []);

        return array_values(array_filter(is_array($files) ? $files : [$files]));
    }

    /** @return list<int> */
    private function oldMediaIds(Request $request): array
    {
        $ids = [];
        foreach ((array) $request->old('images', []) as $row) {
            if (is_array($row) && is_numeric($row['media_id'] ?? null)) {
                $ids[] = (int) $row['media_id'];
            }
        }

        return $ids;
    }
}
