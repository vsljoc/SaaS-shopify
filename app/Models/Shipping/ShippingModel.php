<?php

declare(strict_types=1);

namespace App\Models\Shipping;

use Illuminate\Database\Eloquent\Model;

/** Parcels cross stores (one schedule follows them all), so they live on the central connection, not inside a store. */
abstract class ShippingModel extends Model
{
    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
