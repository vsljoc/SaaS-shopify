<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Catalogue\ManageCatalogueRequest;
use App\Http\Requests\Catalogue\SiteCollectionRequest;
use App\Models\Tenant;
use App\Services\SiteCollectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Collections in the site admin. */
class SiteCollectionController extends Controller
{
    public function __construct(private readonly SiteCollectionService $collections) {}

    public function index(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('sites.collections', ['site' => $site, 'collections' => $this->collections->list($request->user(), $site)]);
    }

    public function create(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('sites.collection-form', [
            'site' => $site,
            'form' => $this->collections->form($request->user(), $site, null, $this->oldProducts($request), $this->oldMediaIds($request)),
        ]);
    }

    public function edit(Request $request, string $tenantId, int $collectionId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('sites.collection-form', [
            'site' => $site,
            'form' => $this->collections->form($request->user(), $site, $collectionId, $this->oldProducts($request), $this->oldMediaIds($request)),
        ]);
    }

    public function store(SiteCollectionRequest $request, string $tenantId): RedirectResponse
    {
        $site = $request->site();
        $collection = $this->collections->create($request->user(), $site, $request->collection(), $request->file('image_file'));

        return redirect()->route('sites.collections', ['tenantId' => $site->id])->with('status', $collection->name.' saved.');
    }

    public function update(SiteCollectionRequest $request, string $tenantId, int $collectionId): RedirectResponse
    {
        $site = $request->site();
        $collection = $this->collections->update($request->user(), $site, $collectionId, $request->collection(), $request->file('image_file'));

        return redirect()->route('sites.collections', ['tenantId' => $site->id])->with('status', $collection->name.' saved.');
    }

    public function destroy(ManageCatalogueRequest $request, string $tenantId, int $collectionId): RedirectResponse
    {
        $site = $request->site();
        $name = $this->collections->delete($request->user(), $site, $collectionId);

        return redirect()->route('sites.collections', ['tenantId' => $site->id])->with('status', $name.' deleted. Its products stay in your shop.');
    }

    /** @return ?list<int> */
    private function oldProducts(Request $request): ?array
    {
        if (! $request->session()->hasOldInput('name')) {
            return null;
        }

        return array_values(array_filter(array_map(static fn ($id) => is_numeric($id) ? (int) $id : 0, (array) $request->old('products', []))));
    }

    /** @return list<int> */
    private function oldMediaIds(Request $request): array
    {
        return is_numeric($request->old('image_media_id')) ? [(int) $request->old('image_media_id')] : [];
    }
}
