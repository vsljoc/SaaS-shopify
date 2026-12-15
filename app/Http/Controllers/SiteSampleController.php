<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SiteProduct;
use App\Models\SiteProject;
use App\Models\Tenant;
use App\Support\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Removes the sample products (store) or projects (website) a new site started with
 * (App\Site\StarterContent). The owner's own products and projects are never touched; orders keep
 * the names of sample products they contain.
 */
class SiteSampleController extends Controller
{
    public function destroy(Request $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $site);
        $store = $site->site_type === 'ecommerce';
        $removed = TenantScope::run($site, function () use ($store): int {
            $table = $store ? 'site_products' : 'site_projects';
            if (! DB::connection('tenant')->getSchemaBuilder()->hasColumn($table, 'sample')) {
                return 0;
            }

            return DB::connection('tenant')->transaction(fn (): int => ($store ? SiteProduct::query() : SiteProject::query())->where('sample', true)->delete());
        });
        $word = $store ? 'product' : 'project';

        return redirect()->route($store ? 'sites.products' : 'sites.projects', $site->id)
            ->with('status', $removed > 0 ? 'Removed '.$removed.' sample '.($removed === 1 ? $word : $word.'s').'.' : 'There were no sample '.$word.'s left.');
    }
}
