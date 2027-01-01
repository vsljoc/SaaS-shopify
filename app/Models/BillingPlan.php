<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingPlan extends Model
{
    protected $table = 'billing_plans';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'code', 'category', 'version', 'name', 'summary', 'highlighted', 'active', 'effective_at', 'deleted_at'];
    protected $casts = ['active' => 'boolean', 'highlighted' => 'boolean', 'effective_at' => 'datetime', 'deleted_at' => 'datetime'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    /** Four prices per version: INR and USD, monthly and annual. Never summed across currencies. */
    public function prices(): HasMany
    {
        return $this->hasMany(BillingPlanPrice::class, 'plan_id');
    }

    public function features(): HasMany
    {
        return $this->hasMany(BillingPlanFeature::class, 'plan_id');
    }

    /** The price in minor units for a currency and interval, or null when the version has none. */
    public function priceFor(string $currency, string $interval): ?int
    {
        return $this->prices->first(fn (BillingPlanPrice $price): bool => $price->currency === $currency && $price->interval === $interval)?->amount_minor;
    }
}
