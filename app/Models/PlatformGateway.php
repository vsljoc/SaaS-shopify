<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One payment account of the platform. Keys are stored encrypted. */
class PlatformGateway extends Model
{
    protected $fillable = ['provider', 'is_active', 'is_test_mode', 'api_key', 'api_secret', 'webhook_secret', 'extra', 'updated_by'];

    protected $hidden = ['api_key', 'api_secret', 'webhook_secret'];

    protected $attributes = ['is_active' => false, 'is_test_mode' => true];

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_test_mode' => 'boolean', 'extra' => 'array',
            'api_key' => 'encrypted', 'api_secret' => 'encrypted', 'webhook_secret' => 'encrypted'];
    }
}
