<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingCheckoutIntent extends Model
{
    protected $table = 'billing_checkout_intents';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'id', 'workspace_id', 'plan_id', 'actor_id', 'currency', 'interval',
        'amount_minor', 'provider', 'status', 'provider_session_id', 'expires_at',
    ];
    protected $casts = ['amount_minor' => 'integer', 'expires_at' => 'datetime'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
