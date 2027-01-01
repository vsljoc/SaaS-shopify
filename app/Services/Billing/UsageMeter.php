<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Billing\FeatureCatalog;
use App\Services\Ai\AiPlans;
use App\Services\Calendar\Video\VideoMinutes;
use App\Services\ToolSwitches;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/** What a workspace's plan includes, the limit in force (overrides included) and how much is used now. */
final class UsageMeter
{
    public function __construct(private readonly AiPlans $plans, private readonly ToolSwitches $tools, private readonly PlanLimits $limits, private readonly Addons $addons) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    private function used(string $workspace, string $key): ?int
    {
        if (in_array($key, PlanLimits::KEYS, true)) {
            return $this->limits->used($workspace, $key);
        }

        return match ($key) {
            'ai.assistants' => $this->db()->table('ai_assistants')->where(['workspace_id' => $workspace, 'active' => true])->count(),
            'ai.deployments' => $this->db()->table('ai_deployments')->where('workspace_id', $workspace)->count(),
            'ai.sources' => $this->db()->table('ai_knowledge_sources')->where('workspace_id', $workspace)->whereNull('revoked_at')->count(),
            'ai.knowledge_bytes' => (int) $this->db()->table('ai_knowledge_versions as v')->join('ai_knowledge_sources as s', 's.id', '=', 'v.source_id')->where('s.workspace_id', $workspace)->sum('v.stored_bytes'),
            'calendar.video' => app(VideoMinutes::class)->used($workspace),
            'calendar.event_types' => $this->db()->table('cal_event_types')->where(['workspace_id' => $workspace, 'is_active' => true])->count(),
            default => null,
        };
    }

    /** This cycle's included credits already spent (whole credits). */
    private function creditsUsed(string $workspace, int $limit): ?int
    {
        $account = $this->db()->table('ai_accounts')->where('workspace_id', $workspace)->value('id');
        $grants = $account ? $this->db()->table('ai_credit_grants')->where(['account_id' => $account, 'kind' => 'included'])->where('expires_at', '>', now()) : null;
        if (! $grants || ! (clone $grants)->exists()) {
            return null; // Not issued yet this cycle.
        }

        return max(0, $limit - intdiv((int) $grants->sum('remaining'), 1_000_000));
    }

    /**
     * Without a plan: what is free.
     *
     * @return array<string, list<array{key:string,label:string,limit:?int,used:?int,unit:?string,percent:?int,full:?string,shown_limit:string,shown_used:?string}>> by group
     */
    public function rows(string $workspace, ?string $planId): array
    {
        $features = $planId ? $this->db()->table('billing_plan_features')->where('plan_id', $planId)->pluck('feature_key')->merge($this->addons->held($workspace)->pluck('feature_key'))->all() : [];
        $store = $this->db()->table('tenants')->whereIn('workspace_id', $this->limits->group($workspace))->where('site_type', 'ecommerce')->exists();
        $overrides = $this->db()->table('billing_admin_overrides')->where('workspace_id', $workspace)->where('expires_at', '>', now())->pluck('feature_key')->all();
        $out = [];
        foreach (FeatureCatalog::DEFINITIONS as $key => $def) {
            $always = in_array($key, PlanLimits::KEYS, true) && ($key !== 'products.count' || $store);
            if ((! $always && ! in_array($key, $features, true) && ! in_array($key, $overrides, true)) || $this->tools->hidesFeature($key)) {
                continue;
            }
            $limit = in_array($key, PlanLimits::KEYS, true) ? ($this->limits->limit($workspace, $key) ?? PHP_INT_MAX) : $this->plans->limit($workspace, $key);
            if ($limit === 0) {
                continue; // Not included.
            }
            $unlimited = $limit === PHP_INT_MAX;
            $used = $def['unit'] ? ($key === 'ai.monthly_credits' ? $this->creditsUsed($workspace, $limit) : $this->used($workspace, $key)) : null;
            $out[$def['group']][] = [
                'key' => $key, 'label' => $def['label'], 'unit' => $def['unit'], 'limit' => $unlimited ? null : $limit, 'used' => $used,
                'percent' => $used !== null && ! $unlimited && $limit > 0 ? (int) min(100, round(100 * $used / $limit)) : null,
                'full' => $used === null || $unlimited || $used < $limit ? null : match (true) {
                    $key === 'inventory.orders' => 'Limit reached: new orders still count and your stock stays right, but you cannot add another marketplace once you are above it.',
                    $key === 'calendar.video' => 'Used up: a meeting that runs goes on, but no new one can start until next month. You can add minutes.',
                    $limit === 1 && in_array($key, PlanLimits::ALWAYS_ONE, true) => 'More than one needs a larger plan.',
                    default => 'Limit reached: new ones are blocked until you free some up or change plan.',
                },
                'shown_limit' => $def['unit'] === null ? 'Included' : ($unlimited ? 'Unlimited' : self::amount($limit, $def['unit']).($key === 'ai.monthly_credits' ? ' a month' : '')),
                'shown_used' => $used === null ? null : self::amount($used, $def['unit']),
            ];
        }

        return $out;
    }

    public static function amount(int $n, ?string $unit): string
    {
        if ($unit === FeatureCatalog::UNIT_BYTES) {
            foreach (['GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $suffix => $size) {
                if ($n >= $size) {
                    return rtrim(rtrim(number_format($n / $size, 1), '0'), '.').' '.$suffix;
                }
            }

            return $n.' B';
        }

        return number_format($n);
    }
}
