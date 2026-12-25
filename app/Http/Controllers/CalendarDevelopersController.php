<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Calendar\ApiKeys;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\Webhooks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** API keys and webhook addresses. Owners and admins only; the plan must include the API. */
final class CalendarDevelopersController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly ApiKeys $keys, private readonly Webhooks $webhooks) {}

    private function db(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    private function workspace(Request $r): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        abort_unless($this->access->canManage($r->user(), $workspace), 403, 'Only the workspace owner and admins can manage API keys and webhooks.');

        return $workspace;
    }

    private function enabledOrFail(object $workspace): void
    {
        abort_unless($this->webhooks->enabled($workspace->id), 403, 'The booking API and webhooks are not part of this workspace\'s plan.');
    }

    private function endpoint(object $workspace, int $id): object
    {
        $e = $this->db()->table('cal_webhook_endpoints')->where(['id' => $id, 'workspace_id' => $workspace->id])->first();
        abort_unless($e, 404);

        return $e;
    }

    private function back(object $workspace): RedirectResponse
    {
        return redirect()->route('calendar.developers', ['workspace' => $workspace->id]);
    }

    /**
     * Shows a new key or secret once. Not a session flash: background requests (balance refresh) can use
     * that up before the page loads. It waits encrypted for this person only, for 10 minutes, and is
     * removed when shown. The token in the address is useless without their session.
     */
    private function reveal(Request $r, object $workspace, array $data, string $status): RedirectResponse
    {
        $token = Str::random(32);
        Cache::put('cal-reveal:'.$r->user()->id.':'.$token, Crypt::encrypt($data), 600);

        return redirect()->route('calendar.developers', ['workspace' => $workspace->id, 'reveal' => $token])->with('status', $status);
    }

    private function revealed(Request $r): array
    {
        $token = (string) $r->query('reveal');
        if (! preg_match('/^[A-Za-z0-9]{32}$/', $token)) {
            return [];
        }
        $data = Cache::pull('cal-reveal:'.$r->user()->id.':'.$token);

        return $data ? (array) Crypt::decrypt($data) : [];
    }

    public function index(Request $r): \Illuminate\Http\Response
    {
        $workspace = $this->workspace($r);
        $shown = $this->revealed($r);
        $endpoints = $this->db()->table('cal_webhook_endpoints')->where('workspace_id', $workspace->id)->orderBy('id')->get();
        $recent = $endpoints->isEmpty() ? collect() : $this->db()->table('cal_outgoing_events')->whereIn('endpoint_id', $endpoints->pluck('id'))
            ->orderByDesc('id')->limit(30)->get(['id', 'endpoint_id', 'event', 'attempts', 'delivered_at', 'gave_up_at', 'next_attempt_at', 'last_status', 'last_error', 'created_at']);

        return response()->view('calendar.developers', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()), 'manage' => true,
            'enabled' => $this->webhooks->enabled($workspace->id),
            'keys' => $this->db()->table('cal_api_keys')->where('workspace_id', $workspace->id)->whereNull('revoked_at')->orderByDesc('id')->get(),
            'endpoints' => $endpoints, 'recent' => $recent,
            'scopes' => ApiKeys::SCOPES, 'events' => Webhooks::EVENTS,
            'newKey' => $shown['key'] ?? null, 'newSecret' => isset($shown['secret']) ? $shown : null,
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function storeKey(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $this->enabledOrFail($workspace);
        $data = $r->validate(['name' => ['required', 'string', 'max:80'], 'scopes' => ['required', 'array'], 'scopes.*' => ['string']]);
        $key = $this->keys->create($workspace, $r->user(), $data['name'], $data['scopes']);

        return $this->reveal($r, $workspace, ['key' => $key], 'API key created. Copy it now: it will not be shown again.');
    }

    public function revokeKey(Request $r, int $id): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $this->keys->revoke($workspace, $id);

        return $this->back($workspace)->with('status', 'API key revoked. Apps using it stop working at once.');
    }

    public function storeEndpoint(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $this->enabledOrFail($workspace);
        $data = $r->validate(['url' => ['required', 'string', 'max:500'], 'events' => ['required', 'array'], 'events.*' => ['string']]);
        $made = $this->webhooks->addEndpoint($workspace, $r->user(), $data['url'], $data['events']);

        return $this->reveal($r, $workspace, ['id' => $made['id'], 'secret' => $made['secret']], 'Webhook added. Copy its signing secret now: it will not be shown again.');
    }

    public function rotateSecret(Request $r, int $id): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $secret = $this->webhooks->newSecret($this->endpoint($workspace, $id));

        return $this->reveal($r, $workspace, ['id' => $id, 'secret' => $secret], 'New signing secret made. The old one stops working now.');
    }

    public function ping(Request $r, int $id): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $this->enabledOrFail($workspace);
        $this->webhooks->ping($this->endpoint($workspace, $id));

        return $this->back($workspace)->with('status', 'Test event queued. Its result shows under Recent deliveries.');
    }

    public function toggleEndpoint(Request $r, int $id): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $on = $r->boolean('active');
        if ($on) {
            $this->enabledOrFail($workspace);
        }
        $this->webhooks->setActive($this->endpoint($workspace, $id), $on);

        return $this->back($workspace)->with('status', $on ? 'Webhook switched on. New events will be sent.' : 'Webhook switched off.');
    }

    public function destroyEndpoint(Request $r, int $id): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $this->db()->table('cal_webhook_endpoints')->where('id', $this->endpoint($workspace, $id)->id)->delete();

        return $this->back($workspace)->with('status', 'Webhook removed.');
    }
}
