<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingProviderPrice extends Model
{
    protected $table = 'billing_provider_prices';
    protected $fillable = ['plan_id', 'currency', 'interval', 'provider', 'provider_price_id'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
