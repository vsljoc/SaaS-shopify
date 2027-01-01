<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** What a seller does with prices: a rule for each channel, compare, start, and what is different for one listing. */
final class Prices
{
    /** Money a marketplace by file may sell in. */
    public const CURRENCIES = ['INR', 'USD', 'EUR', 'GBP', 'AED', 'AUD', 'CAD', 'JPY', 'SGD', 'SAR'];

    /** What a seller should know before the start, for each kind of channel. */
    public const NOTES = [
        'site' => 'While it sends your prices, one you change in the store itself counts too: it becomes your price here, or a price of its own when the rule is not "the same price". A price before a sale stays while it is higher.',
        'amazon' => 'Sale prices and prices for business buyers stay as they are. Does Amazon price a product automatically? Leave its price alone here, or both keep changing it.',
        'flipkart' => 'Flipkart takes whole rupees, and never more than the MRP you set there. The MRP itself stays.',
        'shopify' => 'The price before a sale stays as it is. An app of your own needs the right write_products for this.',
        'woocommerce' => 'We set the regular price. Where a sale runs, buyers go on paying the sale price.',
        'ebay' => 'Each listing is priced in the money of its country. eBay takes up to 250 changes a day for one listing.',
        'etsy' => 'Only listings that are on sale, or that we paused ourselves, get a new price.',
        'walmart' => 'Walmart takes about 100 prices an hour, so a big change needs some time. It shows each new price within 5 minutes.',
    ];

    /** Prices read longer ago than this are read again before they may be replaced. */
    public const FRESH_MINUTES = 60;

    public const FOLLOW = 'follow';
    public const OWN = 'own';
    public const KEEP = 'keep';

    public function __construct(
        private readonly PriceBook $book,
        private readonly PriceSync $prices,
        private readonly ChannelSync $sync,
        private readonly Channels $channels,
        private readonly SiteStock $sites,
        private readonly StockBook $stock,
    ) {}

    // ---- The rule -----------------------------------------------------------------------------

    /** A new rule changes many prices at once, so nothing is sent before the seller compared and started again. */
    public function saveRule(Channel $channel, PriceRule $rule): bool
    {
        if ($channel->price_rule !== null && $rule == PriceRule::of($channel)) {
            return false;
        }
        $channel->update(['price_rule' => $rule->toArray(), 'prices_on_at' => null]);
        $this->book->reckon($channel);
        if (! $channel->isByFile() && $channel->isActive() && ! $this->isFresh($channel)) {
            $this->look($channel);
        }

        return true;
    }

    /** From which money to which the rule has to change. @return list<array{0: string, 1: string}> */
    public function pairs(Channel $channel, ?string $currency = null): array
    {
        $own = $currency ?? PriceBook::currency($channel);
        $pairs = $channel->isByFile()
            ? Item::query()->where('workspace_id', $channel->workspace_id)->whereNull('archived_at')->whereNotNull('price_minor')->distinct()->pluck('currency')->map(static fn (string $from): array => [$from, $own])
            : $channel->listings()->live()->join('inv_items', 'inv_items.id', '=', 'inv_listings.item_id')->distinct()->get(['inv_items.currency as from', 'inv_listings.price_currency as to'])->map(static fn (Listing $l): array => [(string) $l->from, $l->to ?? $own]);

        return $pairs->filter(static fn (array $p): bool => $p[0] !== $p[1])->unique(static fn (array $p): string => PriceRule::pair(...$p))->values()->all();
    }

    // ---- Compare and start --------------------------------------------------------------------

    public function isFresh(Channel $channel): bool
    {
        return $channel->isSite() || ($channel->listings_read_at?->greaterThan(now()->subMinutes(self::FRESH_MINUTES)) && ! $channel->setting('reading'));
    }

    /** Reads what the channel shows now. An own store answers at once. */
    public function look(Channel $channel): void
    {
        if (! $channel->isSite()) {
            $channel->setting('reading') ? $this->sync->queue($channel->id) : $this->channels->readAgain($channel);

            return;
        }
        // While prices are sent each run reads them, and takes over what was changed in the store.
        if ($channel->prices_on_at === null && ($site = $this->sites->site($channel))) {
            $this->prices->readStore($channel, $site, false);
        }
        $this->book->reckon($channel);
    }

    /** Listings that get another price. */
    public function differences(Channel $channel): Builder
    {
        return Listing::query()->where('inv_listings.channel_id', $channel->id)->priceDiffers();
    }

    /** @param ?list<string> $holds */
    public function held(Channel $channel, ?array $holds = null): Builder
    {
        return Listing::query()->where('inv_listings.channel_id', $channel->id)->live()->whereIn('inv_listings.price_hold', $holds ?? PriceBook::TO_CHECK);
    }

    /** A mark of exactly these prices: what the seller looked at has to be what is sent. */
    public function mark(Builder $listings): string
    {
        $seen = hash_init('sha256');
        foreach ((clone $listings)->reorder()->orderBy('inv_listings.id')->toBase()->select(['inv_listings.id', 'inv_listings.price_minor', 'inv_listings.price_target_minor'])->cursor() as $l) {
            hash_update($seen, $l->id.':'.$l->price_minor.':'.$l->price_target_minor.';');
        }

        return substr(hash_final($seen), 0, 32);
    }

    public function start(Channel $channel, string $mark): void
    {
        $no = static fn (string $why) => throw ValidationException::withMessages(['prices' => $why]);
        $channel->isActive() && ! $channel->isByFile() ?: $no('Start the stock of '.$channel->name.' first, then its prices.');
        $channel->price_rule !== null ?: $no('Save a rule first.');
        if ($channel->isSite() && ! $this->sites->site($channel)) {
            $no('This store is not live any more.');
        }
        if (! $this->isFresh($channel)) {
            $this->look($channel);
            $no('The prices at '.$channel->name.' were read too long ago. We are reading them again: compare them in a minute, then start.');
        }
        $channel->isSite() ? $this->look($channel) : $this->book->reckon($channel);
        if (! hash_equals($this->mark($this->differences($channel)), $mark)) {
            $no('Some prices changed while you were looking. Nothing was sent. Compare them again, then start.');
        }
        $channel->update(['prices_on_at' => now(), 'price_error' => null, 'price_failures' => 0, 'price_next_try_at' => null]);
        $channel->listings()->whereNotNull('price_retry_at')->update(['price_retry_at' => null, 'price_failures' => 0, 'price_error' => null]);
        $this->sync->queue($channel->id);
    }

    public function stop(Channel $channel): void
    {
        $channel->update(['prices_on_at' => null, 'price_error' => null, 'price_failures' => 0, 'price_next_try_at' => null]);
    }

    /** The seller says it is fixed, so nothing waits any longer. */
    public function again(Channel $channel): void
    {
        $channel->update(['price_error' => null, 'price_failures' => 0, 'price_next_try_at' => null]);
        $channel->listings()->whereNotNull('price_retry_at')->update(['price_retry_at' => null]);
        $this->sync->queue($channel->id);
    }

    // ---- One listing --------------------------------------------------------------------------

    /** @param self::FOLLOW|self::OWN|self::KEEP $how */
    public function choose(Channel $channel, Listing $listing, string $how, ?int $own = null): Listing
    {
        $listing->update(['price_kept' => $how === self::KEEP, 'own_price_minor' => $how === self::OWN ? $own : null, 'price_ok_minor' => null, 'price_error' => null, 'price_failures' => 0, 'price_retry_at' => null]);

        return $this->settled($channel, $listing);
    }

    /** Yes to an unusual price, and only to the one that was shown. */
    public function agree(Channel $channel, Listing $listing, int $price): Listing
    {
        $this->book->reckon($channel, [$listing->item_id]);
        $listing->refresh();
        if ($listing->price_target_minor !== $price || ! (PriceBook::HOLDS[$listing->price_hold][2] ?? false)) {
            throw ValidationException::withMessages(['prices' => 'This price changed while you were looking. Check it again.']);
        }
        $listing->update(['price_ok_minor' => $price]);

        return $this->settled($channel, $listing);
    }

    /** Yes to all unusual prices of the channel, as they were shown. @return int how many */
    public function agreeAll(Channel $channel, string $mark): int
    {
        $this->book->reckon($channel);
        $held = $this->held($channel, $this->agreeable());
        if (! hash_equals($this->mark($held), $mark)) {
            throw ValidationException::withMessages(['prices' => 'Some of these prices changed while you were looking. Check them again.']);
        }
        $count = $held->toBase()->update(['price_ok_minor' => $this->stock->db()->raw('price_target_minor')]);
        $this->book->reckon($channel);
        $this->sync->queue($channel->id);

        return $count;
    }

    /** @return list<string> what a seller may say yes to */
    public function agreeable(): array
    {
        return array_keys(array_filter(PriceBook::HOLDS, static fn (array $h): bool => $h[2]));
    }

    private function settled(Channel $channel, Listing $listing): Listing
    {
        $this->book->reckon($channel, [$listing->item_id]);
        $this->prices->on($channel) ? $this->sync->queue($channel->id) : null;

        return $listing->refresh();
    }

    // ---- The prices here ----------------------------------------------------------------------

    /** Products without a price here whose listing at the channel shows one in the same money. */
    public function missing(Channel $channel): Builder
    {
        return Listing::query()->where('inv_listings.channel_id', $channel->id)->live()->whereNotNull('inv_listings.price_minor')
            ->whereHas('item', fn (Builder $q) => $q->whereNull('price_minor')->whereNull('archived_at')->whereColumn('inv_items.currency', 'inv_listings.price_currency'));
    }

    /**
     * Gives them the price the channel shows, less its rule. A rule that rounds cannot give every price back: those move to its next ending.
     *
     * @return array{0: int, 1: int} how many products got a price, and how many prices there move
     */
    public function take(Channel $channel, int $userId): array
    {
        $channel->isSite() ? $this->look($channel) : null;
        $rule = PriceRule::of($channel);
        [$done, $moved] = [[], 0];
        foreach ($this->missing($channel)->with('item')->lazyById(200) as $listing) {
            if (! isset($done[$listing->item_id])) {
                $done[$listing->item_id] = true;
                $whole = PriceRule::wholeOnly($channel->kind, $listing->price_currency);
                $price = $rule->undo($listing->price_minor, $whole);
                $moved += (int) ($channel->price_rule !== null && $rule->price($price, '', '', $whole) !== $listing->price_minor);
                $this->book->set($listing->item, $price, $userId, $channel->id);
            }
        }
        $this->sync->announce();

        return [count($done), $moved];
    }

    /** What a product costs at a marketplace by file; null while it has no price or the rule cannot say it. */
    public static function there(Channel $channel, Item $item): ?int
    {
        $to = PriceBook::currency($channel);

        return $item->price_minor === null ? null : (PriceRule::of($channel)->price($item->price_minor, $item->currency, $to, PriceRule::wholeOnly($channel->kind, $to)) ?: null);
    }
}
