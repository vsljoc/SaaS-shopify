<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One catalogue feature granted (or not) by a plan version, with an optional limit (null = unlimited). */
class BillingPlanFeature extends Model
{
    protected $table = 'billing_plan_features';
    public $timestamps = false;
    protected $fillable = ['plan_id', 'feature_key', 'enabled', 'limit_quantity'];
    protected $casts = ['enabled' => 'boolean', 'limit_quantity' => 'integer'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BillingPlan::class, 'plan_id');
    }
}
