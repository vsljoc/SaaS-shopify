<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\TemplateCategory;
use Illuminate\Support\Collection;

class TemplateCategoryRepository
{
    public function all(): Collection
    {
        return TemplateCategory::query()->orderBy('sort_order')->orderBy('name')->get();
    }

    public function galleryForKind(string $kind): Collection
    {
        $shown = fn ($q) => $q->where('kind', $kind)->where('status', 'published');

        return TemplateCategory::query()->whereHas('templates', $shown)->withCount(['templates' => $shown])
            ->orderBy('sort_order')->orderBy('name')->get();
    }

    public function create(array $attributes): TemplateCategory
    {
        return TemplateCategory::query()->create($attributes);
    }

    public function idBySlug(string $slug): ?int
    {
        return TemplateCategory::query()->where('slug', $slug)->value('id');
    }

    public function find(int $id): ?TemplateCategory
    {
        return TemplateCategory::query()->find($id);
    }
}
