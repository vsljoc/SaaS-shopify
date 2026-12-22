<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class SiteEmailSetting extends Model
{
    public function getConnectionName()
    {
        return config('tenancy.database.central_connection');
    }

    protected $primaryKey = 'tenant_id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['tenant_id', 'enabled', 'mailer', 'from_name', 'from_address', 'smtp_host',
        'smtp_port', 'smtp_scheme', 'smtp_username', 'encrypted_smtp_password'];

    protected $hidden = ['encrypted_smtp_password'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'smtp_port' => 'integer',
            'encrypted_smtp_password' => 'encrypted'];
    }
}
