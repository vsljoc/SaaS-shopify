<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Tenant;
use App\Repositories\VariantPriceRepository;
use App\Services\Inventory\Connectors\Connector;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\ToolSwitches;
use App\Support\TenantScope;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Sends prices, after the stock in the same run. Whatever goes wrong with a price is kept apart and never stops the stock. */
final class PriceSync
{
    private const CHUNK = 500;

    public function __construct(private readonly PriceBook $prices, private readonly ToolSwitches $tools, private readonly VariantPriceRepository $variants) {}

    public function on(Channel $channel): bool
    {
        return $channel->sendsPrices() && $this->tools->on('inventory.prices');
    }

    // ---- Marketplaces -------------------------------------------------------------------------

    /** @param callable(): bool $stopped @return bool false when the time was up and there is more to send */
    public function run(Channel $channel, Connector $connector, float $until, callable $stopped): bool
    {
        if (! $this->on($channel) || $channel->price_next_try_at?->isFuture()) {
            return true;
        }

        return $this->safely($channel, function () use ($channel, $connector, $until, $stopped): bool {
            $this->prices->reckon($channel);
            while (! $stopped()) {
                $listings = Listing::query()->where('channel_id', $channel->id)->priceDiffers()->where(fn ($q) => $q->whereNull('price_retry_at')->orWhere('price_retry_at', '<=', now()))
                    ->orderBy('id')->limit($connector->priceBatch())->get();
                if ($listings->isEmpty()) {
                    return true;
                }
                $results = $connector->sendPrices($channel, $listings->map(static fn (Listing $l): array => [$l, (int) $l->price_target_minor, PriceBook::currency($channel, $l)])->values()->all());
                $this->prices->sent($listings->filter(static fn (Listing $l): bool => array_key_exists($l->id, $results) && $results[$l->id] === null)->values());
                foreach ($listings as $listing) {
                    if (($results[$listing->id] ?? null) !== null) {
                        Listing::query()->whereKey($listing->id)->update(['price_error' => mb_substr($results[$listing->id], 0, 400), 'price_failures' => $listing->price_failures + 1,
                            'price_retry_at' => now()->addMinutes(min(360, 5 * 2 ** min(7, $listing->price_failures)))]);
                    }
                }
                if (count($results) < $listings->count()) {
                    // It took some and wants a break; Walmart takes about a hundred prices an hour.
                    $channel->fill(['price_next_try_at' => now()->addMinutes(10)])->save();

                    return true;
                }
                if (microtime(true) >= $until) {
                    return false;
                }
            }

            return true;
        });
    }

    // ---- Own stores ---------------------------------------------------------------------------

    public function store(Channel $channel, Tenant $site): void
    {
        $this->safely($channel, function () use ($channel, $site): bool {
            $on = $this->on($channel);
            $this->readStore($channel, $site, $on);
            $this->prices->reckon($channel);
            $on ? $this->push($channel, $site) : null;

            return true;
        });
    }

    /**
     * What the store asks for each variant. $follow: a price somebody changed in the store counts, as with the stock. It
     * becomes the product's price here, or a price of that listing alone when the store has a rule.
     */
    public function readStore(Channel $channel, Tenant $site, bool $follow): void
    {
        $plain = PriceRule::of($channel)->isPlain();
        $after = 0;
        do {
            $rows = TenantScope::run($site, fn (): array => $this->variants->after($after, self::CHUNK));
            $listings = Listing::query()->where('channel_id', $channel->id)->live()->whereIn('external_id', array_map(static fn (array $v): string => (string) $v['id'], $rows))->with('item')->get()->keyBy('external_id');
            $prices = [];
            foreach ($rows as $v) {
                $after = $v['id'];
                $listing = $listings->get((string) $v['id']);
                if (! $listing || ($listing->price_minor === $v['price'] && $listing->price_currency === $v['currency'])) {
                    continue;
                }
                if ($listing->price_minor === null || $listing->price_currency !== $v['currency']) {
                    $listing->fill(['price_minor' => $v['price'], 'price_currency' => $v['currency']])->save();
                    continue;
                }
                $listing->price_sent_at = null; // A store shows a new price at once.
                $this->prices->seen($listing, ['minor' => $v['price'], 'currency' => $v['currency']]);
                $mine = $follow && $listing->item && ! $listing->price_kept && $v['price'] > 0 && $v['price'] !== $listing->price_target_minor;
                if ($mine && ($listing->own_price_minor !== null || ! $plain || $listing->item->currency !== $v['currency'])) {
                    $listing->own_price_minor = $v['price'];
                }
                $listing->save();
                if ($mine && $listing->own_price_minor === null) {
                    $this->prices->set($listing->item, $v['price'], null, $channel->id);
                }
            }
        } while (count($rows) === self::CHUNK);
    }

    private function push(Channel $channel, Tenant $site): void
    {
        $after = 0;
        do {
            $listings = Listing::query()->where('channel_id', $channel->id)->priceDiffers()->whereNotNull('price_minor')->where('id', '>', $after)->orderBy('id')->limit(self::CHUNK)->get();
            if ($listings->isEmpty()) {
                return;
            }
            $after = $listings->last()->id;
            $wanted = $listings->mapWithKeys(static fn (Listing $l): array => [(int) $l->external_id => ['to' => $l->price_target_minor, 'was' => $l->price_minor]])->all();
            $done = TenantScope::run($site, fn (): array => DB::connection('tenant')->transaction(fn (): array => $this->variants->set($wanted)));
            $this->prices->sent($listings->whereIn('external_id', array_map('strval', $done))->values());
        } while ($listings->count() === self::CHUNK);
    }

    // -------------------------------------------------------------------------------------------

    /** @param callable(): bool $work */
    private function safely(Channel $channel, callable $work): bool
    {
        try {
            $done = $work();
            if ($channel->price_error !== null || $channel->price_failures > 0) {
                $channel->fill(['price_error' => null, 'price_failures' => 0])->save();
            }

            return $done;
        } catch (ConnectorFailed $e) {
            $say = $e->getMessage();
            $wait = $e->retryAfter;
        } catch (Throwable $e) {
            report($e);
            $say = 'Something went wrong on our side. We try again by ourselves.';
            $wait = 0;
        }
        $failures = min(1000, $channel->price_failures + 1);
        $channel->fill(['price_error' => mb_substr($say, 0, 400), 'price_failures' => $failures, 'price_next_try_at' => now()->addSeconds(max($wait, min(21600, 300 * 2 ** min(7, $failures - 1))))])->save();

        return true;
    }
}
