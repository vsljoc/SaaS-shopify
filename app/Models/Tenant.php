<?php

namespace App\Models;

use Illuminate\Support\Str;
use LogicException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    protected $fillable = ['id', 'owner_id', 'workspace_id', 'store_name', 'slug', 'platform_host', 'site_type', 'schema_name', 'status'];

    public static function getCustomColumns(): array
    {
        return ['id', 'owner_id', 'workspace_id', 'store_name', 'slug', 'platform_host', 'site_type', 'schema_name', 'status', 'incident_id'];
    }

    public static function schemaFor(string $id): string
    {
        if (! Str::isUuid($id)) {
            throw new LogicException('Invalid provisioning identifier.');
        }

        return 'tenant_'.str_replace('-', '', strtolower($id));
    }
}
