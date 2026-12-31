<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use App\Models\Tenant\SiteCategory;
use App\Models\Tenant\SiteMedia;
use App\Support\TenantScope;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The store's category tree (depth 0–3, slugs unique among siblings, no cycles) and which
 * products sit in each category. Reads for the admin return plain arrays so views never touch the
 * tenant connection after tenancy ends.
 */
class SiteCategoryRepository
{
    public function __construct(private readonly SiteMediaRepository $media) {}

    /**
     * Every category in tree order (parents before their children, siblings by sort order).
     *
     * @return list<array{id: int, parent_id: ?int, name: string, slug: string, path: string, trail: list<string>, depth: int,
     *     tagline: string, visible: bool, show_in_menu: bool, featured: bool, image_media_id: ?int, children: int,
     *     first: bool, last: bool, products: int, direct: int, thumb: ?string}>
     */
    public function tree(Tenant $site, bool $withCounts = true): array
    {
        return TenantScope::run($site, fn (): array => $this->treeForCurrentTenant($withCounts));
    }

    /** Same as tree(), inside the current tenant context. */
    public function treeForCurrentTenant(bool $withCounts = false): array
    {
        $all = SiteCategory::query()->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
        $byParent = [];
        foreach ($all as $category) {
            $byParent[(int) ($category->parent_id ?? 0)][] = $category;
        }
        $counts = $withCounts ? $this->subtreeCounts() : [];
        $direct = $withCounts ? $this->directCounts() : [];
        $thumbs = [];
        if ($withCounts) {
            $ids = $all->pluck('image_media_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
            foreach ($ids === [] ? [] : SiteMedia::query()->whereIn('id', $ids)->get() as $m) {
                $thumbs[(int) $m->id] = SiteMedia::urlFor($m->thumbPath());
            }
        }

        $out = [];
        $walk = function (int $parent, string $path, array $trail, int $depth) use (&$walk, &$out, $byParent, $counts, $direct, $thumbs): void {
            $siblings = $byParent[$parent] ?? [];
            foreach ($siblings as $i => $category) {
                $id = (int) $category->id;
                $slugPath = ltrim($path.'/'.$category->slug, '/');
                $names = [...$trail, (string) $category->name];
                $out[] = [
                    'id' => $id,
                    'parent_id' => $category->parent_id !== null ? (int) $category->parent_id : null,
                    'name' => (string) $category->name,
                    'slug' => (string) $category->slug,
                    'path' => $slugPath,
                    'trail' => $names,
                    'depth' => $depth,
                    'tagline' => (string) $category->tagline,
                    'visible' => (bool) $category->visible,
                    'show_in_menu' => (bool) $category->show_in_menu,
                    'featured' => (bool) $category->featured,
                    'image_media_id' => $category->image_media_id,
                    'children' => count($byParent[$id] ?? []),
                    'first' => $i === 0,
                    'last' => $i === count($siblings) - 1,
                    'products' => $counts[$id] ?? 0,
                    'direct' => $direct[$id] ?? 0,
                    'thumb' => $category->image_media_id ? ($thumbs[(int) $category->image_media_id] ?? null) : null,
                ];
                $walk($id, $slugPath, $names, $depth + 1);
            }
        };
        $walk(0, '', [], 0);

        return $out;
    }

    /** One category with what its form and delete panel need. */
    public function find(Tenant $site, int $categoryId): array
    {
        return TenantScope::run($site, function () use ($categoryId): array {
            $category = SiteCategory::query()->findOrFail($categoryId);
            $media = $this->media->summariesForCurrentTenant(array_filter([(int) $category->image_media_id, (int) $category->banner_media_id]));

            return [
                'category' => $category->toArray() + ['id' => (int) $category->id],
                'children' => SiteCategory::query()->where('parent_id', $categoryId)->count(),
                'products' => (int) DB::connection('tenant')->table('site_category_product')->where('category_id', $categoryId)->count(),
                'height' => $this->heightBelow($categoryId),
                'media' => $media,
            ];
        });
    }

    /** Media summaries for pictures the form shows (e.g. after a failed save). @param list<int> $ids */
    public function mediaSummaries(Tenant $site, array $ids): array
    {
        return TenantScope::run($site, fn (): array => $this->media->summariesForCurrentTenant($ids));
    }

    public function create(Tenant $site, array $data): SiteCategory
    {
        return TenantScope::run($site, fn (): SiteCategory => $this->write(null, $data));
    }

    public function update(Tenant $site, int $categoryId, array $data): SiteCategory
    {
        return TenantScope::run($site, fn (): SiteCategory => $this->write($categoryId, $data));
    }

    /** Swaps the category with its neighbour among its siblings. False when it is already at that end. */
    public function move(Tenant $site, int $categoryId, string $direction): bool
    {
        return TenantScope::run($site, fn (): bool => DB::connection('tenant')->transaction(function () use ($categoryId, $direction): bool {
            $category = SiteCategory::query()->lockForUpdate()->findOrFail($categoryId);
            $siblings = SiteCategory::query()
                ->when($category->parent_id === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $category->parent_id))
                ->orderBy('sort_order')->orderBy('name')->orderBy('id')->lockForUpdate()->get()->values();
            $index = $siblings->search(fn (SiteCategory $c): bool => (int) $c->id === $categoryId);
            $swap = $direction === 'up' ? $index - 1 : $index + 1;
            if ($index === false || $swap < 0 || $swap >= $siblings->count()) {
                return false;
            }
            $order = $siblings->all();
            [$order[$index], $order[$swap]] = [$order[$swap], $order[$index]];
            foreach ($order as $position => $sibling) {
                if ((int) $sibling->sort_order !== $position) {
                    $sibling->sort_order = $position;
                    $sibling->save();
                }
            }

            return true;
        }));
    }

    /**
     * Deletes a category without sub-categories. Its products can move to another category first;
     * a product whose primary category this was gets the new one (or its next category) as primary.
     *
     * @return array{name: string, products: int, moved_to: ?string}
     */
    public function delete(Tenant $site, int $categoryId, ?int $moveTo): array
    {
        return TenantScope::run($site, fn (): array => DB::connection('tenant')->transaction(function () use ($categoryId, $moveTo): array {
            $db = DB::connection('tenant');
            $category = SiteCategory::query()->lockForUpdate()->findOrFail($categoryId);
            if (SiteCategory::query()->where('parent_id', $categoryId)->exists()) {
                throw ValidationException::withMessages(['category' => 'Move or delete the sub-categories of '.$category->name.' first.']);
            }
            $target = null;
            if ($moveTo !== null) {
                $target = $moveTo === $categoryId ? null : SiteCategory::query()->find($moveTo);
                if ($target === null) {
                    throw ValidationException::withMessages(['move_to' => 'Choose another category from the list, or leave the products without this one.']);
                }
            }
            $rows = $db->table('site_category_product')->where('category_id', $categoryId)->orderBy('product_id')->lockForUpdate()->get();
            $next = $target ? (int) $db->table('site_category_product')->where('category_id', $target->id)->max('sort_order') + 1 : 0;
            foreach ($rows as $row) {
                $productId = (int) $row->product_id;
                if ($row->is_primary) {
                    $db->table('site_category_product')->where('category_id', $categoryId)->where('product_id', $productId)->update(['is_primary' => false]);
                }
                if ($target) {
                    $exists = $db->table('site_category_product')->where('category_id', $target->id)->where('product_id', $productId)->exists();
                    if (! $exists) {
                        $db->table('site_category_product')->insert(['category_id' => $target->id, 'product_id' => $productId, 'is_primary' => false, 'sort_order' => $next++]);
                    }
                }
                if ($row->is_primary) {
                    $promote = $target ? (int) $target->id : (int) ($db->table('site_category_product')->where('product_id', $productId)
                        ->where('category_id', '<>', $categoryId)->orderBy('sort_order')->orderBy('category_id')->value('category_id') ?? 0);
                    if ($promote > 0) {
                        $db->table('site_category_product')->where('category_id', $promote)->where('product_id', $productId)->update(['is_primary' => true]);
                    }
                }
            }
            $name = (string) $category->name;
            $category->delete();

            return ['name' => $name, 'products' => $rows->count(), 'moved_to' => $target?->name];
        }));
    }

    /** What the shop would refuse about a category's address, before anything is written. Runs inside the site. */
    public function refusals(?int $categoryId, ?int $parentId, string $name, string $slug): array
    {
        if ($slug === '') {
            return $name !== '' && $this->slugFrom($name) === '' ? ['slug' => self::NO_ADDRESS] : [];
        }

        return $this->taken($slug, $parentId, $categoryId) ? ['slug' => $this->takenWords($slug, SiteCategory::query()->find($parentId))] : [];
    }

    private const NO_ADDRESS = 'Type a web address with letters or numbers, like "sarees".';

    private function taken(string $slug, ?int $parentId, ?int $categoryId): bool
    {
        return SiteCategory::query()
            ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
            ->where('slug', $slug)->when($categoryId !== null, fn ($q) => $q->whereKeyNot($categoryId))->exists();
    }

    private function takenWords(string $slug, ?SiteCategory $parent): string
    {
        return 'Another category '.($parent ? 'under '.$parent->name : 'at the top level').' already uses "'.$slug.'". Choose another address.';
    }

    private function write(?int $categoryId, array $data): SiteCategory
    {
        $db = DB::connection('tenant');

        try {
            return $db->transaction(function () use ($db, $categoryId, $data): SiteCategory {
                $category = $categoryId === null ? new SiteCategory : SiteCategory::query()->lockForUpdate()->findOrFail($categoryId);
                $parentId = $data['parent_id'] ?? null;
                $parent = null;
                if ($parentId !== null) {
                    $parent = SiteCategory::query()->find($parentId);
                    if ($parent === null) {
                        throw ValidationException::withMessages(['parent_id' => 'That parent category no longer exists. Choose another.']);
                    }
                    if ($categoryId !== null && ($parentId === $categoryId || in_array($parentId, $this->descendantIds($categoryId), true))) {
                        throw ValidationException::withMessages(['parent_id' => 'A category can\'t sit inside itself or one of its own sub-categories.']);
                    }
                }
                $depth = $parent ? (int) $parent->depth + 1 : 0;
                $height = $categoryId === null ? 0 : $this->heightBelow($categoryId);
                if ($depth + $height > SiteCategory::MAX_DEPTH) {
                    throw ValidationException::withMessages(['parent_id' => $height > 0
                        ? 'This category has sub-categories, and categories go four levels deep at most. Choose a higher parent.'
                        : 'Categories go four levels deep at most, like Vastra › Sarees › Silk › Banarasi. Choose a higher parent.']);
                }
                $this->media->assertExistForCurrentTenant(array_filter([
                    'image_media_id' => $data['image_media_id'] ?? null,
                    'banner_media_id' => $data['banner_media_id'] ?? null,
                ]), share: true);

                $typed = (string) ($data['slug'] ?? '');
                $slug = $typed !== '' ? $typed : $this->slugFrom((string) $data['name']);
                if ($slug === '') {
                    throw ValidationException::withMessages(['slug' => self::NO_ADDRESS]);
                }
                $taken = fn (string $s): bool => $this->taken($s, $parentId, $categoryId);
                if ($taken($slug)) {
                    if ($typed !== '') {
                        throw ValidationException::withMessages(['slug' => $this->takenWords($slug, $parent)]);
                    }
                    $slug = $this->freeSlug($slug, $taken);
                }

                $moved = $categoryId === null || $category->parent_id !== $parentId;
                $category->fill([
                    'parent_id' => $parentId,
                    'name' => $data['name'],
                    'slug' => $slug,
                    'tagline' => (string) ($data['tagline'] ?? ''),
                    'description' => (string) ($data['description'] ?? ''),
                    'image_media_id' => $data['image_media_id'] ?? null,
                    'banner_media_id' => $data['banner_media_id'] ?? null,
                    'show_in_menu' => (bool) ($data['show_in_menu'] ?? true),
                    'featured' => (bool) ($data['featured'] ?? false),
                    'visible' => (bool) ($data['visible'] ?? true),
                    'depth' => $depth,
                    'seo_title' => (string) ($data['seo_title'] ?? ''),
                    'seo_description' => (string) ($data['seo_description'] ?? ''),
                ]);
                if ($moved) {
                    $category->sort_order = (int) SiteCategory::query()
                        ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
                        ->max('sort_order') + 1;
                }
                $category->save();
                if ($categoryId !== null && $height > 0) {
                    $this->redepth($db, (int) $category->id, $depth);
                }

                return $category;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Another category at this level already uses this address. Choose another.']);
        }
    }

    /** Distinct products in each category and everything below it. @return array<int, int> */
    private function subtreeCounts(): array
    {
        $rows = DB::connection('tenant')->select(
            'with recursive sub(root, id) as (
                select id, id from site_categories
                union all
                select sub.root, c.id from site_categories c join sub on c.parent_id = sub.id
            )
            select sub.root as id, count(distinct cp.product_id) as n
            from sub join site_category_product cp on cp.category_id = sub.id
            group by sub.root'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->id] = (int) $row->n;
        }

        return $out;
    }

    /** @return array<int, int> */
    private function directCounts(): array
    {
        return DB::connection('tenant')->table('site_category_product')->selectRaw('category_id, count(*) as n')
            ->groupBy('category_id')->pluck('n', 'category_id')->map(fn ($n) => (int) $n)->all();
    }

    /** @return list<int> */
    private function descendantIds(int $categoryId): array
    {
        return array_map('intval', array_column(DB::connection('tenant')->select(
            'with recursive sub(id) as (
                select id from site_categories where parent_id = ?
                union all
                select c.id from site_categories c join sub on c.parent_id = sub.id
            ) select id from sub', [$categoryId]
        ), 'id'));
    }

    /** How many levels sit below the category (0 when it has no children). */
    private function heightBelow(int $categoryId): int
    {
        return (int) (DB::connection('tenant')->selectOne(
            'with recursive sub(id, level) as (
                select id, 1 from site_categories where parent_id = ?
                union all
                select c.id, sub.level + 1 from site_categories c join sub on c.parent_id = sub.id
            ) select coalesce(max(level), 0) as h from sub', [$categoryId]
        )->h ?? 0);
    }

    private function redepth(ConnectionInterface $db, int $categoryId, int $depth): void
    {
        $db->update(
            'with recursive sub(id, level) as (
                select id, 1 from site_categories where parent_id = ?
                union all
                select c.id, sub.level + 1 from site_categories c join sub on c.parent_id = sub.id
            ) update site_categories set depth = ? + sub.level from sub where site_categories.id = sub.id', [$categoryId, $depth]
        );
    }

    private function slugFrom(string $name): string
    {
        return trim(substr(Str::slug($name), 0, 80), '-');
    }

    private function freeSlug(string $slug, callable $taken): string
    {
        for ($n = 2; $n < 1000; $n++) {
            $candidate = trim(substr($slug, 0, 80 - strlen((string) $n) - 1), '-').'-'.$n;
            if (! $taken($candidate)) {
                return $candidate;
            }
        }

        return $slug.'-'.Str::lower(Str::random(6));
    }
}
