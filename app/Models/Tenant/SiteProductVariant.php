<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Models\SiteProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One buyable version of a product (e.g. Indigo / M) with its own SKU, stock, optional price
 * override and picture. A product without options has one variant titled "Default".
 */
class SiteProductVariant extends Model
{
    public const MAX_VARIANTS = 100;

    protected $connection = 'tenant';
    protected $table = 'site_product_variants';
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['product_id', 'sku', 'title', 'option_values', 'price_minor', 'compare_at_minor', 'stock_quantity',
        'is_active', 'media_id', 'position'];

    protected $attributes = ['title' => 'Default', 'option_values' => '{}'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'option_values' => 'array', 'price_minor' => 'integer', 'compare_at_minor' => 'integer',
            'stock_quantity' => 'integer', 'is_active' => 'boolean', 'media_id' => 'integer', 'position' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(SiteProduct::class, 'product_id');
    }

    /** The price a shopper pays for this variant, in paise. */
    public function effectivePriceMinor(SiteProduct $product): int
    {
        return $this->price_minor ?? (int) $product->price_minor;
    }

    public function isDefault(): bool
    {
        return $this->option_values === [] || $this->option_values === null;
    }
}
