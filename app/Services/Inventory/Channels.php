<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\Tenant;
use App\Models\User;
use App\Platform\MarketplaceCatalog;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\SiteConnections;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What a seller does with a channel: connect, compare, start, pause, link products, disconnect. */
final class Channels
{
    public const OURS = 'ours';
    public const THEIRS = 'theirs';

    /** Numbers of a marketplace older than this are read again before they may become the shared stock. */
    private const FRESH_MINUTES = 30;

    public function __construct(
        private readonly StockBook $book,
        private readonly OrderBook $orders,
        private readonly ChannelSync $sync,
        private readonly SiteStock $sites,
        private readonly SiteConnections $managed,
    ) {}

    // ---- Connecting ---------------------------------------------------------------------------

    /** Live stores this person manages that are in no inventory yet. */
    public function freeStores(User $user): Collection
    {
        $taken = Channel::query()->connected()->whereNotNull('tenant_id')->pluck('tenant_id')->flip();

        return $this->managed->sites($user)->filter(fn (Tenant $site): bool => $site->site_type === 'ecommerce' && ! $taken->has((string) $site->getKey()))->values();
    }

    /** Reads the store's products. With nothing to compare it starts at once. */
    public function connectStore(User $user, object $workspace, string $siteId): Channel
    {
        $site = $this->freeStores($user)->first(fn (Tenant $s): bool => (string) $s->getKey() === $siteId)
            ?? throw ValidationException::withMessages(['site' => 'Choose one of your live stores that is not connected yet.']);
        try {
            $channel = Channel::create(['workspace_id' => $workspace->id, 'kind' => Channel::SITE, 'tenant_id' => (string) $site->getKey(), 'name' => mb_substr((string) $site->store_name, 0, 120), 'connected_by' => $user->id]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['site' => 'This store was connected a moment ago.']);
        }
        $this->sites->import($channel, $site, true);
        if ($this->differences($channel)->doesntExist()) {
            $this->start($channel->refresh(), self::OURS, $user);
        }

        return $channel->refresh();
    }

    /** @param array<string, mixed> $input */
    public function connectMarketplace(User $user, object $workspace, string $kind, array $input): Channel
    {
        $market = MarketplaceCatalog::find($kind) ?? abort(404);
        if ($market['by'] === 'file') {
            $name = trim((string) ($input['name'] ?? '')) ?: $market['label'];

            return Channel::create(['workspace_id' => $workspace->id, 'kind' => $kind, 'name' => mb_substr($name, 0, 120), 'status' => Channel::ACTIVE, 'counting_from' => now(), 'connected_by' => $user->id]);
        }
        $channel = new Channel(['workspace_id' => $workspace->id, 'kind' => $kind, 'connected_by' => $user->id]);
        $this->tryKeys($channel, $input);
        $this->sync->queue($channel->id);

        return $channel;
    }

    /** New keys for the same account; what is linked stays. */
    public function updateKeys(Channel $channel, array $input): void
    {
        $this->tryKeys($channel, $input);
        if ($channel->status === Channel::PROBLEM) {
            $channel->update(['status' => $channel->counting_from ? Channel::ACTIVE : Channel::REVIEW]);
        }
        $this->sync->queue($channel->id);
    }

    private function tryKeys(Channel $channel, array $input): void
    {
        $fields = MarketplaceCatalog::find($channel->kind)['fields'];
        $rules = [];
        foreach ($fields as $name => $field) {
            $rules[$name] = [($field['optional'] ?? false) ? 'nullable' : 'required', 'string', ...$field['rules'] ?? [], ...(isset($field['options']) ? [Rule::in(array_keys(MarketplaceCatalog::options($field['options'])))] : [])];
        }
        $input = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, array_intersect_key($input, $fields));
        $keys = array_filter(Validator::make($input, $rules, [], array_map(static fn (array $f): string => mb_strtolower($f['label']), $fields))->validate(), static fn ($value): bool => $value !== null && $value !== '');
        $before = $channel->setting('account');
        // Tried on a copy: a refused key must never replace one that works.
        $trial = (new Channel)->forceFill(['kind' => $channel->kind, 'credentials' => $keys, 'settings' => $channel->settings]);
        try {
            $account = $this->sync->connector($channel->kind)->check($trial);
        } catch (ConnectorFailed $e) {
            throw ValidationException::withMessages([array_key_first($fields) => $e->getMessage()]);
        }
        if ($before !== null && $before !== $account['account']) {
            throw ValidationException::withMessages([array_key_first($fields) => 'These keys belong to another account. Disconnect this one first, then connect the other.']);
        }
        // Two inventories setting the stock of one account would undo each other.
        if (Channel::query()->connected()->where('kind', $channel->kind)->where('settings->account', $account['account'])->when($channel->exists, fn ($q) => $q->whereKeyNot($channel->id))->exists()) {
            throw ValidationException::withMessages([array_key_first($fields) => 'This account is already connected to an inventory.']);
        }
        $channel->fill(['credentials' => $keys, 'access_token' => $trial->access_token, 'token_expires_at' => $trial->token_expires_at]);
        $channel->fill(['settings' => ['account' => $account['account']] + $account['settings'] + ($channel->settings ?? []), 'last_error' => null, 'failures' => 0, 'next_try_at' => null]);
        $channel->name ??= mb_substr($account['name'] ?: MarketplaceCatalog::find($channel->kind)['label'], 0, 120);
        $channel->save();
    }

    // ---- Compare and start --------------------------------------------------------------------

    /** Linked listings that show another number than the shared stock has to offer. */
    public function differences(Channel $channel): \Illuminate\Database\Eloquent\Builder
    {
        return Listing::query()->where('inv_listings.channel_id', $channel->id)->outOfStep();
    }

    /** From here on sales count and stock is sent. $side: whose numbers are right where they differ. */
    public function start(Channel $channel, string $side, User $user): void
    {
        abort_unless(in_array($channel->status, [Channel::REVIEW, Channel::PAUSED], true) && in_array($side, [self::OURS, self::THEIRS], true), 422);
        if ($channel->isSite()) {
            // The store kept selling while we compared: its number of this moment counts.
            $site = $this->sites->site($channel) ?? throw ValidationException::withMessages(['side' => 'This store is not live any more.']);
            $this->sites->import($channel, $site, true);
            // What it sold while it was paused is part of that number, so only the reports still need it.
            StoreHistory::forget($channel);
        } elseif (! $channel->isByFile()) {
            if ($channel->listings_read_at === null || $channel->setting('reading')) {
                throw ValidationException::withMessages(['side' => 'The listings are still being read. Try again in a minute.']);
            }
            if ($side === self::THEIRS && $channel->listings_read_at->lessThan(now()->subMinutes(self::FRESH_MINUTES))) {
                $this->readAgain($channel);
                throw ValidationException::withMessages(['side' => 'The numbers were read '.$channel->listings_read_at->diffForHumans().'. We are reading them again: check them in a minute, then start.']);
            }
        }
        if ($side === self::THEIRS) {
            // What a bundle can offer comes from its parts, so there its number is not asked.
            foreach ($this->differences($channel)->where('inv_items.is_bundle', false)->whereNotNull('inv_listings.quantity')->with('item')->lazyById(200, 'inv_listings.id', 'id') as $listing) {
                $this->book->setTo($listing->item_id, max(0, $listing->quantity) + $listing->item->buffer, ['channel_id' => $channel->id, 'user_id' => $user->id, 'note' => 'Number of '.$channel->name]);
            }
        } elseif (! $channel->isSite()) {
            // What it shows now may have changed since we read it, so every number is sent once.
            $channel->listings()->live()->whereNotNull('item_id')->where('fulfilled_by_channel', false)->update(['shown' => DB::raw('coalesce(quantity, shown)'), 'quantity' => null, 'retry_at' => null]);
        }
        // Their numbers already include what was sold until they were read.
        $channel->update(['status' => Channel::ACTIVE, 'counting_from' => $side === self::THEIRS ? ($channel->listings_read_at ?? now()) : now(), 'orders_checked_at' => null, 'last_error' => null, 'failures' => 0, 'next_try_at' => null]);
        $this->sync->announce();
        $this->sync->queue($channel->id);
    }

    public function pause(Channel $channel): void
    {
        $channel->update(['status' => Channel::PAUSED]);
    }

    /** Reads every listing again. */
    public function readAgain(Channel $channel): void
    {
        if ($channel->status === Channel::PROBLEM) {
            // The seller says it is fixed. What was sold meanwhile is still waiting there, so it goes on where it stopped.
            $channel->update(['status' => $channel->counting_from ? Channel::ACTIVE : Channel::REVIEW, 'last_error' => null, 'failures' => 0, 'next_try_at' => null]);
        }
        if (! $channel->isSite()) {
            $channel->update(['settings' => ['reading' => ['cursor' => null, 'at' => now()->toIso8601String()]] + ($channel->settings ?? []), 'next_try_at' => null]);
        } elseif ($site = $this->sites->site($channel)) {
            $this->sites->import($channel, $site, $channel->status !== Channel::ACTIVE);
        }
        $this->sync->queue($channel->id);
    }

    /** Forgets the keys and stops. Sales and history stay. */
    public function disconnect(Channel $channel): void
    {
        $channel->listings()->delete();
        $channel->update(['removed_at' => now(), 'credentials' => null, 'access_token' => null, 'token_expires_at' => null, 'status' => Channel::PAUSED, 'last_error' => null, 'settings' => null]);
    }

    // ---- Linking ------------------------------------------------------------------------------

    /** The listing follows this product from now on; its sales so far are taken off the stock. */
    public function link(Listing $listing, Item $item): void
    {
        $listing->fill(['item_id' => $item->id, 'meta' => array_diff_key($listing->meta ?? [], ['unlinked' => true]), 'error' => null, 'retry_at' => null])->save();
        $this->orders->adopt($listing->loadMissing('channel')->channel, $listing);
        $this->book->touch($item->id);
        $this->sync->announce();
    }

    public function unlink(Listing $listing): void
    {
        $listing->update(['item_id' => null, 'meta' => ['unlinked' => true] + ($listing->meta ?? [])]);
    }

    /** Makes products of listings that have none, with the stock the channel shows. @return int how many */
    public function addAsProducts(Channel $channel, User $user, ?int $only = null): int
    {
        $count = 0;
        $listings = $channel->listings()->live()->whereNull('item_id')->where('fulfilled_by_channel', false)->when($only, fn ($q) => $q->whereKey($only))->orderBy('id')->limit(2000)->get();
        foreach ($listings as $listing) {
            $item = $this->book->bySku($channel->workspace_id, $listing->sku);
            if ($item && $item->archived_at === null) {
                $this->link($listing, $item); // Another listing of this list had the same SKU.
                continue;
            }
            $item = $this->book->create($channel->workspace_id, ['sku' => $listing->sku, 'name' => $listing->title ?: $listing->sku, 'currency' => (string) $channel->setting('currency', 'INR')],
                $listing->lastShown(), ['channel_id' => $channel->id, 'user_id' => $user->id]);
            $listing->fill(['item_id' => $item->id, 'meta' => array_diff_key($listing->meta ?? [], ['unlinked' => true])])->save();
            $this->orders->adopt($channel, $listing, $channel->isByFile() ? null : $channel->listings_read_at);
            $count++;
        }
        $this->sync->announce();

        return $count;
    }
}
