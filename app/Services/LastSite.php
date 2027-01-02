<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Collection;

/** The site whose own screens stand in the menu while the page belongs to no site: the one opened last. */
final class LastSite
{
    private const KEY = 'shell.site';

    public function remember(Tenant $site): void
    {
        session([self::KEY => $site->id]);
    }

    /**
     * Whole records only: the list of sites has a few columns, and a hotel is told by its template.
     *
     * @param  Collection<int, Tenant>  $sites  the sites this person can open
     */
    public function of(Collection $sites): ?Tenant
    {
        $active = $sites->where('status', 'active');
        $id = $active->firstWhere('id', session(self::KEY))?->id ?? $active->first()?->id;

        return $id === null ? null : Tenant::query()->find($id);
    }
}
