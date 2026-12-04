<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class PaymentGatewaySetting extends Model
{
    /** Same as the PostgreSQL grammar's format; set here so dates still cast after tenancy ends (admin views render on the central connection). */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['provider', 'is_active', 'is_test_mode', 'api_key', 'api_secret', 'webhook_secret', 'extra'];

    protected $hidden = ['api_key', 'api_secret', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_test_mode' => 'boolean',
            'extra' => 'array',
            'api_key' => 'encrypted',
            'api_secret' => 'encrypted',
            'webhook_secret' => 'encrypted',
        ];
    }
}
