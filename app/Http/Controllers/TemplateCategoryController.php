<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreTemplateCategoryRequest;
use App\Services\TemplateCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TemplateCategoryController extends Controller
{
    public function __construct(private readonly TemplateCategoryService $categories) {}

    public function store(StoreTemplateCategoryRequest $request): RedirectResponse
    {
        $this->categories->create($request->user(), trim($request->validated('name')));

        return back()->with('status', 'Template category added.');
    }

    public function destroy(Request $request, int $category): RedirectResponse
    {
        $this->categories->delete($request->user(), $category);

        return back()->with('status', 'Template category deleted. Its templates are now uncategorized.');
    }
}
