<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingSubscription extends Model
{
    protected $table = 'billing_subscriptions';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'workspace_id', 'plan_id', 'status', 'period_starts_at', 'period_ends_at', 'cancelled_at'];
    protected $casts = [
        'period_starts_at' => 'datetime',
        'period_ends_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
