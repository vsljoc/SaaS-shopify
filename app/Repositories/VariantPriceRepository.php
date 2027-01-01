<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProduct;
use App\Models\Tenant\SiteProductVariant;
use Illuminate\Database\Eloquent\Collection;

/** Prices of the current tenant's store, for the shared inventory. Locks in the order of VariantStockRepository. */
class VariantPriceRepository
{
    public function __construct(private readonly VariantStockRepository $stock) {}

    /** What shoppers pay for each variant, page by page. @return list<array{id: int, price: int, currency: string}> */
    public function after(int $variantId, int $limit): array
    {
        return SiteProductVariant::query()->join('site_products as p', 'p.id', '=', 'site_product_variants.product_id')->where('p.sample', false)->where('site_product_variants.id', '>', $variantId)
            ->orderBy('site_product_variants.id')->limit($limit)->toBase()->selectRaw('site_product_variants.id as id, coalesce(site_product_variants.price_minor, p.price_minor) as price, p.currency as currency')->get()
            ->map(static fn (object $v): array => ['id' => (int) $v->id, 'price' => (int) $v->price, 'currency' => (string) $v->currency])->all();
    }

    /**
     * Sets prices, inside a transaction. A variant that costs something else than we knew was just changed by somebody:
     * it is left alone, and the next look finds it.
     *
     * @param  array<int, array{to: int, was: int}>  $wanted  by variant id
     * @return list<int> the variants that have the wanted price now
     */
    public function set(array $wanted): array
    {
        $products = SiteProductVariant::query()->whereKey(array_keys($wanted))->distinct()->pluck('product_id')->all();
        $variants = $this->stock->lockVariants(SiteProductVariant::query()->whereIn('product_id', $products)->pluck('id')->all())->groupBy('product_id');
        $done = [];
        foreach ($this->stock->lockProducts($products) as $product) {
            $mine = $variants->get($product->id) ?? new Collection;
            $prices = [];
            $set = [];
            foreach ($mine as $variant) {
                $now = $prices[$variant->id] = $variant->effectivePriceMinor($product);
                if (isset($wanted[$variant->id]) && $now === $wanted[$variant->id]['was']) {
                    $prices[$variant->id] = $wanted[$variant->id]['to'];
                    $set[] = (int) $variant->id;
                }
            }
            if ($set !== []) {
                $this->write($product, $mine, $prices);
                array_push($done, ...$set);
            }
        }

        return $done;
    }

    /** One price for all variants stands at the product; otherwise each that differs from it has its own. @param array<int, int> $prices by variant id */
    private function write(SiteProduct $product, Collection $variants, array $prices): void
    {
        if (count(array_unique($prices)) === 1) {
            $product->price_minor = reset($prices);
        }
        // A crossed-out price that is not higher any more would be wrong, and the database refuses it.
        if ($product->compare_at_minor !== null && $product->compare_at_minor <= $product->price_minor) {
            $product->compare_at_minor = null;
        }
        $product->save();
        foreach ($variants as $variant) {
            $variant->price_minor = $prices[$variant->id] === $product->price_minor ? null : $prices[$variant->id];
            if ($variant->compare_at_minor !== null && $variant->compare_at_minor <= $prices[$variant->id]) {
                $variant->compare_at_minor = null;
            }
            $variant->save();
        }
    }
}
