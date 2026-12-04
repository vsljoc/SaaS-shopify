<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Repositories\SitePresentationRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Per-site summary for the account home: template, publish state and the counts that tell the
 * owner where work is waiting. Each active site is read inside its own tenant schema.
 */
final class SiteOverviewService
{
    private const MAX_SITES = 12;

    public function __construct(private readonly SitePresentationRepository $presentations) {}

    /**
     * @param  Collection<int, Tenant>  $sites
     * @return array<string, array<string, mixed>>
     */
    public function forSites(Collection $sites): array
    {
        $overview = [];
        // The listing selects a few columns only; tenancy needs the full record (schema name, data).
        $ids = $sites->where('status', 'active')->take(self::MAX_SITES)->pluck('id');
        foreach (Tenant::query()->whereKey($ids)->get() as $site) {
            try {
                tenancy()->initialize($site);
                $overview[$site->id] = $this->summarise($site);
            } catch (Throwable $failure) {
                Log::warning('Site overview unavailable', ['tenant_id' => $site->id, 'exception_type' => $failure::class]);
                $overview[$site->id] = null;
            } finally {
                $this->endTenancy();
            }
        }

        return $overview;
    }

    /** Open orders for one store, for the admin navigation badge. */
    public function openOrders(Tenant $site): ?int
    {
        if ($site->site_type !== 'ecommerce' || $site->status !== 'active') {
            return null;
        }
        try {
            tenancy()->initialize(Tenant::query()->findOrFail($site->getKey()));

            return DB::connection('tenant')->table('orders')->whereIn('status', Order::openStatuses())->count();
        } catch (Throwable) {
            return null;
        } finally {
            $this->endTenancy();
        }
    }

    /**
     * What the admin shell shows for the current site, read in one tenant context: whether a
     * homepage is live, whether a draft exists, and (stores only) the open-order count.
     * Call only when tenancy is not initialised. Null when the schema cannot be read.
     *
     * @return array{published: bool, has_draft: bool, open_orders: ?int}|null
     */
    public function shellState(Tenant $site): ?array
    {
        if ($site->status !== 'active') {
            return null;
        }
        try {
            tenancy()->initialize(Tenant::query()->findOrFail($site->getKey()));
            $presentation = $this->presentations->readCurrentTenant();

            return [
                'published' => ! empty($presentation['published']),
                'has_draft' => ! empty($presentation['draft']),
                'open_orders' => $site->site_type === 'ecommerce'
                    ? DB::connection('tenant')->table('orders')->whereIn('status', Order::openStatuses())->count()
                    : null,
            ];
        } catch (Throwable) {
            return null;
        } finally {
            $this->endTenancy();
        }
    }

    private function endTenancy(): void
    {
        try {
            tenancy()->end();
        } catch (Throwable) {
            // A failed initialise leaves nothing to revert.
        }
    }

    private function summarise(Tenant $site): array
    {
        $presentation = $this->presentations->readCurrentTenant();
        $db = DB::connection('tenant');
        $summary = [
            'template' => $presentation['published']['template_key'] ?? $presentation['draft']['template_key'] ?? null,
            'published' => ! empty($presentation['published']),
            'published_at' => $presentation['published_at'] ?? null,
            'has_draft' => ! empty($presentation['draft']),
        ];

        if ($site->site_type === 'ecommerce') {
            $summary['products'] = $db->table('site_products')->count();
            $summary['open_orders'] = $db->table('orders')->whereIn('status', Order::openStatuses())->count();
        } else {
            $summary['projects'] = $db->table('site_projects')->count();
            $summary['draft_projects'] = $db->table('site_projects')->where('status', 'draft')->count();
        }

        return $summary;
    }
}
