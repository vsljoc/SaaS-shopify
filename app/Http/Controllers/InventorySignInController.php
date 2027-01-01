<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Inventory\Channel;
use App\Platform\MarketplaceCatalog;
use App\Services\Billing\PlanLimits;
use App\Services\Inventory\Channels;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\Inventory\Connectors\SignInConnector;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\MarketplaceApps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The seller goes to the marketplace, signs in there, allows access and comes back (MarketplaceCatalog, by "signin"). */
final class InventorySignInController extends Controller
{
    private const SESSION = 'inventory_sign_in';

    public function __construct(private readonly InventoryAccess $access, private readonly Channels $channels, private readonly ChannelSync $sync, private readonly MarketplaceApps $apps, private readonly PlanLimits $limits) {}

    /** The address each marketplace sends its sellers back to. It is entered there once, so it must not change. */
    public static function address(string $kind): string
    {
        return route('inventory.channels.sign-in.back', $kind);
    }

    public function start(Request $r, string $kind): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        abort_unless($this->sync->allowed($kind, $r->user()) && in_array($kind, MarketplaceCatalog::bySignIn(), true) && $this->apps->openTo($kind, $r->user()), 404);
        if (($why = $this->limits->refusal($workspace->id, Channels::LIMIT)) !== null) {
            return $this->page($kind, $workspace->id, null)->withErrors(['sign_in' => $why]);
        }

        return $this->leave($r, $kind, $workspace->id, null);
    }

    /** The marketplace ended the access, or the seller wants to renew it. */
    public function again(Request $r, Channel $channel): RedirectResponse
    {
        $this->access->managed($r->user(), $channel->workspace_id);
        abort_if($channel->removed_at !== null || ! $this->sync->allowed($channel->kind, $r->user()) || ! $channel->isSignedIn(), 404);
        if ($channel->kind === 'shopify') {
            return redirect()->route('inventory.shopify.again', $channel->id);
        }

        return $this->leave($r, $channel->kind, $channel->workspace_id, $channel);
    }

    private function leave(Request $r, string $kind, string $workspaceId, ?Channel $channel): RedirectResponse
    {
        $state = Str::random(48);
        $proof = Str::random(64);
        try {
            $address = $this->connector($kind)->signInUrl($state, $proof, self::address($kind));
        } catch (ConnectorFailed $e) {
            return $this->page($kind, $workspaceId, $channel)->withErrors(['sign_in' => $e->getMessage()]);
        }
        $r->session()->put(self::SESSION, ['state' => $state, 'proof' => $proof, 'kind' => $kind, 'workspace' => $workspaceId, 'channel' => $channel?->id, 'expires' => now()->addMinutes(20)->getTimestamp()]);

        return redirect()->away($address);
    }

    /** Back from the marketplace. The state proves that this answer belongs to the sign-in this person started. */
    public function back(Request $r, string $kind): RedirectResponse
    {
        $open = $r->session()->pull(self::SESSION);
        $mine = is_array($open) && $open['kind'] === $kind && $open['expires'] >= now()->getTimestamp();
        $label = MarketplaceCatalog::find($kind)['label'] ?? abort(404);
        $code = $r->query('code');
        $no = ! is_string($code) || $code === '';
        // Who says no at eBay may come back without the state. Nothing happens then, so it need not be proved.
        if (! $mine || (! $no && ! (is_string($r->query('state')) && hash_equals($open['state'], $r->query('state'))))) {
            return redirect()->route('inventory.channels.index')->withErrors(['sign_in' => 'This sign-in at '.$label.' took too long or was not started here. Start it again below.']);
        }
        $workspace = $this->access->managed($r->user(), $open['workspace']);
        abort_unless($this->sync->allowed($kind, $r->user()), 404);
        $channel = $open['channel'] === null ? null : Channel::query()->connected()->where('workspace_id', $workspace->id)->findOrFail($open['channel']);
        if ($no) {
            return $this->page($kind, $workspace->id, $channel)->withErrors(['sign_in' => $label.' gave us no access, so nothing is connected. Try again and agree there.']);
        }
        try {
            $access = $this->connector($kind)->access($r->query(), $open['proof'], self::address($kind));
            $connected = $this->channels->signedIn($r->user(), $workspace, $kind, $access, $channel);
        } catch (ConnectorFailed $e) {
            return $this->page($kind, $workspace->id, $channel)->withErrors(['sign_in' => $e->why === ConnectorFailed::KEYS ? $label.' did not accept this sign-in. Try again.' : $e->getMessage()]);
        } catch (ValidationException $e) {
            return $this->page($kind, $workspace->id, $channel)->withErrors($e->errors());
        }

        return redirect()->route('inventory.channels.show', $connected->id)->with('status', $channel !== null ? 'You are signed in at '.$label.' again.'
            : $connected->name.' is connected. We are reading your listings now; nothing is sent until you start.');
    }

    private function connector(string $kind): SignInConnector
    {
        $connector = $this->sync->connector($kind);
        abort_unless($connector instanceof SignInConnector, 404);

        return $connector;
    }

    /** Where this sign-in was started. */
    private function page(string $kind, string $workspaceId, ?Channel $channel): RedirectResponse
    {
        return $channel !== null ? redirect()->route('inventory.channels.show', $channel->id) : redirect()->route('inventory.channels.create', ['kind' => $kind, 'workspace' => $workspaceId]);
    }
}
