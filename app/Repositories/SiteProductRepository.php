<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProduct;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SiteProductRepository
{
    public function all(Tenant $site): Collection
    {
        return $this->within($site, fn (): Collection => SiteProduct::query()->orderByDesc('id')->get());
    }

    public function create(Tenant $site, array $data): SiteProduct
    {
        return $this->within($site, function () use ($data): SiteProduct {
            $slug = Str::slug($data['name']);
            if ($slug === '' || strlen($slug) > 100 || SiteProduct::query()->where('slug', $slug)->exists()) {
                throw ValidationException::withMessages(['name' => 'You already have a product with this name, or the name has no letters or numbers. Choose a different name.']);
            }
            return SiteProduct::create([
                'slug' => $slug, 'name' => $data['name'], 'description' => $data['description'],
                'price_minor' => $data['price_minor'], 'currency' => 'INR',
                'stock_quantity' => $data['stock_quantity'], 'status' => $data['status'],
                'image_path' => $data['image_path'] ?? null,
            ]);
        });
    }

    public function find(Tenant $site, int $productId): SiteProduct
    {
        return $this->within($site, fn (): SiteProduct => SiteProduct::query()->findOrFail($productId));
    }

    public function update(Tenant $site, int $productId, array $data): SiteProduct
    {
        return $this->within($site, function () use ($productId, $data): SiteProduct {
            $product = SiteProduct::query()->findOrFail($productId);
            $product->update([
                'name' => $data['name'], 'description' => $data['description'],
                'price_minor' => $data['price_minor'], 'stock_quantity' => $data['stock_quantity'],
                'status' => $data['status'],
                'image_path' => $data['image_path'] ?? $product->image_path,
            ]);
            return $product;
        });
    }

    public function publishedForCurrentTenant(int $limit = 8, ?string $search = null, string $sort = 'newest'): Collection
    {
        $query = SiteProduct::query()->where('status', 'published');
        if ($search) {
            $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $query->where(fn ($q) => $q->where('name', 'ilike', $term)->orWhere('description', 'ilike', $term));
        }
        $query = match ($sort) {
            'price_low' => $query->orderBy('price_minor'),
            'price_high' => $query->orderByDesc('price_minor'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('id'),
        };
        return $query->limit($limit)->get();
    }

    /**
     * Inside the current tenant: products for the editor's picker, by id (in the order given) or
     * by a name search, newest first. Drafts are included so the owner sees what is selected.
     *
     * @param  list<int>  $ids
     */
    public function pickerForCurrentTenant(?string $search, array $ids, int $limit = 20): Collection
    {
        $query = SiteProduct::query();
        if ($ids !== []) {
            $found = $query->whereIn('id', $ids)->get()->keyBy('id');

            return new Collection(array_values(array_filter(array_map(static fn (int $id) => $found->get($id), $ids))));
        }
        if ($search !== null && $search !== '') {
            $term = '%'.addcslashes($search, '\\%_').'%';
            $query->where('name', 'ilike', $term);
        }

        return $query->orderByDesc('id')->limit($limit)->get();
    }

    public function publishedBySlugForCurrentTenant(string $slug): SiteProduct
    {
        return SiteProduct::query()->where('status', 'published')->where('slug', $slug)->firstOrFail();
    }

    /** All published products, ignoring any search (tells "no results" apart from an empty catalogue). */
    public function publishedCountForCurrentTenant(): int
    {
        return SiteProduct::query()->where('status', 'published')->count();
    }

    /** Other published products, newest first (the "more from the collection" row). */
    public function publishedExceptForCurrentTenant(int $exceptId, int $limit = 3): Collection
    {
        return SiteProduct::query()->where('status', 'published')->whereKeyNot($exceptId)
            ->orderByDesc('id')->limit($limit)->get();
    }

    private function within(Tenant $site, callable $callback): mixed
    {
        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
