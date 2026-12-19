<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Repositories\TemplateCategoryRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TemplateCategoryService
{
    public function __construct(private readonly TemplateCategoryRepository $categories) {}

    public function all(): \Illuminate\Support\Collection
    {
        return $this->categories->all();
    }

    public function galleryForKind(string $kind): \Illuminate\Support\Collection
    {
        return $this->categories->galleryForKind($kind);
    }

    public function create(User $actor, string $name): void
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $slug = Str::slug($name);
        if ($slug === '') {
            throw ValidationException::withMessages(['name' => 'Use letters or numbers in the category name.']);
        }
        if ($this->categories->all()->contains(fn ($category): bool => $category->slug === $slug)) {
            throw ValidationException::withMessages(['name' => 'This category already exists.']);
        }
        $this->categories->create(['name' => $name, 'slug' => $slug]);
    }

    public function delete(User $actor, int $id): void
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $category = $this->categories->find($id) ?? abort(404);
        $category->delete();
    }
}
