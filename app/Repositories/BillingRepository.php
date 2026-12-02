<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\BillingSubscription;
use Illuminate\Support\Facades\DB;
use stdClass;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonInterface;

class BillingRepository
{
    public function currentSubscription(string $workspaceId, bool $lock = false): ?BillingSubscription
    {
        $query = BillingSubscription::query()->where('workspace_id', $workspaceId)
            ->whereIn('status', ['trialing', 'active', 'past_due'])
            ->orderByDesc('period_starts_at');

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function feature(string $planId, string $key): ?stdClass
    {
        return $this->central()->table('billing_plan_features')
            ->where('plan_id', $planId)->where('feature_key', $key)
            ->first(['enabled', 'limit_quantity']);
    }

    public function latestOverride(string $workspaceId, string $key): ?stdClass
    {
        return $this->central()->table('billing_admin_overrides')
            ->where('workspace_id', $workspaceId)->where('feature_key', $key)
            ->where('expires_at', '>', now())->orderByDesc('id')
            ->first(['enabled', 'limit_quantity']);
    }

    public function used(string $workspaceId, string $key, string $periodStart): int
    {
        return (int) ($this->central()->table('billing_usage_counters')
            ->where('workspace_id', $workspaceId)->where('feature_key', $key)
            ->where('period_start', $periodStart)->value('used') ?? 0);
    }

    /** @return array{status: string, used: int} */
    public function reserveUsage(string $workspaceId, string $key, string $periodStart,
        int $quantity, string $reference, ?int $limit): array
    {
        $table = $this->central()->table('billing_usage_counters');
        $table->insertOrIgnore([
            'workspace_id' => $workspaceId, 'feature_key' => $key,
            'period_start' => $periodStart, 'used' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $counter = $this->central()->table('billing_usage_counters')
            ->where('workspace_id', $workspaceId)->where('feature_key', $key)
            ->where('period_start', $periodStart)->lockForUpdate()->first(['id', 'used']);
        $used = (int) $counter->used;

        if ($this->central()->table('billing_usage_events')
            ->where('workspace_id', $workspaceId)->where('reference', $reference)->exists()) {
            return ['status' => 'duplicate', 'used' => $used];
        }
        if ($used > PHP_INT_MAX - $quantity
            || ($limit !== null && ($quantity > $limit || $used > $limit - $quantity))) {
            return ['status' => 'limit', 'used' => $used];
        }

        $this->central()->table('billing_usage_events')->insert([
            'workspace_id' => $workspaceId, 'feature_key' => $key,
            'period_start' => $periodStart, 'quantity' => $quantity,
            'reference' => $reference, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->central()->table('billing_usage_counters')->where('id', $counter->id)
            ->update(['used' => $used + $quantity, 'updated_at' => now()]);

        return ['status' => 'reserved', 'used' => $used + $quantity];
    }

    public function recordOverride(User $actor, Workspace $workspace, string $key,
        bool $enabled, ?int $limit, CarbonInterface $expiresAt, string $reason): void
    {
        $this->central()->table('billing_admin_overrides')->insert([
            'workspace_id' => $workspace->id,
            'actor_id' => $actor->id,
            'feature_key' => $key,
            'enabled' => $enabled,
            'limit_quantity' => $limit,
            'expires_at' => $expiresAt,
            'reason' => $reason,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function central(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}
