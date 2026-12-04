<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant;
use LogicException;

/**
 * Runs work inside one site's tenant context. Central requests (the editor API, previews, console
 * commands) start and end tenancy around the callback; a request that is already inside that
 * same tenant (the public site) runs the callback as is and leaves tenancy alone. Running inside
 * another tenant is a programming error, never a silent switch.
 */
final class TenantScope
{
    public static function run(Tenant $site, callable $callback): mixed
    {
        if (tenancy()->initialized) {
            if ((string) tenancy()->tenant?->getTenantKey() !== (string) $site->getKey()) {
                throw new LogicException('Another site is already initialised in this request.');
            }

            return $callback();
        }

        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
