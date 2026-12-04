<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Catalogue\DeleteCategoryRequest;
use App\Http\Requests\Catalogue\MoveCategoryRequest;
use App\Http\Requests\Catalogue\SiteCategoryRequest;
use App\Models\Tenant;
use App\Services\SiteCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The category tree in the site admin. */
class SiteCategoryController extends Controller
{
    public function __construct(private readonly SiteCategoryService $categories) {}

    public function index(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('sites.categories', ['site' => $site, 'tree' => $this->categories->tree($request->user(), $site)]);
    }

    public function create(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $parent = is_string($request->query('parent')) && ctype_digit($request->query('parent')) ? (int) $request->query('parent') : null;

        return view('sites.category-form', [
            'site' => $site,
            'form' => $this->categories->form($request->user(), $site, null, $this->oldMediaIds($request)),
            'parentId' => $parent,
        ]);
    }

    public function edit(Request $request, string $tenantId, int $categoryId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('sites.category-form', [
            'site' => $site,
            'form' => $this->categories->form($request->user(), $site, $categoryId, $this->oldMediaIds($request)),
            'parentId' => null,
        ]);
    }

    public function store(SiteCategoryRequest $request, string $tenantId): RedirectResponse
    {
        $site = $request->site();
        $category = $this->categories->create($request->user(), $site, $request->category(), $this->uploads($request));

        return redirect()->to(route('sites.categories', ['tenantId' => $site->id]).'#cat-'.$category->id)
            ->with('status', $category->name.' added.');
    }

    public function update(SiteCategoryRequest $request, string $tenantId, int $categoryId): RedirectResponse
    {
        $site = $request->site();
        $category = $this->categories->update($request->user(), $site, $categoryId, $request->category(), $this->uploads($request));

        return redirect()->to(route('sites.categories', ['tenantId' => $site->id]).'#cat-'.$category->id)
            ->with('status', $category->name.' saved.');
    }

    public function move(MoveCategoryRequest $request, string $tenantId, int $categoryId): RedirectResponse
    {
        $site = $request->site();
        $this->categories->move($request->user(), $site, $categoryId, (string) $request->validated('direction'));

        return redirect()->to(route('sites.categories', ['tenantId' => $site->id]).'#cat-'.$categoryId);
    }

    public function destroy(DeleteCategoryRequest $request, string $tenantId, int $categoryId): RedirectResponse
    {
        $site = $request->site();
        $moveTo = $request->validated('move_to');
        $done = $this->categories->delete($request->user(), $site, $categoryId, $moveTo !== null ? (int) $moveTo : null);
        $message = $done['name'].' deleted.';
        if ($done['products'] > 0) {
            $count = $done['products'].' '.($done['products'] === 1 ? 'product' : 'products');
            $message .= $done['moved_to'] !== null ? ' Its '.$count.' moved to '.$done['moved_to'].'.' : ' Its '.$count.' are no longer in it.';
        }

        return redirect()->route('sites.categories', ['tenantId' => $site->id])->with('status', $message);
    }

    /** @return array<string, \Illuminate\Http\UploadedFile> */
    private function uploads(SiteCategoryRequest $request): array
    {
        return array_filter([
            'image_media_id' => $request->file('image_file'),
            'banner_media_id' => $request->file('banner_file'),
        ]);
    }

    /** @return list<int> */
    private function oldMediaIds(Request $request): array
    {
        return array_values(array_filter(array_map(static fn ($id) => is_numeric($id) ? (int) $id : 0, [
            $request->old('image_media_id'), $request->old('banner_media_id'),
        ])));
    }
}
