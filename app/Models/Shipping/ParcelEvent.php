<?php

declare(strict_types=1);

namespace App\Models\Shipping;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a parcel's log. */
class ParcelEvent extends ShippingModel
{
    public $timestamps = false;

    protected $table = 'ship_events';

    protected $fillable = ['parcel_id', 'order_placed_at', 'at', 'kind', 'level', 'title', 'detail', 'place', 'who', 'mark'];

    protected $casts = ['order_placed_at' => 'datetime', 'at' => 'datetime'];

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class, 'parcel_id');
    }
}
