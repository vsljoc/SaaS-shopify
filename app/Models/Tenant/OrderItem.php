<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Models\SiteProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an order. Name, variant title, SKU, picture path and prices are snapshots taken at
 * checkout, so the order still reads correctly after the product or variant changes or is deleted
 * (product_id and variant_id then become null).
 */
class OrderItem extends Model
{
    /** Same as the PostgreSQL grammar's format; set here so dates still cast after tenancy ends (admin views render on the central connection). */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = [
        'order_id', 'product_id', 'variant_id', 'product_name', 'variant_title', 'sku', 'product_image_path',
        'quantity', 'unit_price_minor', 'line_total_minor', 'tax_rate', 'tax_minor', 'discount_minor', 'hsn_code',
    ];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'variant_id' => 'integer', 'quantity' => 'integer',
            'unit_price_minor' => 'integer', 'line_total_minor' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(SiteProduct::class, 'product_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(SiteProductVariant::class, 'variant_id');
    }

    /** The variant bought ("Indigo / M"), or null for a product without options. */
    public function variantLabel(): ?string
    {
        $title = trim((string) $this->variant_title);

        return $title === '' || $title === 'Default' ? null : $title;
    }

    /** The SKU snapshot, or null when the variant had none. */
    public function skuLabel(): ?string
    {
        $sku = trim((string) $this->sku);

        return $sku === '' ? null : $sku;
    }
}
