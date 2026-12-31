<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\SiteCollection;
use App\Models\Tenant\SiteMedia;
use App\Support\TenantScope;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Hand-picked product sets in the owner's order. Admin reads return plain arrays. */
class SiteCollectionRepository
{
    public function __construct(private readonly SiteMediaRepository $media) {}

    /** @return list<array{id: int, name: string, slug: string, status: string, products: int, thumb: ?string, updated_at: ?Carbon}> */
    public function list(Tenant $site): array
    {
        return TenantScope::run($site, function (): array {
            $collections = SiteCollection::query()->withCount('products')->orderBy('sort_order')->orderBy('name')->get();
            $thumbs = $this->thumbs($collections->pluck('image_media_id')->filter()->all());

            return $collections->map(fn (SiteCollection $c): array => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'slug' => (string) $c->slug,
                'status' => (string) $c->status,
                'products' => (int) $c->products_count,
                'thumb' => $c->image_media_id ? ($thumbs[(int) $c->image_media_id] ?? null) : null,
                'updated_at' => $c->updated_at,
            ])->all();
        });
    }

    /** @return list<array{id: int, name: string, status: string}> for the product form */
    public function optionsForCurrentTenant(): array
    {
        return SiteCollection::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'status'])
            ->map(fn (SiteCollection $c): array => ['id' => (int) $c->id, 'name' => (string) $c->name, 'status' => (string) $c->status])->all();
    }

    /** A collection with its products in order, for the form. */
    public function find(Tenant $site, int $collectionId): array
    {
        return TenantScope::run($site, function () use ($collectionId): array {
            $collection = SiteCollection::query()->findOrFail($collectionId);
            $ids = DB::connection('tenant')->table('site_collection_product')->where('collection_id', $collectionId)
                ->orderBy('sort_order')->orderBy('product_id')->pluck('product_id')->map(fn ($id) => (int) $id)->all();

            return [
                'collection' => $collection->toArray() + ['id' => (int) $collection->id],
                'products' => $this->productRowsForCurrentTenant($ids),
                'media' => $this->media->summariesForCurrentTenant(array_filter([(int) $collection->image_media_id])),
            ];
        });
    }

    /** Products in the given order (for a form that came back with errors). @param list<int> $ids */
    public function productRows(Tenant $site, array $ids): array
    {
        return TenantScope::run($site, fn (): array => $this->productRowsForCurrentTenant($ids));
    }

    public function mediaSummaries(Tenant $site, array $ids): array
    {
        return TenantScope::run($site, fn (): array => $this->media->summariesForCurrentTenant($ids));
    }

    public function create(Tenant $site, array $data): SiteCollection
    {
        return TenantScope::run($site, fn (): SiteCollection => $this->write(null, $data));
    }

    public function update(Tenant $site, int $collectionId, array $data): SiteCollection
    {
        return TenantScope::run($site, fn (): SiteCollection => $this->write($collectionId, $data));
    }

    public function delete(Tenant $site, int $collectionId): string
    {
        return TenantScope::run($site, function () use ($collectionId): string {
            $collection = SiteCollection::query()->findOrFail($collectionId);
            $name = (string) $collection->name;
            $collection->delete();

            return $name;
        });
    }

    private const NO_ADDRESS = 'Type a web address with letters or numbers, like "new-arrivals".';

    /** What the shop would refuse about a collection's address, before anything is written. Runs inside the site. */
    public function refusals(?int $collectionId, string $name, string $slug): array
    {
        if ($slug === '') {
            return $name !== '' && Str::slug($name) === '' ? ['slug' => self::NO_ADDRESS] : [];
        }

        return $this->taken($slug, $collectionId) ? ['slug' => $this->takenWords($slug)] : [];
    }

    private function taken(string $slug, ?int $collectionId): bool
    {
        return SiteCollection::query()->where('slug', $slug)->when($collectionId !== null, fn ($q) => $q->whereKeyNot($collectionId))->exists();
    }

    private function takenWords(string $slug): string
    {
        return 'Another collection already uses "'.$slug.'". Choose another address.';
    }

    private function write(?int $collectionId, array $data): SiteCollection
    {
        $db = DB::connection('tenant');
        try {
            return $db->transaction(function () use ($db, $collectionId, $data): SiteCollection {
                $collection = $collectionId === null ? new SiteCollection : SiteCollection::query()->lockForUpdate()->findOrFail($collectionId);
                $this->media->assertExistForCurrentTenant(array_filter(['image_media_id' => $data['image_media_id'] ?? null]), share: true);
                $ids = array_values(array_unique(array_map('intval', $data['products'] ?? [])));
                $found = $ids === [] ? [] : SiteProduct::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
                foreach ($ids as $i => $id) {
                    if (! in_array($id, $found, true)) {
                        throw ValidationException::withMessages(['products.'.$i => 'One of the products is no longer in your shop. Remove it and save again.']);
                    }
                }

                $typed = (string) ($data['slug'] ?? '');
                $slug = $typed !== '' ? $typed : trim(substr(Str::slug((string) $data['name']), 0, 80), '-');
                if ($slug === '') {
                    throw ValidationException::withMessages(['slug' => self::NO_ADDRESS]);
                }
                $taken = fn (string $s): bool => $this->taken($s, $collectionId);
                if ($taken($slug)) {
                    if ($typed !== '') {
                        throw ValidationException::withMessages(['slug' => $this->takenWords($slug)]);
                    }
                    for ($n = 2; $taken($candidate = trim(substr($slug, 0, 76), '-').'-'.$n); $n++);
                    $slug = $candidate;
                }

                $collection->fill([
                    'name' => $data['name'],
                    'slug' => $slug,
                    'description' => (string) ($data['description'] ?? ''),
                    'image_media_id' => $data['image_media_id'] ?? null,
                    'status' => $data['status'],
                    'seo_title' => (string) ($data['seo_title'] ?? ''),
                    'seo_description' => (string) ($data['seo_description'] ?? ''),
                ]);
                if ($collectionId === null) {
                    $collection->sort_order = (int) SiteCollection::query()->max('sort_order') + 1;
                }
                $collection->save();

                $db->table('site_collection_product')->where('collection_id', $collection->id)->delete();
                $rows = [];
                foreach ($ids as $position => $productId) {
                    $rows[] = ['collection_id' => $collection->id, 'product_id' => $productId, 'sort_order' => $position];
                }
                foreach (array_chunk($rows, 200) as $chunk) {
                    $db->table('site_collection_product')->insert($chunk);
                }

                return $collection;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Another collection already uses this address. Choose another.']);
        }
    }

    /** @param list<int> $ids @return list<array{id: int, name: string, status: string, price_minor: int, thumb: ?string}> */
    private function productRowsForCurrentTenant(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $products = SiteProduct::query()->whereIn('id', $ids)->with(['images' => fn ($q) => $q->with('media')])->get()->keyBy('id');
        $out = [];
        foreach ($ids as $id) {
            $p = $products->get($id);
            if (! $p) {
                continue;
            }
            $first = $p->images->first()?->media;
            $out[] = [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'status' => (string) $p->status,
                'price_minor' => (int) $p->price_minor,
                'thumb' => $first ? SiteMedia::urlFor($first->thumbPath()) : ($p->image_path ? SiteMedia::urlFor($p->image_path) : null),
            ];
        }

        return $out;
    }

    /** @return array<int, string> media id => thumbnail URL */
    private function thumbs(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $out = [];
        foreach ($ids === [] ? [] : SiteMedia::query()->whereIn('id', $ids)->get() as $m) {
            $out[(int) $m->id] = SiteMedia::urlFor($m->thumbPath());
        }

        return $out;
    }
}
