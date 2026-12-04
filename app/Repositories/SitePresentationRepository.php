<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use App\Support\TenantScope;
use Illuminate\Support\Facades\DB;

/**
 * Read access to the old single-page design (`site_settings` key `presentation`), which
 * `sites:convert-to-pages` moves into page-builder pages. Nothing writes it any more; the row is
 * kept for rollback.
 */
class SitePresentationRepository
{
    public function read(Tenant $site): array
    {
        return TenantScope::run($site, fn (): array => $this->readCurrentTenant());
    }

    public function readCurrentTenant(): array
    {
        $value = DB::connection('tenant')->table('site_settings')
            ->where('key', 'presentation')->value('value');

        return is_string($value) ? (json_decode($value, true) ?: []) : (is_array($value) ? $value : []);
    }
}
