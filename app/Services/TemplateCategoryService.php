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
        if ($refusal = $this->refusal($name)) {
            throw ValidationException::withMessages(['name' => $refusal]);
        }
        $this->categories->create(['name' => $name, 'slug' => Str::slug($name)]);
    }

    /** Why a category can't have this name, or null when it can. */
    public function refusal(string $name): ?string
    {
        $slug = Str::slug($name);

        return match (true) {
            $slug === '' => 'Use letters or numbers in the category name.',
            $this->categories->all()->contains(fn ($category): bool => $category->slug === $slug) => 'This category already exists.',
            default => null,
        };
    }

    public function delete(User $actor, int $id): void
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $category = $this->categories->find($id) ?? abort(404);
        $category->delete();
    }
}
