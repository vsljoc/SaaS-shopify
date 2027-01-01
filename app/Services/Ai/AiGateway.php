<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Tenant;
use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Validation\ValidationException;

class AiGateway
{
    use AiDatabase;

    public function __construct(private AiCredits $credits, private AiProviderClient $client) {}

    public function plan(User $actor, Tenant $site, string $message, string $key): array
    {
        // Who works on a site uses the credits of its owner there, without being let into the owner's account.
        abort_unless($actor->isSuperAdmin() || $actor->can('manage', $site), 404);
        $workspace = $this->db()->table('workspaces')->where('id', $site->workspace_id)->firstOrFail();
        $account = $this->credits->account($workspace->id);
        $old = $this->db()->table('ai_requests')->where(['account_id' => $account->id, 'user_id' => $actor->id, 'idempotency_key' => $key])->first();
        if ($old) {
            abort_unless(hash_equals($old->payload_hash, hash('sha256', $site->id.'|'.$message)), 409, 'This request identifier was already used for different content.');
            if ($old->status === 'completed') {
                return json_decode($old->result, true, 512, JSON_THROW_ON_ERROR);
            }
            if ($old->status === 'failed') {
                throw ValidationException::withMessages(['message' => 'The previous request failed without a charge. Please submit again.']);
            }
        }
        $plans = app(AiPlans::class);
        $plans->sync($workspace->id);
        if (! $actor->isSuperAdmin()) {
            $decision = app(EntitlementService::class)->decide($actor, $site, 'ai.admin_assistant');
            if (! $decision->allowed) {
                throw ValidationException::withMessages(['message' => 'Editor AI is not part of your plan.']);
            }
        }
        $routes = $this->db()->table('ai_models as m')->join('ai_credentials as c', 'c.id', '=', 'm.credential_id')
            ->where('m.enabled', true)->where('c.enabled', true)->where('c.consent', true)
            ->where(fn ($q) => $q->whereNull('c.cooldown_until')->orWhere('c.cooldown_until', '<=', now()))
            ->when(! $actor->isSuperAdmin() && $plans->limit($workspace->id, 'ai.models.advanced') === 0, fn ($q) => $q->where('m.model_group', 'standard'))
            ->orderBy('m.priority')->orderBy('m.id')->limit(3)
            ->select('m.*', 'c.provider', 'c.secret', 'c.timeout_seconds')->get();
        if ($routes->isEmpty()) {
            throw ValidationException::withMessages(['message' => 'No AI provider is available. Ask the platform administrator to configure one.']);
        }
        $prices = [];
        $maximum = 0;
        foreach ($routes as $route) {
            $override = $this->db()->table('ai_price_overrides')->where(['user_id' => $actor->id, 'model_id' => $route->id])->first();
            $source = $override ?? $route;
            $prices[$route->id] = ['input_rate' => (int) $source->input_rate, 'cached_rate' => (int) $source->cached_rate, 'output_rate' => (int) $source->output_rate, 'version' => (int) $source->version, 'scope' => $override ? 'user' : 'model'];
            // Byte bound plus schema/system overhead for this strictly text-only, 500-character action.
            $bound = $prices[$route->id];
            $bound['input_rate'] = max($bound['input_rate'], $bound['cached_rate']);
            $maximum = max($maximum, AiCredits::charge($bound, strlen($message) + 8192, 0, (int) $route->max_output_tokens));
        }
        $request = $this->credits->reserve($account, (int) $actor->id, (string) $site->id, $key, hash('sha256', $site->id.'|'.$message), $maximum);
        if ($request->status === 'completed') {
            return json_decode($request->result, true, 512, JSON_THROW_ON_ERROR);
        }
        abort_unless($request->status === 'reserved', 409, 'This AI request is already running or failed. Start a new request to try again.');
        $claimed = $this->db()->table('ai_requests')->where('id', $request->id)->where('status', 'reserved')->update(['status' => 'running', 'updated_at' => now()]);
        abort_unless($claimed, 409, 'This request is already running.');
        try {
            foreach ($routes as $route) {
                $result = $this->client->request($route, $message);
                $this->db()->table('ai_attempts')->insert(['request_id' => $request->id, 'model_id' => $route->id, 'status' => $result['error'] ?? 'completed', 'input_tokens' => $result['usage']['input'] ?? null, 'output_tokens' => $result['usage']['output'] ?? null, 'created_at' => now()]);
                if (isset($result['plan'])) {
                    $this->db()->table('ai_credentials')->where('id', $route->credential_id)->update(['health' => 'healthy', 'cooldown_until' => null, 'updated_at' => now()]);
                    $this->credits->finish($request->id, $result['plan'], $result['usage'], $prices[$route->id], $route->model);

                    return $result['plan'];
                }
                $this->db()->table('ai_credentials')->where('id', $route->credential_id)->update(['health' => $result['error'], 'cooldown_until' => now()->addMinute(), 'updated_at' => now()]);
                if (! $result['retry']) {
                    break;
                }
            }
        } finally {
            // No-op after successful settlement; releases on every failure path.
            $this->credits->finish($request->id);
        }
        throw ValidationException::withMessages(['message' => 'AI is temporarily unavailable. Your credits were released. Please try again shortly.']);
    }
}
