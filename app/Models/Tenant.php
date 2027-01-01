<?php

namespace App\Models;

use App\Support\SiteMembers;
use Illuminate\Support\Str;
use LogicException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    protected $fillable = ['id', 'owner_id', 'workspace_id', 'store_name', 'slug', 'platform_host', 'site_type', 'schema_name', 'status', 'timezone', 'suspended_at', 'suspended_reason', 'closed_at', 'publish_at', 'publish_by', 'main_domain'];

    protected $casts = ['suspended_at' => 'datetime', 'closed_at' => 'datetime', 'publish_at' => 'datetime'];

    /** Whoever owns a site can open it from the first moment. */
    protected static function booted(): void
    {
        static::created(static function (Tenant $site): void {
            if ($site->owner_id !== null) {
                SiteMembers::put($site, (int) $site->owner_id, 'owner');
            }
        });
    }

    public static function getCustomColumns(): array
    {
        return ['id', 'owner_id', 'workspace_id', 'store_name', 'slug', 'platform_host', 'site_type', 'schema_name', 'status', 'incident_id', 'timezone', 'suspended_at', 'suspended_reason', 'closed_at', 'publish_at', 'publish_by', 'main_domain'];
    }

    /**
     * Public address of the site, keeping the current scheme and any non-default port so local
     * development links (e.g. http://kora.localhost:8010) open the right server.
     */
    public function publicUrl(string $path = '/'): string
    {
        // The platform's own website answers on the platform's own address.
        $own = app(\App\Services\OwnSite::class);
        if ($own->is($this)) {
            return $own->url($path);
        }
        $request = request();
        $scheme = $request?->getScheme() ?? 'https';
        $port = $request?->getPort();
        $portPart = $port && ! in_array((int) $port, [80, 443], true) ? ':'.$port : '';

        return $scheme.'://'.($this->main_domain ?: $this->platform_host).$portPart.'/'.ltrim($path, '/');
    }

    public static function schemaFor(string $id): string
    {
        if (! Str::isUuid($id)) {
            throw new LogicException('Invalid provisioning identifier.');
        }

        return 'tenant_'.str_replace('-', '', strtolower($id));
    }
}
