<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformWebhookEvent extends Model
{
    protected $fillable = [
        'provider', 'provider_event_id', 'event_type', 'payload_sha256',
        'encrypted_payload', 'status', 'received_at', 'processed_at',
    ];
    protected $casts = ['received_at' => 'datetime', 'processed_at' => 'datetime'];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }
}
