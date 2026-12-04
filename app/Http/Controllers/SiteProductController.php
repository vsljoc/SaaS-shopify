<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SiteProductRequest;
use App\Models\Tenant;
use App\Services\SitePresentationService;
use App\Services\SiteProductService;
use App\Support\ImageProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiteProductController extends Controller
{
    public function __construct(
        private readonly SiteProductService $products,
        private readonly ImageProcessor $images,
        private readonly SitePresentationService $presentations,
    ) {}

    public function index(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        return view('sites.products', [
            'site' => $site,
            'products' => $this->products->all($request->user(), $site),
        ]);
    }

    public function create(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->products->ensureCanManage($request->user(), $site);
        return view('sites.product-form', ['site' => $site, 'editing' => null]);
    }

    public function edit(Request $request, string $tenantId, int $productId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $product = $this->products->find($request->user(), $site, $productId);
        return view('sites.product-form', [
            'site' => $site,
            'editing' => $product,
            // A product page is public only when the product and the homepage are both published.
            'sitePublished' => $this->presentations->editorState($request->user(), $site)['published'] !== null,
        ]);
    }

    public function store(SiteProductRequest $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $data = $request->validated();
        $data['price_minor'] = $this->minorUnits($data['price']);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->images->store($request->file('image'), 'sites/'.$site->id.'/products', 1600, 1600);
        }
        $this->products->create($request->user(), $site, $data);
        return redirect()->route('sites.products', ['tenantId' => $site->id])->with('status', 'Product saved.');
    }

    public function update(SiteProductRequest $request, string $tenantId, int $productId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $data = $request->validated();
        $data['price_minor'] = $this->minorUnits($data['price']);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->images->store($request->file('image'), 'sites/'.$site->id.'/products', 1600, 1600);
        }
        $this->products->update($request->user(), $site, $productId, $data);
        return redirect()->route('sites.products', ['tenantId' => $site->id])->with('status', 'Product updated.');
    }

    private function minorUnits(string $price): int
    {
        [$rupees, $paise] = array_pad(explode('.', $price, 2), 2, '');
        return ((int) $rupees * 100) + (int) str_pad($paise, 2, '0');
    }
}
