<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteTemplate;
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
        $page->through(self::card(...));

        return ['templates' => $page, 'categories' => $categories, 'selectedCategory' => $selected, 'search' => $search,
            'groups' => array_map($this->categories->galleryForKind(...), ['ecommerce' => 'ecommerce', 'dynamic_website' => 'dynamic_website'])];
    }

    /** A template someone already chose, which may be on another page of the gallery; null when it is not in it. */
    public function chosen(string $kind, string $key): ?array
    {
        $row = $this->templates->findByKey($key);

        return $row && $row->kind === $kind && $row->status === 'published' ? self::card($row) : null;
    }

    private static function card(SiteTemplate $row): array
    {
        return [
            'category_name' => $row->templateCategory?->name ?? 'Uncategorized',
            'color_tags' => (string) $row->color_tags,
        ] + TemplateRegistry::manifest($row);
    }
}
