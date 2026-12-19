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
        return TemplateCategory::query()
            ->whereHas('templates', fn ($q) => $q->where('kind', $kind)->where('status', 'published'))
            ->orderBy('sort_order')->orderBy('name')->get();
    }

    public function create(array $attributes): TemplateCategory
    {
        return TemplateCategory::query()->create($attributes);
    }

    public function find(int $id): ?TemplateCategory
    {
        return TemplateCategory::query()->find($id);
    }
}
