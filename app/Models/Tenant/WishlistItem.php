<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Models\SiteProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product a shopper saved for later. */
class WishlistItem extends Model
{
    protected $connection = 'tenant';

    protected $fillable = ['customer_id', 'product_id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(SiteProduct::class, 'product_id');
    }
}
