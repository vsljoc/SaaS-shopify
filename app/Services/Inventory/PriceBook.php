<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\PriceChange;
use App\Platform\MarketplaceCatalog;
use Illuminate\Support\Collection;

/**
 * What every listing should cost (INVENTORY_PLAN.md, "Prices"). reckon() writes it next to what the listing shows, so a
 * run and the screens read the same numbers; nothing unusual is sent before the seller said yes to it.
 */
final class PriceBook
{
    /** Why a price is not sent: name => [short words, explanation, may the seller say yes to it]. */
    public const HOLDS = [
        'jump' => ['Big change', 'The new price is more than double, or less than half, of the one shown there.', true],
        'below_cost' => ['Below your cost', 'You would sell it for less than it costs you.', true],
        'unknown' => ['No price there', 'This listing shows no price we could compare with.', true],
        'over_mrp' => ['Above its MRP', 'No price above the MRP is accepted there. Raise the MRP there first, or lower your price.', false],
        'no_mrp' => ['No MRP there', 'It takes a price only together with an MRP. Set the MRP there once, then read the prices again.', false],
        'no_rate' => ['Exchange rate missing', 'It is sold in another currency. Enter the exchange rate in the rule.', false],
        'too_low' => ['Nothing left', 'The rule takes so much off that no price is left.', false],
        'several' => ['Several prices there', 'Sizes or colours with different prices share one SKU there, so we leave them alone. Give each its own SKU.', false],
        'no_price' => ['No price here', 'Give the product a price here first.', false],
        'kept' => ['Left alone', 'You keep its price at the channel yourself.', false],
    ];

    /** The ones a seller should look at. */
    public const TO_CHECK = ['jump', 'below_cost', 'unknown', 'over_mrp', 'no_mrp', 'no_rate', 'too_low'];

    /** These refuse a price without an MRP. */
    private const NEED_MRP = ['flipkart'];

    /** Marketplaces show a new price late. What they accepted counts for so long. */
    private const SETTLE_MINUTES = 30;

    private const CHUNK = 500;

    public function __construct(private readonly StockBook $book) {}

    // ---- The price here -----------------------------------------------------------------------

    /** Sets the price of a product. Call ChannelSync::announce() afterwards. */
    public function set(Item $item, ?int $minor, ?int $userId = null, ?int $channelId = null): void
    {
        $old = $item->price_minor;
        $item->update(['price_minor' => $minor]);
        $this->changed($item, $old, $userId, $channelId);
    }

    /** The product was saved with another price: keeps the change, and works out what it costs everywhere. */
    public function changed(Item $item, ?int $old, ?int $userId = null, ?int $channelId = null): void
    {
        if ($old !== $item->price_minor) {
            $this->keep([['item_id' => $item->id, 'channel_id' => $channelId, 'what' => PriceChange::HERE, 'old_minor' => $old, 'new_minor' => $item->price_minor, 'currency' => $item->currency, 'user_id' => $userId]], $item->workspace_id);
            $this->book->touch($item->id);
        }
        $this->follow([$item->id]);
    }

    /** Works out the prices of these products, and of bundles they are part of, at all their channels. @param list<int> $items */
    public function follow(array $items): void
    {
        $items = array_values(array_unique([...$items, ...$this->book->db()->table('inv_item_parts')->whereIn('item_id', $items)->pluck('bundle_id')->map(static fn ($id): int => (int) $id)->all()]));
        $channels = Channel::query()->connected()->whereIn('id', Listing::query()->whereIn('item_id', $items)->live()->select('channel_id'))->get();
        foreach ($channels as $channel) {
            $this->reckon($channel, $items);
        }
    }

    // ---- The price there ----------------------------------------------------------------------

    /**
     * What the channel shows, just read there: a change somebody made is kept in the history.
     *
     * @param  ?array{minor: int, currency: string}  $price  null when it shows none
     */
    public function seen(Listing $listing, ?array $price): void
    {
        if ($listing->price_minor !== null && $listing->price_sent_at?->greaterThan(now()->subMinutes(self::SETTLE_MINUTES))) {
            return;
        }
        $new = ($price['minor'] ?? 0) > 0 ? $price['minor'] : null;
        if ($listing->item_id !== null && $listing->price_minor !== null && $new !== null && $new !== $listing->price_minor && $price['currency'] === $listing->price_currency) {
            $this->keep([$this->line($listing, PriceChange::THERE, $new)], $listing->workspace_id);
        }
        $listing->fill(['price_minor' => $new, 'price_currency' => $price === null ? $listing->price_currency : mb_substr($price['currency'], 0, 3)]);
    }

    /** What these listings show now. @param array<int, int> $prices listing id => price */
    public function shown(array $prices): void
    {
        $this->write(array_map(static fn (int $minor): array => ['price_minor' => $minor], $prices));
    }

    /** The channel took these prices. @param Collection<int, Listing> $listings with the price they had before */
    public function sent(Collection $listings): void
    {
        if ($listings->isEmpty()) {
            return;
        }
        $this->keep($listings->map(fn (Listing $l): array => $this->line($l, PriceChange::SENT, $l->price_target_minor))->values()->all(), $listings->first()->workspace_id);
        $this->shown($listings->mapWithKeys(static fn (Listing $l): array => [$l->id => $l->price_target_minor])->all());
        Listing::query()->whereKey($listings->modelKeys())->update(['price_sent_at' => now(), 'price_error' => null, 'price_failures' => 0, 'price_retry_at' => null]);
    }

    private function line(Listing $listing, string $what, int $new): array
    {
        return ['item_id' => $listing->item_id, 'channel_id' => $listing->channel_id, 'what' => $what, 'old_minor' => $listing->price_minor, 'new_minor' => $new, 'currency' => $listing->price_currency ?? 'INR', 'user_id' => null];
    }

    /** @param list<array<string, mixed>> $lines */
    private function keep(array $lines, string $workspaceId): void
    {
        foreach (array_chunk($lines, self::CHUNK) as $some) {
            PriceChange::query()->insert(array_map(static fn (array $l): array => $l + ['workspace_id' => $workspaceId, 'happened_at' => now()], $some));
        }
    }

    // ---- What it should be --------------------------------------------------------------------

    /** Writes what each listing of the channel should cost, and why it is held back. @param ?list<int> $items only these products */
    public function reckon(Channel $channel, ?array $items = null): void
    {
        $rule = PriceRule::of($channel);
        Listing::query()->where('inv_listings.channel_id', $channel->id)->live()->leftJoin('inv_items', 'inv_items.id', '=', 'inv_listings.item_id')
            ->when($items !== null, fn ($q) => $q->whereIn('inv_listings.item_id', $items))
            ->select(['inv_listings.id', 'inv_listings.item_id', 'inv_listings.meta', 'inv_listings.price_minor', 'inv_listings.price_currency', 'inv_listings.own_price_minor', 'inv_listings.price_kept', 'inv_listings.price_target_minor', 'inv_listings.price_hold', 'inv_listings.price_ok_minor',
                'inv_items.price_minor as item_price', 'inv_items.currency as item_currency', 'inv_items.archived_at as item_archived'])->selectRaw(Item::COST_SQL.' as item_cost')
            ->chunkById(1000, function (Collection $listings) use ($rule, $channel): void {
                $changed = [];
                foreach ($listings as $listing) {
                    [$target, $hold] = $this->judge($rule, $channel, $listing);
                    if ($target !== $listing->price_target_minor || $hold !== $listing->price_hold) {
                        $changed[$listing->id] = ['price_target_minor' => $target, 'price_hold' => $hold];
                    }
                }
                $this->write($changed);
            }, 'inv_listings.id', 'id');
    }

    /** @return array{0: ?int, 1: ?string} the price, and why it waits */
    private function judge(PriceRule $rule, Channel $channel, Listing $l): array
    {
        // By file nothing is sent and nothing is known from there, so there is nothing to compare or to wait for.
        if ($l->item_id === null || $l->item_archived !== null || $channel->isByFile()) {
            return [null, null];
        }
        if ($l->price_kept) {
            return [null, 'kept'];
        }
        if ($l->meta['several_prices'] ?? false) {
            return [null, 'several'];
        }
        $to = self::currency($channel, $l);
        $from = (string) $l->item_currency;
        $target = $l->own_price_minor;
        if ($target === null) {
            if ($l->item_price === null) {
                return [null, 'no_price'];
            }
            $target = $rule->price((int) $l->item_price, $from, $to, PriceRule::wholeOnly($channel->kind, $to));
            if (! $target) {
                return [null, $target === null ? 'no_rate' : 'too_low'];
            }
        }
        $cost = $l->item_cost === null ? null : $rule->convert((int) $l->item_cost, $from, $to);

        return [$target, match (true) {
            ($l->meta['mrp'] ?? 0) > 0 && $target > $l->meta['mrp'] => 'over_mrp',
            $target === $l->price_minor, $target === $l->price_ok_minor => null,
            in_array($channel->kind, self::NEED_MRP, true) && ($l->meta['mrp'] ?? 0) < 100 => 'no_mrp',
            ! $rule->belowCost && $cost !== null && $target < $cost => 'below_cost',
            $l->price_minor === null => 'unknown',
            $target > 2 * $l->price_minor, 2 * $target < $l->price_minor => 'jump',
            default => null,
        }];
    }

    /** The money a listing is sold in. */
    public static function currency(Channel $channel, ?Listing $listing = null): string
    {
        return $listing?->price_currency ?? (string) $channel->setting('currency', in_array($channel->kind, MarketplaceCatalog::bySignIn(), true) ? 'USD' : 'INR');
    }

    /** Many rows at once. @param array<int, array<string, int|string|null>> $rows listing id => column => value, the same columns in each */
    private function write(array $rows): void
    {
        $db = $this->book->db();
        foreach (array_chunk($rows, self::CHUNK, true) as $some) {
            $set = [];
            $values = [];
            foreach (array_keys(reset($some)) as $column) {
                $set[] = $column.' = case id '.str_repeat('when ? then cast(? as '.($column === 'price_hold' ? 'varchar(12)' : 'bigint').') ', count($some)).'end';
                foreach ($some as $id => $row) {
                    array_push($values, $id, $row[$column]);
                }
            }
            $db->update('update inv_listings set '.implode(', ', $set).' where id in ('.implode(', ', array_fill(0, count($some), '?')).')', [...$values, ...array_keys($some)]);
        }
    }
}
