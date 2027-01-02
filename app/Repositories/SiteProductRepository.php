<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\SiteCategory;
use App\Models\Tenant\SiteCollection;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SiteProductOption;
use App\Models\Tenant\SiteProductVariant;
use App\Support\Stock;
use App\Support\TenantScope;
use App\Support\VariantPlanner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Store products. The catalogue admin writes through save(), which keeps the invariants of
 * design/notes/STORE.md §1 in one transaction: at least one variant, a single "Default" variant
 * without options, one variant per combination with options (existing variants kept by
 * VariantPlanner), unique SKUs, and site_products.stock_quantity = stock of its active variants.
 * Variants are locked in id order before the product row, the same order checkout uses.
 *
 * The *ForCurrentTenant methods below the admin ones are storefront and editor reads.
 */
class SiteProductRepository
{
    public const PER_PAGE = 10;

    public function __construct(
        private readonly SiteMediaRepository $media,
        private readonly SiteCategoryRepository $categories,
        private readonly SiteCollectionRepository $collections,
        private readonly StockChangeRepository $changes,
    ) {}

    public function all(Tenant $site): Collection
    {
        return TenantScope::run($site, fn (): Collection => SiteProduct::query()->orderByDesc('id')->get());
    }

    public function find(Tenant $site, int $productId): SiteProduct
    {
        return TenantScope::run($site, fn (): SiteProduct => SiteProduct::query()->findOrFail($productId));
    }

    /**
     * Deletes a product with its variants, gallery, reviews and its lines in carts. Orders keep their own copy of the
     * name and the price; pictures stay in the media library. Locks in the order checkout uses: variants, then product.
     *
     * @return string its name
     */
    public function delete(Tenant $site, int $productId): string
    {
        return TenantScope::run($site, fn (): string => DB::connection('tenant')->transaction(function () use ($productId): string {
            $variants = SiteProductVariant::query()->where('product_id', $productId)->orderBy('id')->lockForUpdate()->get(['id', 'stock_quantity']);
            $product = SiteProduct::query()->lockForUpdate()->findOrFail($productId);
            $name = (string) $product->name;
            $product->delete();
            $this->changes->add(StockChangeRepository::REMOVED, $variants->map(static fn (SiteProductVariant $v): array => [
                'variant_id' => (int) $v->id, 'product_id' => $productId, 'quantity' => -(int) $v->stock_quantity,
            ])->all(), null, auth()->id());

            return $name;
        }));
    }

    /** Older callers: name, description, price_minor, stock_quantity, status, optional image_path. */
    public function create(Tenant $site, array $data): SiteProduct
    {
        return $this->save($site, null, $this->legacy($data))['product'];
    }

    /** Older callers: updates the basics and, for a product without options, its stock. */
    public function update(Tenant $site, int $productId, array $data): SiteProduct
    {
        return $this->save($site, $productId, $this->legacy($data))['product'];
    }

    /**
     * Creates ($productId null) or updates a product from SiteProductRequest::product().
     *
     * @return array{product: SiteProduct, review: bool} review: options changed and new variants
     *         were made without rows from the form (no script), so their stock needs checking
     */
    public function save(Tenant $site, ?int $productId, array $data): array
    {
        try {
            return TenantScope::run($site, fn (): array => DB::connection('tenant')->transaction(fn (): array => $this->write($productId, $data)));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['sku' => 'Another product took one of these SKUs while you were editing. Choose another SKU.']);
        }
    }

    /**
     * The admin product list: search (name, address, SKU, tag), status, category (with its
     * sub-categories) and stock filters, newest first, $perPage a page.
     *
     * @param  array{q?: string, status?: string, category?: int, stock?: string}  $filters
     */
    public function paginate(Tenant $site, array $filters, int $page, int $perPage = self::PER_PAGE): array
    {
        return TenantScope::run($site, function () use ($filters, $page, $perPage): array {
            $tree = $this->categories->treeForCurrentTenant(false);
            $byId = array_column($tree, null, 'id');
            $query = SiteProduct::query();
            $q = trim((string) ($filters['q'] ?? ''));
            if ($q !== '') {
                $term = '%'.addcslashes($q, '\\%_').'%';
                $query->where(fn ($w) => $w->where('name', 'ilike', $term)->orWhere('slug', 'ilike', $term)
                    ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('site_product_variants as v')
                        ->whereColumn('v.product_id', 'site_products.id')->where('v.sku', 'ilike', $term))
                    ->orWhereRaw('tags @> ?::jsonb', [json_encode([mb_strtolower($q)], JSON_UNESCAPED_UNICODE)]));
            }
            if (in_array($filters['status'] ?? '', ['draft', 'published'], true)) {
                $query->where('status', $filters['status']);
            }
            $category = (int) ($filters['category'] ?? 0);
            if ($category > 0 && isset($byId[$category])) {
                $prefix = $byId[$category]['path'];
                $ids = array_column(array_filter($tree, static fn (array $c): bool => $c['path'] === $prefix || str_starts_with($c['path'], $prefix.'/')), 'id');
                $query->whereExists(fn ($s) => $s->selectRaw('1')->from('site_category_product as cp')
                    ->whereColumn('cp.product_id', 'site_products.id')->whereIn('cp.category_id', $ids));
            }
            match ($filters['stock'] ?? '') {
                'in' => $query->where('stock_quantity', '>', 0),
                'out' => $query->where('stock_quantity', '<=', 0),
                'low' => $query->whereExists(fn ($s) => $s->selectRaw('1')->from('site_product_variants as v')
                    ->whereColumn('v.product_id', 'site_products.id')->where('v.is_active', true)
                    ->whereBetween('v.stock_quantity', [1, Stock::LOW])),
                default => null,
            };
            $counted = fn ($q) => $q->withCount([
                'variants',
                'variants as active_variants_count' => fn ($v) => $v->where('is_active', true),
                'variants as sold_out_variants_count' => fn ($v) => $v->where('is_active', true)->where('stock_quantity', '<=', 0),
                'variants as low_variants_count' => fn ($v) => $v->where('is_active', true)->whereBetween('stock_quantity', [1, Stock::LOW]),
            ])->with(['images' => fn ($i) => $i->with('media'), 'categories'])->orderByDesc('id');

            $paginator = $counted(clone $query)->paginate($perPage, ['*'], 'page', max(1, $page));
            if ($paginator->isEmpty() && $paginator->currentPage() > 1 && $paginator->total() > 0) {
                $paginator = $counted(clone $query)->paginate($perPage, ['*'], 'page', $paginator->lastPage());
            }
            $rows = [];
            foreach ($paginator->items() as $p) {
                $first = $p->images->first()?->media;
                $primary = $p->categories->first(fn (SiteCategory $c) => (bool) $c->pivot->is_primary) ?? $p->categories->first();
                $rows[] = [
                    'id' => (int) $p->id,
                    'name' => (string) $p->name,
                    'slug' => (string) $p->slug,
                    'status' => (string) $p->status,
                    'price_minor' => (int) $p->price_minor,
                    'compare_at_minor' => $p->compare_at_minor,
                    'currency' => (string) ($p->currency ?: 'INR'),
                    'stock' => (int) $p->stock_quantity,
                    'variants' => (int) $p->variants_count,
                    'active_variants' => (int) $p->active_variants_count,
                    'sold_out_variants' => (int) $p->sold_out_variants_count,
                    'low_variants' => (int) $p->low_variants_count,
                    'thumb' => $first ? SiteMedia::urlFor($first->thumbPath()) : ($p->image_path ? SiteMedia::urlFor($p->image_path) : null),
                    'category' => $primary && isset($byId[(int) $primary->id]) ? implode(' › ', $byId[(int) $primary->id]['trail']) : null,
                    'updated_at' => $p->updated_at,
                    'sample' => (bool) ($p->sample ?? false),
                ];
            }

            return [
                'rows' => $rows,
                'pager' => $paginator->withQueryString(),
                'total' => $paginator->total(),
                'page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'tree' => $tree,
                'counts' => [
                    'all' => SiteProduct::query()->count(),
                    'published' => SiteProduct::query()->where('status', 'published')->count(),
                    'samples' => \Illuminate\Support\Facades\Schema::connection('tenant')->hasColumn('site_products', 'sample') ? SiteProduct::query()->where('sample', true)->count() : 0,
                ],
            ];
        });
    }

    /**
     * What the product form needs: the product (null when adding), the category tree, the
     * collections, and summaries of every picture it shows.
     *
     * @param  list<int>  $mediaIds  pictures the form came back with (old input)
     */
    public function formData(Tenant $site, ?int $productId, array $mediaIds = []): array
    {
        return TenantScope::run($site, function () use ($productId, $mediaIds): array {
            $product = null;
            if ($productId !== null) {
                $p = SiteProduct::query()->with(['images', 'options', 'variants', 'categories', 'collections'])->findOrFail($productId);
                $mediaIds = array_merge($mediaIds, $p->images->pluck('media_id')->all());
                $primary = $p->categories->first(fn (SiteCategory $c) => (bool) $c->pivot->is_primary);
                $product = [
                    'id' => (int) $p->id,
                    'slug' => (string) $p->slug,
                    'name' => (string) $p->name,
                    'short_description' => (string) $p->short_description,
                    'description' => (string) $p->description,
                    'price_minor' => (int) $p->price_minor,
                    'compare_at_minor' => $p->compare_at_minor,
                    'status' => (string) $p->status,
                    'featured' => (bool) $p->featured,
                    'weight_grams' => $p->weight_grams !== null ? (int) $p->weight_grams : null,
                    'tax_rate' => $p->tax_rate !== null ? (int) $p->tax_rate : null,
                    'hsn_code' => $p->hsn_code,
                    'stock_quantity' => (int) $p->stock_quantity,
                    'image_path' => $p->image_path,
                    'tags' => is_array($p->tags) ? $p->tags : [],
                    'details' => is_array($p->details) ? $p->details : [],
                    'seo_title' => (string) $p->seo_title,
                    'seo_description' => (string) $p->seo_description,
                    'updated_at' => $p->updated_at,
                    'images' => $p->images->map(fn ($i): array => ['media_id' => (int) $i->media_id, 'alt' => (string) $i->alt])->all(),
                    'options' => $p->options->map(fn (SiteProductOption $o): array => [
                        'name' => (string) $o->name,
                        'values' => array_values(array_map(static fn ($v): array => ['label' => (string) ($v['label'] ?? ''), 'swatch' => $v['swatch'] ?? null], is_array($o->values) ? $o->values : [])),
                    ])->all(),
                    'variants' => $p->variants->map(fn (SiteProductVariant $v): array => [
                        'id' => (int) $v->id,
                        'values' => is_array($v->option_values) ? $v->option_values : [],
                        'title' => (string) $v->title,
                        'sku' => $v->sku,
                        'price_minor' => $v->price_minor,
                        'stock' => (int) $v->stock_quantity,
                        'active' => (bool) $v->is_active,
                        'media_id' => $v->media_id,
                    ])->all(),
                    'categories' => $p->categories->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    'primary_category' => $primary ? (int) $primary->id : null,
                    'collections' => $p->collections->pluck('id')->map(fn ($id) => (int) $id)->all(),
                ];
            }

            return [
                'product' => $product,
                'tree' => $this->categories->treeForCurrentTenant(false),
                'collections' => $this->collections->optionsForCurrentTenant(),
                'media' => $this->media->summariesForCurrentTenant(array_map('intval', $mediaIds)),
            ];
        });
    }

    /**
     * What this shop would refuse about a product, before anything is written. Runs inside the site.
     *
     * @param array<string, string> $skus by form field
     * @return array<string, string> by form field
     */
    public function refusals(?int $productId, string $name, array $skus): array
    {
        $out = [];
        if ($productId === null && $name !== '' && ($refusal = $this->nameRefusal($name)) !== null) {
            $out['name'] = $refusal;
        }
        if (($taken = $this->takenSku($skus, $productId)) !== null) {
            $out[$taken[0]] = $taken[1];
        }

        return $out;
    }

    /** A new product's web address comes from its name, so two can't have the same. */
    private function nameRefusal(string $name): ?string
    {
        $slug = Str::slug($name);
        if ($slug !== '' && \Illuminate\Support\Facades\Schema::connection('tenant')->hasColumn('site_products', 'sample')
            && SiteProduct::query()->where('slug', $slug)->where('sample', true)->exists()) {
            return 'A sample product from your template has this name. Edit that sample into your product, or remove the samples first.';
        }

        return $slug === '' || strlen($slug) > 100 || SiteProduct::query()->where('slug', $slug)->exists()
            ? 'You already have a product with this name, or the name has no letters or numbers. Choose a different name.' : null;
    }

    /** The first SKU another product has: its key in $skus and the words for it. */
    private function takenSku(array $skus, ?int $productId): ?array
    {
        $clash = $skus === [] ? null : SiteProductVariant::query()->whereIn('sku', array_values($skus))
            ->when($productId !== null, fn ($q) => $q->where('product_id', '<>', $productId))->with('product:id,name')->first();

        return $clash === null ? null : [array_search($clash->sku, $skus, true), 'SKU '.$clash->sku.' is already used by '.($clash->product?->name ?? 'another product').'. Choose another.'];
    }

    /** One write, inside the tenant transaction. */
    private function write(?int $productId, array $d): array
    {
        $db = DB::connection('tenant');
        $sent = ($d['sent'] ?? []) + array_fill_keys(['options', 'sku', 'gallery', 'organisation', 'details', 'tags', 'short_description', 'seo', 'compare_at', 'featured'], true);
        $creating = $productId === null;
        if ($creating) {
            $sent = array_fill_keys(array_keys($sent), true);
        }

        $existing = $creating ? collect() : SiteProductVariant::query()->where('product_id', $productId)->orderBy('id')->lockForUpdate()->get();
        if ($creating) {
            $slug = Str::slug((string) $d['name']);
            if (($refusal = $this->nameRefusal((string) $d['name'])) !== null) {
                throw ValidationException::withMessages(['name' => $refusal]);
            }
            $product = new SiteProduct(['slug' => $slug, 'currency' => 'INR', 'stock_quantity' => 0, 'image_path' => $d['image_path'] ?? null]);
        } else {
            $product = SiteProduct::query()->lockForUpdate()->findOrFail($productId);
            if (array_key_exists('image_path', $d) && $d['image_path'] !== null) {
                $product->image_path = $d['image_path'];
            }
        }
        $hasOptions = ! $creating && SiteProductOption::query()->where('product_id', $productId)->exists();
        $touchVariants = $sent['options'] || ! $hasOptions;

        // References to other rows must exist in this site.
        $gallery = $sent['gallery'] ? array_map(static fn (array $i): int => (int) $i['media_id'], $d['images'] ?? [])
            : ($creating ? [] : array_map('intval', $db->table('site_product_images')->where('product_id', $productId)->pluck('media_id')->all()));
        $refs = [];
        foreach ($sent['gallery'] ? ($d['images'] ?? []) : [] as $i => $image) {
            $refs['images.'.$i.'.media_id'] = (int) $image['media_id'];
        }
        $this->media->assertExistForCurrentTenant($refs, share: true);
        if ($touchVariants) {
            foreach ($d['variants'] ?? [] as $k => $row) {
                if ($row['media_id'] !== null && ! in_array((int) $row['media_id'], $gallery, true)) {
                    throw ValidationException::withMessages([($row['values'] === [] ? 'sku' : 'variants.'.$k.'.media_id') => 'Choose the variant\'s picture from this product\'s pictures.']);
                }
            }
        }
        $categoryIds = [];
        $collectionIds = [];
        $primary = null;
        if ($sent['organisation']) {
            $categoryIds = array_values(array_unique(array_map('intval', $d['categories'] ?? [])));
            $found = $categoryIds === [] ? [] : SiteCategory::query()->whereIn('id', $categoryIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach ($categoryIds as $i => $id) {
                if (! in_array($id, $found, true)) {
                    throw ValidationException::withMessages(['categories.'.$i => 'One of the categories is no longer in your shop. Reload the page.']);
                }
            }
            $primary = $d['primary_category'] ?? null;
            if ($primary !== null && ! in_array($primary, $categoryIds, true)) {
                throw ValidationException::withMessages(['primary_category' => 'Choose the primary category from the ones you ticked.']);
            }
            $primary ??= $categoryIds[0] ?? null;
            $collectionIds = array_values(array_unique(array_map('intval', $d['collections'] ?? [])));
            $foundCollections = $collectionIds === [] ? [] : SiteCollection::query()->whereIn('id', $collectionIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach ($collectionIds as $i => $id) {
                if (! in_array($id, $foundCollections, true)) {
                    throw ValidationException::withMessages(['collections.'.$i => 'One of the collections is no longer in your shop. Reload the page.']);
                }
            }
        }

        // The product row.
        $product->name = $d['name'];
        $product->description = $d['description'];
        $product->price_minor = (int) $d['price_minor'];
        $product->status = $d['status'];
        if ($sent['short_description']) {
            $product->short_description = (string) ($d['short_description'] ?? '');
        }
        if ($sent['compare_at']) {
            $product->compare_at_minor = $d['compare_at_minor'] ?? null;
        }
        if ($product->compare_at_minor !== null && (int) $product->compare_at_minor <= (int) $product->price_minor) {
            // An older client changed the price past the MRP: drop the MRP rather than fail.
            $product->compare_at_minor = null;
        }
        if ($sent['featured']) {
            $product->featured = (bool) ($d['featured'] ?? false);
        }
        if ($sent['weight'] ?? false) {
            $product->weight_grams = $d['weight_grams'] ?? null;
        }
        if ($sent['tax'] ?? false) {
            $product->tax_rate = $d['tax_rate'] ?? null;
            $product->hsn_code = $d['hsn_code'] ?? null;
        }
        if ($sent['tags']) {
            $product->tags = array_values($d['tags'] ?? []);
        }
        if ($sent['details']) {
            $product->details = array_values($d['details'] ?? []);
        }
        if ($sent['seo']) {
            $product->seo_title = (string) ($d['seo_title'] ?? '');
            $product->seo_description = (string) ($d['seo_description'] ?? '');
        }
        $product->save();
        $productId = (int) $product->id;

        $review = false;
        if ($touchVariants) {
            $review = $this->writeVariants($productId, $d, $existing, $sent, $gallery);
        }

        if ($sent['gallery']) {
            $db->table('site_product_images')->where('product_id', $productId)->delete();
            $now = now();
            foreach (array_values($d['images'] ?? []) as $position => $image) {
                $db->table('site_product_images')->insert([
                    'product_id' => $productId, 'media_id' => (int) $image['media_id'], 'alt' => mb_substr((string) ($image['alt'] ?? ''), 0, 200),
                    'sort_order' => $position, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // A variant whose picture left the gallery falls back to the main picture.
            $db->table('site_product_variants')->where('product_id', $productId)->whereNotNull('media_id')
                ->when($gallery !== [], fn ($q) => $q->whereNotIn('media_id', $gallery))->update(['media_id' => null]);
        }

        if ($sent['organisation']) {
            $this->syncCategories($productId, $categoryIds, $primary);
            $this->syncCollections($productId, $collectionIds);
        }

        $product->stock_quantity = (int) $db->table('site_product_variants')->where('product_id', $productId)->where('is_active', true)->sum('stock_quantity');
        $product->save();

        return ['product' => $product, 'review' => $review];
    }

    /** Options and variants; returns true when new variants were made without rows from the form. */
    private function writeVariants(int $productId, array $d, \Illuminate\Support\Collection $existing, array $sent, array $gallery): bool
    {
        $db = DB::connection('tenant');
        $options = $d['options'] ?? [];
        $combos = VariantPlanner::combinations($options);
        $submitted = [];
        foreach ($d['variants'] ?? [] as $k => $row) {
            $submitted[VariantPlanner::key($row['values'])] = $row + ['index' => $k];
        }
        $requestedIds = [];
        foreach ($combos as $i => $combo) {
            $row = $submitted[VariantPlanner::key($combo['values'])] ?? null;
            if ($row !== null && $row['id'] !== null) {
                $requestedIds[$i] = (int) $row['id'];
            }
        }
        $ordered = $existing->all();
        usort($ordered, static fn (SiteProductVariant $a, SiteProductVariant $b): int => [(int) $a->position, (int) $a->id] <=> [(int) $b->position, (int) $b->id]);
        $current = array_map(static fn (SiteProductVariant $v): array => [
            'id' => (int) $v->id, 'option_values' => is_array($v->option_values) ? $v->option_values : [], 'stock_quantity' => (int) $v->stock_quantity,
        ], $ordered);
        $plan = VariantPlanner::match($combos, $current, $requestedIds);
        $byId = $existing->keyBy('id');

        $final = [];
        $review = false;
        foreach ($combos as $i => $combo) {
            $target = $plan['targets'][$i];
            $source = $target['source'] !== null ? $byId->get($target['source']) : null;
            $row = $submitted[VariantPlanner::key($combo['values'])] ?? null;
            if ($row === null && $source === null && count($combos) > 1) {
                $review = true;
            }
            if ($row !== null) {
                $stock = (int) $row['stock'];
                $sameRow = $source !== null && in_array($target['how'], ['exact', 'id'], true);
                if ($sameRow && $row['stock_was'] !== null) {
                    // Apply the owner's change to the stock as it is now, so orders placed while the form was open still count.
                    $stock = max(0, (int) $source->stock_quantity + ((int) $row['stock'] - (int) $row['stock_was']));
                }
                $sku = $combo['values'] === [] && ! $sent['sku'] ? $source?->sku : $row['sku'];
                $values = ['sku' => $sku, 'price_minor' => $row['price_minor'], 'stock' => $stock, 'active' => $row['active'], 'media_id' => $row['media_id']];
            } else {
                $values = [
                    'sku' => $source?->sku,
                    'price_minor' => $source?->price_minor,
                    'stock' => (int) ($source?->stock_quantity ?? 0) + $target['extra_stock'],
                    'active' => $source ? (bool) $source->is_active : true,
                    'media_id' => $source && in_array((int) $source->media_id, $gallery, true) ? $source->media_id : null,
                ];
            }
            $final[] = $values + ['id' => $source?->id, 'combo' => $combo, 'field' => $row !== null ? ($combo['values'] === [] ? 'sku' : 'variants.'.$row['index'].'.sku') : 'sku'];
        }

        // SKUs: unique within the product and across the shop.
        $skus = array_filter(array_map(static fn (array $f) => $f['sku'], $final));
        if (count($skus) !== count(array_unique($skus))) {
            $dupes = array_diff_assoc($skus, array_unique($skus));
            $first = array_key_first($dupes);
            throw ValidationException::withMessages([$final[$first]['field'] => 'Each variant needs its own SKU. '.$skus[$first].' is used twice.']);
        }
        if (($taken = $this->takenSku($skus, $productId)) !== null) {
            throw ValidationException::withMessages([$final[$taken[0]]['field'] => $taken[1]]);
        }

        // Options: replaced as a whole (nothing else points at them).
        $db->table('site_product_options')->where('product_id', $productId)->delete();
        $now = now();
        foreach (array_values($options) as $position => $option) {
            $db->table('site_product_options')->insert([
                'product_id' => $productId, 'name' => $option['name'], 'position' => $position,
                'values' => json_encode(array_map(static fn (array $v): array => array_filter(['label' => $v['label'], 'swatch' => $v['swatch'] ?? null], static fn ($x) => $x !== null), $option['values']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Variants: removals first, then free the kept SKUs so they can be swapped, then write.
        $keep = array_values(array_filter(array_map(static fn (array $f) => $f['id'], $final)));
        $gone = $existing->pluck('id')->map(fn ($id) => (int) $id)->diff($keep)->values()->all();
        if ($gone !== []) {
            $db->table('site_product_variants')->whereIn('id', $gone)->delete();
            $this->changes->add(StockChangeRepository::REMOVED, array_map(static fn (int $id): array => [
                'variant_id' => $id, 'product_id' => $productId, 'quantity' => -(int) $byId->get($id)->stock_quantity,
            ], $gone), null, auth()->id());
        }
        $added = [];
        $edited = [];
        if ($keep !== []) {
            $db->table('site_product_variants')->whereIn('id', $keep)->update(['sku' => null]);
        }
        foreach ($final as $position => $f) {
            $row = [
                'sku' => $f['sku'],
                'title' => mb_substr($f['combo']['title'], 0, 160),
                'option_values' => json_encode((object) $f['combo']['values'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'price_minor' => $f['price_minor'],
                'stock_quantity' => max(0, (int) $f['stock']),
                'is_active' => (bool) $f['active'],
                'media_id' => $f['media_id'],
                'position' => $position,
                'updated_at' => $now,
            ];
            if ($f['id'] !== null) {
                $db->table('site_product_variants')->where('id', $f['id'])->update($row);
                if ($row['stock_quantity'] !== (int) $byId->get($f['id'])->stock_quantity) {
                    $edited[] = ['variant_id' => (int) $f['id'], 'product_id' => $productId, 'quantity' => $row['stock_quantity'] - (int) $byId->get($f['id'])->stock_quantity];
                }
            } else {
                $id = (int) $db->table('site_product_variants')->insertGetId($row + ['product_id' => $productId, 'compare_at_minor' => null, 'created_at' => $now]);
                $added[] = ['variant_id' => $id, 'product_id' => $productId, 'quantity' => $row['stock_quantity']];
            }
        }
        $this->changes->add(StockChangeRepository::EDIT, $edited, null, auth()->id());
        $this->changes->add(StockChangeRepository::ADDED, $added, null, auth()->id());

        return $review;
    }

    /** @param list<int> $categoryIds */
    private function syncCategories(int $productId, array $categoryIds, ?int $primary): void
    {
        $db = DB::connection('tenant');
        $db->table('site_category_product')->where('product_id', $productId)->whereNotIn('category_id', $categoryIds === [] ? [0] : $categoryIds)->delete();
        $db->table('site_category_product')->where('product_id', $productId)->update(['is_primary' => false]);
        $have = $db->table('site_category_product')->where('product_id', $productId)->pluck('category_id')->map(fn ($id) => (int) $id)->all();
        foreach ($categoryIds as $categoryId) {
            if (! in_array($categoryId, $have, true)) {
                $next = (int) $db->table('site_category_product')->where('category_id', $categoryId)->max('sort_order') + 1;
                $db->table('site_category_product')->insert(['category_id' => $categoryId, 'product_id' => $productId, 'is_primary' => false, 'sort_order' => $next]);
            }
        }
        if ($primary !== null) {
            $db->table('site_category_product')->where('product_id', $productId)->where('category_id', $primary)->update(['is_primary' => true]);
        }
    }

    /** New memberships go to the end of the collection; existing ones keep their place. @param list<int> $collectionIds */
    private function syncCollections(int $productId, array $collectionIds): void
    {
        $db = DB::connection('tenant');
        $db->table('site_collection_product')->where('product_id', $productId)->whereNotIn('collection_id', $collectionIds === [] ? [0] : $collectionIds)->delete();
        $have = $db->table('site_collection_product')->where('product_id', $productId)->pluck('collection_id')->map(fn ($id) => (int) $id)->all();
        foreach ($collectionIds as $collectionId) {
            if (! in_array($collectionId, $have, true)) {
                $next = (int) $db->table('site_collection_product')->where('collection_id', $collectionId)->max('sort_order') + 1;
                $db->table('site_collection_product')->insert(['collection_id' => $collectionId, 'product_id' => $productId, 'sort_order' => $next]);
            }
        }
    }

    /** The shape save() takes, from the old create/update arrays. */
    private function legacy(array $data): array
    {
        return [
            'name' => $data['name'],
            'description' => $data['description'],
            'price_minor' => (int) $data['price_minor'],
            'status' => $data['status'],
            'image_path' => $data['image_path'] ?? null,
            'options' => [],
            'variants' => [['values' => [], 'id' => null, 'sku' => null, 'price_minor' => null, 'stock' => (int) ($data['stock_quantity'] ?? 0), 'stock_was' => null, 'active' => true, 'media_id' => null]],
            'sent' => array_fill_keys(['options', 'sku', 'gallery', 'organisation', 'details', 'tags', 'short_description', 'seo', 'compare_at', 'featured'], false),
        ];
    }

    /**
     * Inside the current tenant: the thumbnail URL of each product's main (first) gallery picture,
     * in two queries for any number of products. Products without a gallery are left out; callers
     * fall back to the legacy image_path (SiteContent::imageUrl).
     *
     * @param  list<int>  $productIds
     * @return array<int, string> product id => thumbnail URL
     */
    public function galleryThumbsForCurrentTenant(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $first = DB::connection('tenant')->table('site_product_images')
            ->selectRaw('distinct on (product_id) product_id, media_id')
            ->whereIn('product_id', $ids)->orderBy('product_id')->orderBy('sort_order')->orderBy('id')->get();
        $media = $first->isEmpty() ? collect() : SiteMedia::query()->whereIn('id', $first->pluck('media_id')->unique()->values()->all())->get()->keyBy('id');
        $out = [];
        foreach ($first as $row) {
            $picture = $media->get((int) $row->media_id);
            if ($picture) {
                $out[(int) $row->product_id] = SiteMedia::urlFor($picture->thumbPath());
            }
        }

        return $out;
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
}
