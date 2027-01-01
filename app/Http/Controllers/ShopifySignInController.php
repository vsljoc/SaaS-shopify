<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Inventory\Channel;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use App\Services\Inventory\Channels;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\Inventory\Connectors\Shopify;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\MarketplaceApps;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A store connects through our own app in the Shopify App Store. Shopify has two rules for that: an installation always
 * starts at Shopify, so nobody types a store address here, and its own "Agree" page comes before any page of ours. So
 * the owner agrees first and signs in here afterwards. Until then we remember only which store it is, in their session,
 * and no access to it; once they are signed in the way through Shopify is taken again, now without questions.
 */
final class ShopifySignInController extends Controller
{
    /** The way to Shopify and back that is open right now. */
    private const TRIP = 'shopify_trip';

    /** A store whose owner agreed at Shopify, but who still has to sign in here or to choose an inventory. */
    private const WAITING = 'shopify_waiting';

    /** The inventory somebody had open when they left for the App Store. */
    private const CHOSEN = 'shopify_inventory';

    public function __construct(private readonly InventoryAccess $access, private readonly Channels $channels, private readonly ChannelSync $sync, private readonly MarketplaceApps $apps,
        private readonly Shopify $shopify, private readonly PlanLimits $limits) {}

    /** Shopify sends the owner here after the installation, and every time they open the app in their admin ("App URL"). */
    public static function address(): string
    {
        return route('inventory.shopify.open');
    }

    /** Where Shopify sends the owner back to after "Agree" ("Redirect URL"). */
    public static function back(): string
    {
        return route('inventory.shopify.back');
    }

    public function open(Request $r): RedirectResponse|Response
    {
        $this->available($r);
        if (! $r->query->has('hmac')) {
            return redirect()->route('inventory.channels.create', 'shopify');
        }
        $from = $this->shopify->signed((string) $r->server('QUERY_STRING'));

        // Always by way of Shopify, also for a store we know: after a new installation the old access is worth nothing.
        return $from === null ? $this->stop('This link does not come from Shopify.') : $this->leave($r, $from['shop'], null);
    }

    public function returned(Request $r): RedirectResponse|Response
    {
        $this->available($r);
        $trip = $r->session()->pull(self::TRIP);
        $answer = $this->shopify->signed((string) $r->server('QUERY_STRING'));
        if (! is_array($trip) || $trip['until'] < now()->getTimestamp() || $answer === null || $answer['shop'] !== $trip['shop']
            || ! hash_equals($trip['state'], $answer['state'] ?? '') || ($answer['code'] ?? '') === '') {
            return $this->stop('This sign-in took too long or was not started in this browser.');
        }
        $user = $r->user();
        $workspace = $user?->hasVerifiedEmail() ? $this->inventoryFor($r, $user, $trip['shop'], $trip['workspace']) : null;
        if ($workspace === null) {
            $r->session()->put(self::WAITING, ['shop' => $trip['shop'], 'until' => now()->addHours(2)->getTimestamp()]);

            return redirect()->route('inventory.shopify.connect');
        }

        return $this->connect($r, $user, $workspace, $answer);
    }

    /** Signed in by now. Who looks after several inventories says which one it is for. */
    public function choose(Request $r): View|RedirectResponse
    {
        $this->available($r);
        $waiting = $this->remembered($r, self::WAITING);
        if ($waiting === null) {
            return redirect()->route('inventory.channels.create', 'shopify');
        }
        $workspace = $r->filled('workspace') ? $this->access->workspace($r) : $this->inventoryFor($r, $r->user(), $waiting['shop'], null);
        if ($workspace !== null) {
            return $this->leave($r, $waiting['shop'], $workspace->id);
        }
        $current = $this->access->workspace($r);

        return view('inventory.shopify-choose', ['shop' => $waiting['shop'], 'workspace' => $current, 'workspaces' => $this->access->choices($r->user(), $current)]);
    }

    /** From our page to the app in the Shopify App Store. */
    public function store(Request $r): RedirectResponse
    {
        $this->available($r);
        $workspace = $this->access->workspace($r);
        $listing = $this->listing();
        abort_unless($listing !== '' && $this->apps->openTo('shopify', $r->user()), 404);
        if (($why = $this->limits->refusal($workspace->id, Channels::LIMIT)) !== null) {
            return $this->page($workspace->id, null)->withErrors(['sign_in' => $why]);
        }
        $r->session()->put(self::CHOSEN, ['workspace' => $workspace->id, 'until' => now()->addHours(2)->getTimestamp()]);

        return redirect()->away($listing);
    }

    /** The access ended, or the seller wants to renew it. An app that was removed can only be installed again at Shopify. */
    public function again(Request $r, Channel $channel): RedirectResponse
    {
        $this->available($r);
        $this->access->managed($r->user(), $channel->workspace_id);
        abort_if($channel->removed_at !== null || $channel->kind !== 'shopify' || ! $channel->isSignedIn(), 404);
        if ($channel->credentials === null) {
            return $this->listing() !== '' ? redirect()->away($this->listing())
                : $this->page($channel->workspace_id, $channel)->withErrors(['sign_in' => 'Install the app in your Shopify admin again. You come back here from there.']);
        }

        return $this->leave($r, (string) $channel->setting('account'), $channel->workspace_id);
    }

    // -------------------------------------------------------------------------------------------

    private function leave(Request $r, string $shop, ?string $workspaceId): RedirectResponse
    {
        $state = Str::random(48);
        $address = $this->shopify->signInUrl($state, '', self::back(), $shop);
        $r->session()->put(self::TRIP, ['state' => $state, 'shop' => $shop, 'workspace' => $workspaceId, 'until' => now()->addMinutes(20)->getTimestamp()]);

        return redirect()->away($address);
    }

    /** @param  array<string, string>  $answer  what Shopify sent back, signed by it */
    private function connect(Request $r, User $user, object $workspace, array $answer): RedirectResponse
    {
        $home = $this->known($answer['shop']);
        $known = $home?->workspace_id === $workspace->id ? $home : null;
        $news = $known === null || ! $known->isSignedIn() || $known->status === Channel::PROBLEM;
        try {
            if ($home !== null && $known === null) {
                // Said before the access is fetched: at Shopify new access ends the one the other inventory has.
                throw ValidationException::withMessages(['sign_in' => 'This store is already connected to another inventory. Its owner can disconnect it there.']);
            }
            if ($known === null && ($why = $this->limits->refusal($workspace->id, Channels::LIMIT)) !== null) {
                throw ValidationException::withMessages(['sign_in' => $why]);
            }
            $channel = $this->shopify->alone($answer['shop'], fn (): Channel => $this->channels->signedIn($user, $workspace, 'shopify', $this->shopify->access($answer, '', self::back()), $known?->refresh()));
        } catch (ConnectorFailed $e) {
            return $this->page($workspace->id, $known)->withErrors(['sign_in' => $e->why === ConnectorFailed::KEYS ? 'Shopify did not accept this sign-in. Open the app in your Shopify admin again.' : $e->getMessage()]);
        } catch (ValidationException $e) {
            return $this->page($workspace->id, $known)->withErrors($e->errors());
        }
        $r->session()->forget([self::WAITING, self::CHOSEN]);
        $page = redirect()->route('inventory.channels.show', $channel->id);

        return ! $news ? $page : $page->with('status', $known !== null ? $channel->name.' is connected through the Shopify app again.'
            : $channel->name.' is connected. We are reading your listings now; nothing is sent until you start.');
    }

    /** The inventory a store belongs to, or null when its owner has to choose. */
    private function inventoryFor(Request $r, User $user, string $shop, ?string $chosen): ?object
    {
        // A store we know stays where it is. In somebody else's inventory it is refused when it is saved.
        $known = $this->known($shop);
        $home = $known === null ? null : $this->manages($user, $known->workspace_id);
        if ($home !== null) {
            return $home;
        }
        $chosen ??= $this->remembered($r, self::CHOSEN)['workspace'] ?? null;
        if ($chosen !== null && ($workspace = $this->manages($user, $chosen)) !== null) {
            return $workspace;
        }
        $workspace = $this->access->workspace($r);

        return $this->access->choices($user, $workspace)->count() > 1 ? null : $workspace;
    }

    private function known(string $shop): ?Channel
    {
        return Channel::query()->connected()->where('kind', 'shopify')->where('settings->account', $shop)->first();
    }

    private function manages(User $user, string $workspaceId): ?object
    {
        try {
            return $this->access->managed($user, $workspaceId);
        } catch (HttpException|ModelNotFoundException) {
            return null;
        }
    }

    /** @return array<string, mixed>|null */
    private function remembered(Request $r, string $what): ?array
    {
        $kept = $r->session()->get($what);

        return is_array($kept) && $kept['until'] >= now()->getTimestamp() ? $kept : null;
    }

    private function listing(): string
    {
        return $this->apps->shown('shopify')['listing'] ?? '';
    }

    /** While Shopify is off for customers, only the platform owner gets through, signed in here in the same browser. */
    private function available(Request $r): void
    {
        abort_unless($this->sync->allowed('shopify', $r->user()) && $this->apps->ready('shopify'), 404);
    }

    private function page(string $workspaceId, ?Channel $channel): RedirectResponse
    {
        return $channel !== null ? redirect()->route('inventory.channels.show', $channel->id) : redirect()->route('inventory.channels.create', ['kind' => 'shopify', 'workspace' => $workspaceId]);
    }

    /** They may not be signed in here, so it is a page of its own. */
    private function stop(string $why): Response
    {
        return response()->view('inventory.shopify-stop', ['why' => $why], 400)->header('Cache-Control', 'no-store');
    }
}
