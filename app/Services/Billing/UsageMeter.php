<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Billing\FeatureCatalog;
use App\Services\Ai\AiPlans;
use App\Services\ToolSwitches;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/** What a workspace's plan includes, the limit in force (overrides included) and how much is used now. */
final class UsageMeter
{
    public function __construct(private readonly AiPlans $plans, private readonly ToolSwitches $tools) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** Counts we can take for the whole workspace. Site-level limits (products, storage) are shown on each site. */
    private function used(string $workspace, string $key): ?int
    {
        return match ($key) {
            'ai.assistants' => $this->db()->table('ai_assistants')->where(['workspace_id' => $workspace, 'active' => true])->count(),
            'ai.deployments' => $this->db()->table('ai_deployments')->where('workspace_id', $workspace)->count(),
            'ai.sources' => $this->db()->table('ai_knowledge_sources')->where('workspace_id', $workspace)->whereNull('revoked_at')->count(),
            'ai.knowledge_bytes' => (int) $this->db()->table('ai_knowledge_versions as v')->join('ai_knowledge_sources as s', 's.id', '=', 'v.source_id')->where('s.workspace_id', $workspace)->sum('v.stored_bytes'),
            'calendar.event_types' => $this->db()->table('cal_event_types')->where(['workspace_id' => $workspace, 'is_active' => true])->count(),
            'staff.seats' => $this->db()->table('workspace_memberships')->where('workspace_id', $workspace)->count(),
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

    /** @return array<string, list<array{key:string,label:string,limit:?int,used:?int,unit:?string,percent:?int,shown_limit:string,shown_used:?string}>> by group */
    public function rows(string $workspace, ?string $planId): array
    {
        if (! $planId) {
            return [];
        }
        $features = $this->db()->table('billing_plan_features')->where('plan_id', $planId)->pluck('feature_key')->all();
        $overrides = $this->db()->table('billing_admin_overrides')->where('workspace_id', $workspace)->where('expires_at', '>', now())->pluck('feature_key')->all();
        $out = [];
        foreach (FeatureCatalog::DEFINITIONS as $key => $def) {
            if ((! in_array($key, $features, true) && ! in_array($key, $overrides, true)) || $this->tools->hidesFeature($key)) {
                continue;
            }
            $limit = $this->plans->limit($workspace, $key);
            if ($limit === 0) {
                continue; // Not included.
            }
            $unlimited = $limit === PHP_INT_MAX;
            $used = $def['unit'] ? ($key === 'ai.monthly_credits' ? $this->creditsUsed($workspace, $limit) : $this->used($workspace, $key)) : null;
            $out[$def['group']][] = [
                'key' => $key, 'label' => $def['label'], 'unit' => $def['unit'], 'limit' => $unlimited ? null : $limit, 'used' => $used,
                'percent' => $used !== null && ! $unlimited && $limit > 0 ? (int) min(100, round(100 * $used / $limit)) : null,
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
