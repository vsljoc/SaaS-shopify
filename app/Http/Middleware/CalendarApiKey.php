<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Calendar\ApiKeys;
use App\Services\Calendar\Webhooks;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Booking API: a workspace key in "Authorization: Bearer", the right for this route, the plan feature,
 * and a limit of 120 requests a minute per key. Answers are always JSON and never cached.
 */
class CalendarApiKey
{
    public function __construct(private readonly ApiKeys $keys, private readonly Webhooks $webhooks) {}

    public function handle(Request $request, Closure $next, string $scope)
    {
        $request->headers->set('Accept', 'application/json');
        $key = $this->keys->find((string) $request->bearerToken());
        if (! $key) {
            return $this->fail(401, 'Missing or unknown API key. Send it as "Authorization: Bearer <key>".');
        }
        if (! in_array($scope, json_decode($key->scopes, true) ?: [], true)) {
            return $this->fail(403, 'This API key does not have the "'.$scope.'" right.');
        }
        if (! $this->webhooks->enabled($key->workspace_id)) {
            return $this->fail(403, 'The booking API is not part of this workspace\'s plan.');
        }
        $limiter = 'cal-api:'.$key->id;
        if (RateLimiter::tooManyAttempts($limiter, ApiKeys::PER_MINUTE)) {
            return $this->fail(429, 'Too many requests. The limit is '.ApiKeys::PER_MINUTE.' a minute per key.')->header('Retry-After', (string) RateLimiter::availableIn($limiter));
        }
        RateLimiter::hit($limiter, 60);
        $db = DB::connection(config('tenancy.database.central_connection'));
        $workspace = $db->table('workspaces')->where('id', $key->workspace_id)->first();
        // A key acts as the person who made it, and stops working if they leave the workspace.
        $actor = User::on(config('tenancy.database.central_connection'))->find($key->created_by);
        $member = $actor && $workspace && ((int) $workspace->owner_id === (int) $actor->id || $db->table('workspace_memberships')->where(['workspace_id' => $workspace->id, 'user_id' => $actor->id])->whereIn('role', ['owner', 'admin'])->exists());
        if (! $member) {
            return $this->fail(401, 'This API key is no longer valid. Its creator no longer manages this workspace.');
        }
        if (! $key->last_used_at || now()->subMinutes(5)->gt($key->last_used_at)) {
            $db->table('cal_api_keys')->where('id', $key->id)->update(['last_used_at' => now()]);
        }
        $request->attributes->set('cal_workspace', $workspace);
        $request->attributes->set('cal_actor', $actor);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-RateLimit-Limit', (string) ApiKeys::PER_MINUTE);
        $response->headers->set('X-RateLimit-Remaining', (string) RateLimiter::remaining($limiter, ApiKeys::PER_MINUTE));

        return $response;
    }

    private function fail(int $status, string $message)
    {
        return response()->json(['message' => $message], $status)->header('Cache-Control', 'no-store');
    }
}
