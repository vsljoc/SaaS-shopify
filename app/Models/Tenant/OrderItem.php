<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    /** Same as the PostgreSQL grammar's format; set here so dates still cast after tenancy ends (admin views render on the central connection). */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = [
        'order_id', 'product_id', 'product_name', 'product_image_path',
        'quantity', 'unit_price_minor', 'line_total_minor',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(\App\Models\SiteProduct::class, 'product_id');
    }
}
