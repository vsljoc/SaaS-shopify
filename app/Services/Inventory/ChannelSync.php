<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Jobs\SyncInventoryChannel;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Listing;
use App\Models\User;
use App\Platform\MarketplaceCatalog;
use App\Services\Inventory\Connectors\Amazon;
use App\Services\Inventory\Connectors\Connector;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\Inventory\Connectors\Ebay;
use App\Services\Inventory\Connectors\Etsy;
use App\Services\Inventory\Connectors\Flipkart;
use App\Services\Inventory\Connectors\Shopify;
use App\Services\Inventory\Connectors\Walmart;
use App\Services\Inventory\Connectors\WooCommerce;
use App\Services\ToolSwitches;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

/**
 * Brings channels in step with the shared stock. What must be sent is read from the numbers themselves
 * (listing.quantity against the product), so a lost job only means the next run does it.
 */
final class ChannelSync
{
    /** Orders are asked for again from a little earlier: marketplaces show changes late. Doubles do no harm. */
    private const OVERLAP_MINUTES = 10;

    public function __construct(
        private readonly StockBook $book,
        private readonly OrderBook $orders,
        private readonly SiteStock $sites,
        private readonly StoreHistory $history,
        private readonly ToolSwitches $tools,
        private readonly Bundles $bundles,
        private readonly PriceBook $priceBook,
        private readonly PriceSync $prices,
    ) {}

    public function connector(string $kind): Connector
    {
        return app(match ($kind) {
            'amazon' => Amazon::class, 'flipkart' => Flipkart::class, 'shopify' => Shopify::class, 'woocommerce' => WooCommerce::class,
            'ebay' => Ebay::class, 'etsy' => Etsy::class, 'walmart' => Walmart::class,
            default => throw new InvalidArgumentException('No direct connection to '.$kind),
        });
    }

    /**
     * The platform owner can switch the whole tool off, or one marketplace for their customers (Platform → Marketplace access).
     * They can still use a marketplace that is off themselves, to try it before they open it.
     */
    public function allowed(string $kind, ?User $for = null): bool
    {
        return $this->tools->on('inventory') && ($kind === Channel::SITE || $this->tools->on('inventory.'.$kind) || $for?->isSuperAdmin() === true);
    }

    /** Is it kept in step now? While its marketplace is off for customers, only what the platform owner connected is. */
    public function runs(Channel $channel): bool
    {
        return $this->allowed($channel->kind) || $this->allowed($channel->kind, $channel->person);
    }

    // ---- Asking for a run ---------------------------------------------------------------------

    /** Channels that sell what just changed. Call it after the change is saved. */
    public function announce(?int $exceptChannel = null): void
    {
        $items = $this->book->takeTouched();
        foreach (array_chunk($items, 500) as $chunk) {
            // A bundle can be sold more or less often when one of its parts changes.
            $channels = Listing::query()->whereIn('item_id', array_values(array_unique([...$chunk, ...$this->bundles->using($chunk)])))->live()->when($exceptChannel, fn ($q) => $q->where('channel_id', '<>', $exceptChannel))->distinct()->pluck('channel_id');
            foreach ($channels as $id) {
                $this->queue((int) $id);
            }
        }
    }

    /** Something happened in this store. Called from inside the store, right after its change is saved. */
    public function queueSite(string $tenantId): void
    {
        $id = Channel::query()->connected()->where(['kind' => Channel::SITE, 'tenant_id' => $tenantId, 'status' => Channel::ACTIVE])->value('id');
        if ($id !== null) {
            $this->queue((int) $id);
        }
    }

    /** One waiting job per channel is enough: it reads everything that changed until it starts. */
    public function queue(int $channelId): bool
    {
        $mine = Channel::query()->whereKey($channelId)->connected()->whereIn('status', [Channel::ACTIVE, Channel::REVIEW])->whereNotIn('kind', MarketplaceCatalog::byFile())
            ->where(fn ($q) => $q->whereNotIn('kind', MarketplaceCatalog::bySignIn())->orWhereNotNull('settings->account'))
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('queued_at')->orWhere('queued_at', '<', now()->subMinutes(3)))->update(['queued_at' => now()]);
        if ($mine) {
            // Inside a store the default queue would belong to that store; this one never does.
            $job = SyncInventoryChannel::dispatch($channelId);
            if (tenancy()->initialized) {
                $job->onConnection('provisioning');
            }
        }

        return (bool) $mine;
    }

    /** The five-minute run: looks for orders, and picks up whatever a lost job left behind. */
    public function queueDue(): int
    {
        $count = 0;
        foreach (Channel::query()->connected()->whereIn('status', [Channel::ACTIVE, Channel::REVIEW])->select(['id', 'kind', 'status', 'settings', 'listings_read_at', 'connected_by'])->with('person:id,role')->lazyById(200) as $channel) {
            $waiting = $channel->status === Channel::ACTIVE || $channel->listings_read_at === null || $channel->setting('reading');
            if ($waiting && ! $channel->isByFile() && $this->runs($channel) && $this->queue($channel->id)) {
                $count++;
            }
        }

        return $count;
    }

    // ---- The run ------------------------------------------------------------------------------

    /** False when another run of this channel is going on. */
    public function run(int $channelId): bool
    {
        $free = Channel::query()->whereKey($channelId)->connected()->where(fn ($q) => $q->whereNull('busy_until')->orWhere('busy_until', '<', now()))
            ->update(['busy_until' => now()->addMinutes(4), 'queued_at' => null]);
        $channel = Channel::query()->connected()->find($channelId);
        if (! $free || ! $channel) {
            return ! $channel;
        }
        $more = false;
        try {
            if ($this->runs($channel) && ! $channel->isByFile() && in_array($channel->status, [Channel::ACTIVE, Channel::REVIEW], true)) {
                $until = microtime(true) + config('inventory.run_seconds');
                $more = ! ($channel->isSite() ? $this->store($channel, $until) : $this->marketplace($channel, $until));
                $channel->fill(['last_error' => null, 'failures' => 0, 'next_try_at' => null, 'synced_at' => now()])->save();
            }
        } catch (ConnectorFailed $e) {
            $this->failed($channel, $e);
        } catch (Throwable $e) {
            report($e);
            $this->failed($channel, ConnectorFailed::later('Something went wrong on our side. We try again by ourselves.'));
        } finally {
            Channel::query()->whereKey($channelId)->update(['busy_until' => null]);
        }
        $this->announce($channelId);
        if ($more) {
            $this->queue($channelId);
        }

        return true;
    }

    private function store(Channel $channel, float $until): bool
    {
        $site = $this->sites->site($channel);
        if (! $site) {
            $channel->fill(['status' => Channel::PROBLEM])->save();
            throw ConnectorFailed::keys('This store is not live any more, or nobody here manages it.');
        }
        if ($channel->status === Channel::REVIEW) {
            return true;
        }
        $this->sites->run($channel, $site);
        $daily = $channel->listings_read_at === null || $channel->listings_read_at->lessThan(now()->subDay());
        if ($daily) {
            $this->sites->import($channel, $site);
        }
        if ($daily || $this->prices->on($channel)) {
            $this->prices->store($channel, $site);
        }

        // Only for the reports, so it comes last.
        return $this->history->run($channel, $site, $until);
    }

    /** True when everything is done, false when the time was up. */
    private function marketplace(Channel $channel, float $until): bool
    {
        $connector = $this->connector($channel->kind);
        $stale = $channel->listings_read_at === null || $channel->listings_read_at->lessThan(now()->subDay());
        if (($channel->setting('reading') || $stale) && ! $this->readListings($channel, $connector, $until)) {
            return false;
        }

        // Orders first: what was sold there must be off the shared stock before we send the number back. Prices come last.
        return $channel->status === Channel::REVIEW || ($this->readOrders($channel, $connector, $until) && $this->send($channel, $connector, $until)
            && $this->prices->run($channel, $connector, $until, fn (): bool => $this->stopped($channel)));
    }

    private function readListings(Channel $channel, Connector $connector, float $until): bool
    {
        $reading = $channel->setting('reading') ?? ['cursor' => null, 'at' => now()->toIso8601String()];
        do {
            [$rows, $reading['cursor']] = $this->page($channel, 'reading', $reading, fn () => $connector->listings($channel, $reading['cursor']));
            foreach ($rows as $row) {
                $this->saveListing($channel, $row);
            }
            $this->remember($channel, 'reading', $reading);
        } while ($reading['cursor'] !== null && microtime(true) < $until && ! $this->stopped($channel));
        if ($reading['cursor'] !== null) {
            return false;
        }
        $started = CarbonImmutable::parse($reading['at']);
        $channel->listings()->live()->where('updated_at', '<', $started)->update(['gone_at' => now()]);
        $this->remember($channel, 'reading', null, ['listings_read_at' => $started]);
        $this->priceBook->reckon($channel);

        return true;
    }

    private function saveListing(Channel $channel, array $row): void
    {
        $listing = Listing::query()->firstOrNew(['channel_id' => $channel->id, 'external_id' => mb_substr($row['external_id'], 0, 191)], ['workspace_id' => $channel->workspace_id]);
        if ($row['known'] ?? false) {
            if ($listing->exists && $listing->gone_at === null) {
                $listing->timestamps = false; // It was not seen for sale, only counted.
                $listing->fill(array_intersect_key($row, ['quantity' => true, 'fulfilled_by_channel' => true]))->save();
            }

            return;
        }
        $keepApart = (bool) ($listing->meta['unlinked'] ?? false);
        $listing->fill([
            'sku' => mb_substr($row['sku'], 0, 191), 'title' => mb_substr($row['title'], 0, 255), 'quantity' => array_key_exists('quantity', $row) ? $row['quantity'] : $listing->quantity, 'gone_at' => null,
            'fulfilled_by_channel' => $row['fulfilled_by_channel'] ?? false, 'meta' => ($row['meta'] ?? []) + ($keepApart ? ['unlinked' => true] : []),
        ]);
        array_key_exists('price', $row) ? $this->priceBook->seen($listing, $row['price']) : null;
        $linked = false;
        if ($listing->item_id === null && ! $keepApart && ($item = $this->book->bySku($channel->workspace_id, $listing->sku)) && $item->archived_at === null) {
            $listing->item_id = $item->id;
            $linked = true;
        }
        $listing->updated_at = now(); // Also when nothing changed: it was seen.
        $listing->save();
        if ($linked) {
            $this->orders->adopt($channel, $listing);
        }
    }

    private function readOrders(Channel $channel, Connector $connector, float $until): bool
    {
        $reading = $channel->setting('orders');
        if (! $reading) {
            $every = (int) (MarketplaceCatalog::find($channel->kind)['every'] ?? 5);
            // A little less than the interval, so the five-minute run is never just too early.
            if ($channel->counting_from === null || $channel->orders_checked_at?->greaterThan(now()->subMinutes($every)->addSeconds(40))) {
                return true;
            }
            $since = $channel->orders_checked_at?->subMinutes(self::OVERLAP_MINUTES)->max($channel->counting_from) ?? $channel->counting_from;
            $reading = ['cursor' => null, 'at' => now()->toIso8601String(), 'since' => $since->toIso8601String()];
        }
        $unknown = false;
        do {
            [$orders, $reading['cursor']] = $this->page($channel, 'orders', $reading, fn () => $connector->orders($channel, CarbonImmutable::parse($reading['since']), $reading['cursor']));
            foreach ($orders as $order) {
                $unknown = $this->orders->record($channel, $order)['unknown'] !== [] || $unknown;
            }
            $this->remember($channel, 'orders', $reading);
        } while ($reading['cursor'] !== null && microtime(true) < $until && ! $this->stopped($channel));
        if ($unknown && $channel->listings_read_at?->lessThan(now()->subHour())) {
            // Sold, but not in our list: a listing made since the last read.
            $this->remember($channel, 'reading', ['cursor' => null, 'at' => now()->toIso8601String()]);
        }
        if ($reading['cursor'] !== null) {
            return false;
        }
        $this->remember($channel, 'orders', null, ['orders_checked_at' => CarbonImmutable::parse($reading['at'])]);

        return true;
    }

    private function send(Channel $channel, Connector $connector, float $until): bool
    {
        do {
            if ($this->stopped($channel)) {
                return true;
            }
            $rows = Listing::query()->where('inv_listings.channel_id', $channel->id)->outOfStep()
                ->where(fn ($q) => $q->whereNull('inv_listings.retry_at')->orWhere('inv_listings.retry_at', '<=', now()))->orderBy('inv_listings.id')->limit($connector->batch())->get();
            if ($rows->isEmpty()) {
                return true;
            }
            $results = $connector->send($channel, $rows->map(static fn (Listing $l): array => [$l, (int) $l->target])->values()->all());
            foreach ($rows as $listing) {
                if (! array_key_exists($listing->id, $results)) {
                    continue;
                }
                $error = $results[$listing->id];
                Listing::query()->whereKey($listing->id)->update($error === null
                    ? ['quantity' => (int) $listing->target, 'sent_at' => now(), 'error' => null, 'failures' => 0, 'retry_at' => null]
                    : ['error' => mb_substr($error, 0, 400), 'failures' => $listing->failures + 1, 'retry_at' => now()->addMinutes(min(360, 5 * 2 ** min(7, $listing->failures)))]);
            }
            if (count($results) < $rows->count()) {
                return false;
            }
        } while (microtime(true) < $until);

        return false;
    }

    // -------------------------------------------------------------------------------------------

    /** A page that is refused halfway means its cursor is too old: the next run starts that list again. */
    private function page(Channel $channel, string $what, array $reading, callable $ask): array
    {
        try {
            return $ask();
        } catch (ConnectorFailed $e) {
            if ($e->why === ConnectorFailed::REFUSED && $reading['cursor'] !== null) {
                $this->remember($channel, $what, null);
                throw ConnectorFailed::later($e->getMessage());
            }
            throw $e;
        }
    }

    /** Paused or disconnected while we were busy. */
    private function stopped(Channel $channel): bool
    {
        return ! Channel::query()->whereKey($channel->id)->connected()->where('status', $channel->status)->exists();
    }

    private function remember(Channel $channel, string $key, ?array $value, array $with = []): void
    {
        $settings = $channel->settings ?? [];
        unset($settings[$key]);
        $channel->fill(['settings' => $value === null ? $settings : $settings + [$key => $value]] + $with)->save();
    }

    private function failed(Channel $channel, ConnectorFailed $e): void
    {
        $failures = min(1000, $channel->failures + 1);
        $wait = max($e->retryAfter, min(3600, 30 * 2 ** min(7, $failures - 1)));
        // Refused again and again will not get better by itself either.
        $stop = $e->why === ConnectorFailed::KEYS || ($e->why === ConnectorFailed::REFUSED && $failures >= 5);
        $channel->fill(['last_error' => mb_substr($e->getMessage(), 0, 400), 'failures' => $failures, 'next_try_at' => now()->addSeconds($wait)] + ($stop ? ['status' => Channel::PROBLEM] : []))->save();
    }
}
