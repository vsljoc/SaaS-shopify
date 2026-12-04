<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProduct;
use App\Models\Tenant\SiteProductVariant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Variant stock for the current tenant's store: what checkout takes and a cancellation puts back.
 *
 * Lock order (checkout, cancellation, and the catalogue's product save): variant rows first, then
 * product rows, each in id order, all inside one transaction. Writers that follow the same order
 * cannot deadlock with each other. After any variant stock change, syncProductTotals() keeps
 * site_products.stock_quantity equal to the sum of the product's active variants, in the same
 * transaction.
 *
 * Rows are locked FOR NO KEY UPDATE: it excludes every other stock writer (and FOR UPDATE), but
 * not the key-share locks that inserting a cart or order line referencing the row takes.
 */
class VariantStockRepository
{
    private const LOCK = 'for no key update';

    /**
     * @param  list<int>  $ids
     * @return Collection<int, SiteProduct> keyed by id
     */
    public function lockProducts(array $ids): Collection
    {
        $ids = $this->ids($ids);

        return $ids === [] ? new Collection : SiteProduct::query()->whereKey($ids)->orderBy('id')->lock(self::LOCK)->get()->keyBy('id');
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, SiteProductVariant> keyed by id
     */
    public function lockVariants(array $ids): Collection
    {
        $ids = $this->ids($ids);

        return $ids === [] ? new Collection : SiteProductVariant::query()->whereKey($ids)->orderBy('id')->lock(self::LOCK)->get()->keyBy('id');
    }

    /** Takes sold pieces off a variant locked by lockVariants(). */
    public function take(SiteProductVariant $variant, int $quantity): void
    {
        $variant->decrement('stock_quantity', $quantity);
    }

    /**
     * Puts quantities back on the variants that still exist and brings their products' totals in
     * step. Locks like checkout does.
     *
     * @param  array<int, int>  $quantities  variant id => quantity
     */
    public function putBack(array $quantities): void
    {
        $quantities = array_filter($quantities, static fn ($quantity): bool => (int) $quantity > 0);
        if ($quantities === []) {
            return;
        }
        $variants = $this->lockVariants(array_keys($quantities));
        $productIds = $variants->pluck('product_id')->all();
        $this->lockProducts($productIds);
        foreach ($variants as $variant) {
            $variant->increment('stock_quantity', (int) $quantities[$variant->id]);
        }
        $this->syncProductTotals($productIds);
    }

    /**
     * Sets each product's stock_quantity to the sum of its active variants' stock.
     *
     * @param  list<int>  $productIds
     */
    public function syncProductTotals(array $productIds): void
    {
        $productIds = $this->ids($productIds);
        if ($productIds === []) {
            return;
        }
        SiteProduct::query()->whereKey($productIds)->update([
            'stock_quantity' => DB::raw('coalesce((select sum(v.stock_quantity) from site_product_variants v where v.product_id = site_products.id and v.is_active), 0)'),
        ]);
    }

    /**
     * The variant a product without options sells. A product saved without any variant (the
     * catalogue always keeps one) gets its Default variant here, carrying the product's stock.
     */
    public function defaultVariant(SiteProduct $product): SiteProductVariant
    {
        $variants = SiteProductVariant::query()->where('product_id', $product->id)->orderBy('position')->orderBy('id')->get();
        $found = $variants->first(static fn (SiteProductVariant $variant): bool => $variant->isDefault()) ?? $variants->first();
        if ($found) {
            return $found;
        }

        return DB::transaction(function () use ($product): SiteProductVariant {
            $locked = SiteProduct::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            return SiteProductVariant::query()->where('product_id', $locked->id)->orderBy('position')->orderBy('id')->first()
                ?? SiteProductVariant::create([
                    'product_id' => $locked->id, 'title' => 'Default', 'stock_quantity' => max(0, (int) $locked->stock_quantity),
                    'is_active' => true, 'position' => 0,
                ]);
        });
    }

    /** @return list<int> */
    private function ids(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, static fn ($id): bool => $id !== null))));
        sort($ids);

        return $ids;
    }
}
