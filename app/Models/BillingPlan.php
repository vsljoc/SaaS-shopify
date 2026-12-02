<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingPlan extends Model
{
    protected $table = 'billing_plans';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'code', 'category', 'version', 'name', 'active', 'effective_at'];
    protected $casts = ['active' => 'boolean', 'effective_at' => 'datetime'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
