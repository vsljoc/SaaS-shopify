<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One price of a plan version: a currency (INR or USD) and an interval (monthly or annual), in minor units. */
class BillingPlanPrice extends Model
{
    protected $table = 'billing_plan_prices';
    public $timestamps = false;
    protected $fillable = ['plan_id', 'currency', 'interval', 'amount_minor'];
    protected $casts = ['amount_minor' => 'integer'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BillingPlan::class, 'plan_id');
    }
}
