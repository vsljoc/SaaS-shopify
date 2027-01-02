<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\SyncCalendarBusy;
use App\Models\Calendar\Connection;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\Sync\CalendarSync;
use App\Services\Calendar\Sync\ProviderFailed;
use App\Services\Calendar\Video\GoogleMeet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Each person connects their own Google or Outlook calendar, per workspace. */
final class CalendarConnectionController extends Controller
{
    private const SESSION = 'calendar_oauth';

    public function __construct(private readonly CalendarAccess $access, private readonly CalendarSync $sync, private readonly GoogleMeet $meet) {}

    private function back(string $workspaceId): RedirectResponse
    {
        return redirect()->to(route('calendar.availability', ['workspace' => $workspaceId]).'#connected-calendars');
    }

    /** With Meet, a Google account can be connected in every plan; reading busy times and copying bookings needs the plan. */
    private function allowed(string $workspaceId, string $provider): bool
    {
        return $this->sync->availableFor($workspaceId) || ($provider === 'google' && $this->meet->on());
    }

    private function callbackUrl(string $provider): string
    {
        return route('calendar.connect.callback', $provider);
    }

    /** Off to the provider's consent screen. */
    public function connect(Request $r, string $provider): RedirectResponse
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        abort_unless(in_array($provider, $this->sync->configured(), true), 404);
        if (! $this->allowed($workspace->id, $provider)) {
            return $this->back($workspace->id)->withErrors(['calendar' => 'Calendar sync is not included in your plan. Ask the platform administrator to enable "Google and Outlook calendar sync".']);
        }
        $state = Str::random(48);
        $r->session()->put(self::SESSION, ['state' => $state, 'provider' => $provider, 'workspace' => $workspace->id, 'expires' => now()->addMinutes(10)->getTimestamp()]);

        return redirect()->away($this->sync->provider($provider)->authUrl($state, $this->callbackUrl($provider)));
    }

    /** Back from the provider. The state proves this answer belongs to the request this person started. */
    public function callback(Request $r, string $provider): RedirectResponse
    {
        $pending = $r->session()->pull(self::SESSION);
        $valid = is_array($pending) && ($pending['provider'] ?? null) === $provider && ($pending['expires'] ?? 0) >= now()->getTimestamp()
            && is_string($r->query('state')) && hash_equals((string) $pending['state'], $r->query('state'));
        if (! $valid) {
            return redirect()->route('calendar.availability')->withErrors(['calendar' => 'That sign-in link expired or was not started here. Please try connecting again.']);
        }
        $workspace = $this->access->workspace($r->user(), $pending['workspace']);
        if ($r->query('error') || ! is_string($r->query('code'))) {
            return $this->back($workspace->id)->withErrors(['calendar' => 'The calendar was not connected: access was not granted.']);
        }
        abort_unless(in_array($provider, $this->sync->configured(), true) && $this->allowed($workspace->id, $provider), 404);

        try {
            $t = $this->sync->provider($provider)->exchange($r->query('code'), $this->callbackUrl($provider));
        } catch (Throwable) {
            return $this->back($workspace->id)->withErrors(['calendar' => 'The calendar service did not accept the sign-in. Please try again.']);
        }
        if (! empty($t['partial'])) {
            return $this->back($workspace->id)->withErrors(['calendar' => 'Google did not give us the calendar. Connect again and leave the box for your calendar ticked.']);
        }
        $syncs = $this->sync->availableFor($workspace->id);
        $connection = Connection::query()->firstOrNew(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id, 'provider' => $provider]);
        $connection->forceFill([
            'account_email' => $t['email'] ? mb_substr($t['email'], 0, 255) : $connection->account_email,
            'access_token' => $t['access'], 'refresh_token' => $t['refresh'] ?? $connection->refresh_token,
            'token_expires_at' => now()->addSeconds(max(60, $t['expires_in'] - 30)),
            // A fresh start: everything is read again.
            'status' => Connection::ACTIVE, 'last_error' => null, 'sync_token' => null, 'full_synced_at' => null,
        ] + ($syncs || $connection->exists ? [] : ['check_busy' => false, 'add_bookings' => false]))->save();
        if ($syncs) {
            SyncCalendarBusy::dispatch($connection->id);
        }

        return $this->back($workspace->id)->with('status', $connection->label().' connected.'.($syncs ? ' Your busy times are being read now.' : '').($provider === 'google' && $this->meet->on() ? ' You can choose Google Meet in your meeting types.' : ''));
    }

    private function mine(Request $r, int $id): Connection
    {
        return Connection::query()->whereKey($id)->where('user_id', $r->user()->id)->firstOrFail();
    }

    public function update(Request $r, int $connection): RedirectResponse
    {
        $c = $this->mine($r, $connection);
        $data = $r->validate(['check_busy' => ['nullable', 'boolean'], 'add_bookings' => ['nullable', 'boolean']]);
        // What was on may stay; switching something on needs the plan.
        $may = $this->sync->availableFor($c->workspace_id);
        $c->forceFill(['check_busy' => ! empty($data['check_busy']) && ($may || $c->check_busy), 'add_bookings' => ! empty($data['add_bookings']) && ($may || $c->add_bookings)])->save();
        if ($c->check_busy) {
            SyncCalendarBusy::dispatch($c->id);
        }

        return $this->back($c->workspace_id)->with('status', 'Calendar settings saved.');
    }

    public function sync(Request $r, int $connection): RedirectResponse
    {
        $c = $this->mine($r, $connection);
        abort_unless($c->isActive(), 409);
        SyncCalendarBusy::dispatch($c->id);

        return $this->back($c->workspace_id)->with('status', 'Checking '.$c->label().' for changes now.');
    }

    /** Stops syncing and forgets the busy times. Events already added to that calendar stay there. */
    public function destroy(Request $r, int $connection): RedirectResponse
    {
        $c = $this->mine($r, $connection);
        $token = $c->refresh_token ?? $c->access_token;
        $workspace = $c->workspace_id;
        $label = $c->label();
        $c->delete();
        if ($token) {
            try {
                $this->sync->provider($c->provider)->revoke($token);
            } catch (ProviderFailed) {
            }
        }

        return $this->back($workspace)->with('status', $label.' disconnected. Its busy times no longer block your booking pages.');
    }
}
