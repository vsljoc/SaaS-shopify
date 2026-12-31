<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProduct;
use App\Models\Tenant\Order;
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
 * Every change is also written to stock_changes (StockChangeRepository), which keeps the store in
 * step with the shared inventory.
 *
 * Rows are locked FOR NO KEY UPDATE: it excludes every other stock writer (and FOR UPDATE), but
 * not the key-share locks that inserting a cart or order line referencing the row takes.
 */
class VariantStockRepository
{
    private const LOCK = 'for no key update';

    public function __construct(private readonly StockChangeRepository $changes) {}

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
    public function take(SiteProductVariant $variant, int $quantity, ?Order $order = null, ?int $unitPriceMinor = null): void
    {
        $variant->decrement('stock_quantity', $quantity);
        $this->changes->add(StockChangeRepository::SALE, [
            ['variant_id' => (int) $variant->id, 'product_id' => (int) $variant->product_id, 'quantity' => -$quantity, 'unit_price_minor' => $unitPriceMinor],
        ], $order);
    }

    /**
     * Puts quantities back on the variants that still exist and brings their products' totals in
     * step. Locks like checkout does.
     *
     * @param  array<int, int>  $quantities  variant id => quantity
     */
    public function putBack(array $quantities, ?Order $order = null): void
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
        $this->changes->add(StockChangeRepository::CANCEL, $variants->map(static fn (SiteProductVariant $v): array => [
            'variant_id' => (int) $v->id, 'product_id' => (int) $v->product_id, 'quantity' => (int) $quantities[$v->id],
        ])->values()->all(), $order);
    }

    /**
     * Moves variants by the difference the shared inventory asks for, never below zero. A variant with a newer
     * correction than the inventory knows of is left alone: two runs at once must not both correct it.
     *
     * @param  array<int, array{by: int, last: int}>  $wanted  variant id => difference and last known correction
     * @return list<int> variants that no longer exist
     */
    public function correct(array $wanted): array
    {
        $variants = $this->lockVariants(array_keys($wanted));
        $last = $this->changes->lastSync(array_keys($wanted));
        $rows = [];
        foreach ($variants as $id => $variant) {
            $by = max(0, $variant->stock_quantity + $wanted[$id]['by']) - $variant->stock_quantity;
            if ($by !== 0 && ($last[$id] ?? 0) === $wanted[$id]['last']) {
                $variant->increment('stock_quantity', $by);
                $rows[] = ['variant_id' => (int) $id, 'product_id' => (int) $variant->product_id, 'quantity' => $by];
            }
        }
        if ($rows !== []) {
            $products = array_column($rows, 'product_id');
            $this->lockProducts($products);
            $this->syncProductTotals($products);
            $this->changes->add(StockChangeRepository::SYNC, $rows);
        }

        return array_values(array_diff(array_keys($wanted), $variants->keys()->all()));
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
