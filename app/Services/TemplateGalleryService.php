<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SiteTemplateRepository;
use App\Site\TemplateRegistry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class TemplateGalleryService
{
    public function __construct(
        private readonly SiteTemplateRepository $templates,
        private readonly TemplateCategoryService $categories,
    ) {}

    public function page(?string $kind, ?string $category, string $search): array
    {
        $categories = $kind === null ? $this->categories->all() : $this->categories->galleryForKind($kind);
        $selected = $categories->firstWhere('slug', $category)?->slug;
        $page = $this->templates->publishedPage($kind, $selected, $search);
        $page->through(static function ($row): array {
            $manifest = TemplateRegistry::manifest($row);
            $manifest['category_name'] = $row->templateCategory?->name ?? 'Uncategorized';
            $manifest['color_tags'] = (string) $row->color_tags;

            return $manifest;
        });

        return ['templates' => $page, 'categories' => $categories, 'selectedCategory' => $selected, 'search' => $search];
    }
}
