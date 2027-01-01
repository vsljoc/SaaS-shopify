<?php

declare(strict_types=1);

namespace App\Services\Billing;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Add-ons: more of one thing a plan limits, or a service the platform owner does by hand. They need a plan, end with its
 * period and renew with it. What a workspace bought keeps its own price and size (billing_workspace_addons).
 */
final class Addons
{
    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** What is on sale for these kinds of sites. @param list<string> $categories */
    public function offered(array $categories): Collection
    {
        return $this->db()->table('billing_addons')->where('active', true)
            ->where(fn ($q) => $q->whereNull('category')->orWhereIn('category', $categories))
            ->orderByDesc('repeats')->orderBy('monthly_minor')->orderBy('once_minor')->orderBy('name')->get();
    }

    /** What a workspace has now and pays for every period. */
    public function held(string $workspace): Collection
    {
        return $this->db()->table('billing_workspace_addons')->where('workspace_id', $workspace)->where('repeats', true)
            ->where('period_ends_at', '>', now())->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * How much the add-ons of these workspaces add to a limit. For a feature that is on or off, more than 0 means on.
     *
     * @param  list<string>  $workspaces
     * @return array<string, int>
     */
    public function extra(array $workspaces, string $key): array
    {
        if ($workspaces === []) {
            return [];
        }

        return $this->db()->table('billing_workspace_addons')->whereIn('workspace_id', $workspaces)->where('feature_key', $key)->where('period_ends_at', '>', now())
            ->groupBy('workspace_id')->selectRaw('workspace_id, sum(quantity * coalesce(amount, 1)) as extra')->pluck('extra', 'workspace_id')
            ->map(static fn ($extra): int => (int) $extra)->all();
    }

    /** What one period costs for what someone holds; null when it has no price for this interval. */
    public static function price(object $held, string $interval): ?int
    {
        $each = $interval === 'annual' ? $held->annual_minor : $held->monthly_minor;

        return $each === null ? null : (int) $each * (int) $held->quantity;
    }
}
