<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\PriceChange;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\PriceBook;
use App\Services\Inventory\PriceRule;
use App\Services\Inventory\Prices;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** One price for each product, a rule for each channel: what is worked out, held back, sent and kept in the history. */
final class PricesTest extends InventoryTestCase
{
    private array $sent = [];

    /** Amazon that takes every price, except for some SKUs. */
    private function amazon(array $refuses = [], int $status = 200): void
    {
        $this->sent = [];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) use ($refuses, $status) {
            if (str_contains($r->url(), '/auth/o2/token')) {
                return Http::response(['access_token' => 'Atza', 'expires_in' => 3600]);
            }
            if (str_contains($r->url(), '/orders?')) {
                return Http::response(['orders' => [], 'pagination' => []]);
            }
            $patch = $r['patches'][0];
            $sku = rawurldecode(basename(parse_url($r->url(), PHP_URL_PATH)));
            if (str_contains($patch['path'], 'purchasable_offer')) {
                if ($status !== 200) {
                    return Http::response([], $status);
                }
                $this->sent[$sku] = $patch['value'][0]['our_price'][0]['schedule'][0]['value_with_tax'];
            } else {
                $this->sent['stock '.$sku] = $patch['value'][0]['quantity'];
            }

            return Http::response(in_array($sku, $refuses, true) ? ['status' => 'INVALID', 'issues' => [['severity' => 'ERROR', 'message' => 'Not this price']]] : ['status' => 'ACCEPTED', 'issues' => []]);
        });
    }

    private function priced(Channel $channel, string $sku, ?int $price, ?int $shown, array $item = [], array $listing = []): Listing
    {
        $item = $this->item($sku, 5, $item + ['price_minor' => $price, 'currency' => 'INR']);

        return $this->listing($channel, $sku, $item, 5, $listing + ['price_minor' => $shown, 'price_currency' => 'INR']);
    }

    /** @return array<string, array{0: ?int, 1: ?string}> */
    private function targets(Channel $channel): array
    {
        app(PriceBook::class)->reckon($channel);

        return Listing::query()->where('channel_id', $channel->id)->orderBy('id')->get()->mapWithKeys(fn ($l) => [$l->external_id => [$l->price_target_minor, $l->price_hold]])->all();
    }

    private function history(): array
    {
        return PriceChange::query()->orderBy('id')->get()->map(fn ($c) => [$c->what, $c->old_minor, $c->new_minor, $c->currency])->all();
    }

    // ---- The rule -----------------------------------------------------------------------------

    public function test_a_rule_gives_the_price_and_back(): void
    {
        $price = fn (array $rule, int $minor, string $to = 'INR', bool $whole = false): ?int => (new PriceRule(...$rule))->price($minor, 'INR', $to, $whole);
        $this->assertSame(50000, $price([], 50000));
        $this->assertSame([56000, 57000, 55900, 49900, 55999], [$price([12.0], 50000), $price([12.0, 1000], 50000), $price([12.0, 0, 'nine'], 50000), $price([0.0, 0, 'ninetynine'], 52000), $price([12.0, 0, 'cents'], 50000)]);
        $this->assertSame([41200, 41240, 41200], [$price([0.0, 0, 'whole'], 41240), $price([], 41240), $price([], 41240, 'INR', true)], 'Flipkart takes no paise');
        $this->assertSame([600, 672], [$price(['rates' => ['INR>USD' => 83.4]], 50040, 'USD'), $price(['percent' => 12.0, 'rates' => ['INR>USD' => 83.4]], 50040, 'USD')]);
        $this->assertNull($price([], 50000, 'USD'), 'without an exchange rate nothing is guessed');
        $this->assertSame(0, $price([0.0, -60000], 50000), 'nothing would be left');
        $this->assertSame([300, 900, 1900], [$price([0.0, 0, 'nine'], 300), $price([0.0, 0, 'nine'], 850), $price([0.0, 0, 'nine'], 1500)], 'a nice ending never makes a small price vanish');
        foreach ([[12.0, 0, 'nine'], [12.0, 1000], [-5.0], []] as $rule) {
            $shown = $price($rule, 50000);
            $this->assertSame($shown, $price($rule, (new PriceRule(...$rule))->undo($shown)), 'a price taken over from there stays the same there');
        }
        $this->assertSame('Your price here, 12% more, plus ₹10, ending in 9', (new PriceRule(12.0, 1000, 'nine'))->words());
        $this->assertSame(['The same as your price here', 'Your price here, 2.5% less'], [(new PriceRule)->words(), (new PriceRule(-2.5))->words()]);
    }

    public function test_unusual_prices_wait_for_a_yes(): void
    {
        $channel = $this->channel('amazon', ['price_rule' => ['percent' => 10]]);
        $this->priced($channel, 'OK', 50000, 52000);
        $this->priced($channel, 'SAME', 50000, 55000);
        $this->priced($channel, 'JUMP', 50000, 20000);
        $this->priced($channel, 'COST', 50000, 54000, ['cost_minor' => 60000]);
        $this->priced($channel, 'MRP', 50000, 54000, [], ['meta' => ['mrp' => 54900]]);
        $this->priced($channel, 'UNKNOWN', 50000, null);
        $this->priced($channel, 'NONE', null, 52000);
        $this->priced($channel, 'KEPT', 50000, 52000, [], ['price_kept' => true]);
        $this->priced($channel, 'OWN', 50000, 52000, [], ['own_price_minor' => 53000]);
        $this->priced($channel, 'MANY', 50000, null, [], ['meta' => ['several_prices' => true]]);
        $this->priced($channel, 'USD', 50000, 600, [], ['price_currency' => 'USD']);
        $this->priced($channel, 'YES', 50000, 20000, [], ['price_ok_minor' => 55000]);
        $this->assertSame([
            'OK' => [55000, null], 'SAME' => [55000, null], 'JUMP' => [55000, 'jump'], 'COST' => [55000, 'below_cost'], 'MRP' => [55000, 'over_mrp'], 'UNKNOWN' => [55000, 'unknown'], 'NONE' => [null, 'no_price'],
            'KEPT' => [null, 'kept'], 'OWN' => [53000, null], 'MANY' => [null, 'several'], 'USD' => [null, 'no_rate'], 'YES' => [55000, null],
        ], $this->targets($channel));
        $this->assertSame(['OK', 'OWN', 'YES'], app(Prices::class)->differences($channel)->orderBy('id')->pluck('external_id')->all());
        $channel->update(['price_rule' => ['percent' => 10, 'below_cost' => true, 'rates' => ['INR>USD' => 80]]]);
        $targets = $this->targets($channel->refresh());
        $this->assertSame([[55000, null], [688, null]], [$targets['COST'], $targets['USD']]);
    }

    public function test_a_bundle_follows_when_the_cost_of_a_part_changes(): void
    {
        $channel = $this->channel('amazon', ['price_rule' => []]);
        $part = $this->item('P', 5, ['cost_minor' => 10000]);
        $bundle = $this->item('B', 0, ['price_minor' => 25000, 'is_bundle' => true]);
        $this->book->db()->table('inv_item_parts')->insert(['bundle_id' => $bundle->id, 'item_id' => $part->id, 'pieces' => 2]);
        $this->listing($channel, 'B', $bundle, 2, ['price_minor' => 24000, 'price_currency' => 'INR']);
        $this->assertSame(['B' => [25000, null]], $this->targets($channel));
        $part->update(['cost_minor' => 15000]);
        app(PriceBook::class)->follow([$part->id]);
        $this->assertSame('below_cost', Listing::query()->sole()->price_hold);
    }

    // ---- Sending ------------------------------------------------------------------------------

    public function test_nothing_is_sent_before_the_start_and_then_what_was_compared(): void
    {
        $channel = $this->channel('amazon', ['orders_checked_at' => now()]);
        $mug = $this->priced($channel, 'MUG', 50000, 48000);
        $this->priced($channel, 'PEN', 9000, 9000);
        $this->amazon();
        $prices = app(Prices::class);
        $this->assertTrue($prices->saveRule($channel, new PriceRule(12.0, 0, PriceRule::NINE)));
        $this->assertFalse($prices->saveRule($channel, new PriceRule(12.0, 0, PriceRule::NINE)), 'the same rule changes nothing');
        $this->sync($channel);
        $this->assertSame([], $this->sent);

        // Read two hours ago: too old to replace prices by.
        $channel->update(['settings' => ['reading' => null] + $channel->settings, 'listings_read_at' => now()->subHours(2)]);
        try {
            $prices->start($channel, $prices->mark($prices->differences($channel)));
            $this->fail('started with old prices');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('read too long ago', $e->getMessage());
        }
        $this->assertNotNull($channel->refresh()->setting('reading'));
        $channel->update(['settings' => ['reading' => null] + $channel->settings, 'listings_read_at' => now()->subMinutes(5)]);
        $mark = $prices->mark($prices->differences($channel));
        // A price changes while the seller looks at the list.
        app(PriceBook::class)->set($mug->item, 51000, $this->owner->id);
        try {
            $prices->start($channel, $mark);
            $this->fail('started with other prices than shown');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('Some prices changed while you were looking', $e->getMessage());
        }
        $this->assertNull($channel->refresh()->prices_on_at);
        $prices->start($channel, $prices->mark($prices->differences($channel)));
        $channel = $this->sync($channel);
        $this->assertSame(['MUG' => 569, 'PEN' => 99], $this->sent);
        $this->assertSame([null, null, 'active'], [$channel->price_error, $channel->last_error, $channel->status]);
        $this->assertSame([[PriceChange::HERE, 50000, 51000, 'INR'], [PriceChange::SENT, 48000, 56900, 'INR'], [PriceChange::SENT, 9000, 9900, 'INR']], $this->history());

        // Nothing to do, nothing sent. A new price follows; a new rule stops everything until it was compared.
        $this->amazon();
        $this->sync($channel);
        $this->assertSame([], $this->sent);
        app(PriceBook::class)->set($mug->item->refresh(), 60000, $this->owner->id);
        $this->sync($channel);
        $this->assertSame(['MUG' => 669], $this->sent);
        $prices->saveRule($channel->refresh(), new PriceRule(20.0));
        $this->amazon();
        $this->sync($channel);
        $this->assertSame([[], null], [$this->sent, $channel->refresh()->prices_on_at]);
    }

    public function test_trouble_with_prices_never_stops_the_stock(): void
    {
        $channel = $this->channel('amazon', ['orders_checked_at' => now(), 'price_rule' => [], 'prices_on_at' => now()]);
        $mug = $this->priced($channel, 'MUG', 50000, 48000);
        $this->priced($channel, 'PEN', 9000, 8000);
        $this->amazon(['PEN']);
        $channel = $this->sync($channel);
        $pen = Listing::query()->where('sku', 'PEN')->sole();
        $this->assertSame([50000, null, 8000, 'Not this price', 1], [$mug->refresh()->price_minor, $mug->price_error, $pen->price_minor, $pen->price_error, $pen->price_failures]);
        $this->assertTrue($pen->price_retry_at->equalTo(now()->addMinutes(5)));
        $this->amazon();
        $this->sync($channel);
        $this->assertSame([], $this->sent, 'it waits before it tries again');
        $this->travel(6)->minutes();
        $channel->update(['orders_checked_at' => now()]);
        $this->sync($channel);
        $this->assertSame([['PEN' => 90], null], [$this->sent, $pen->refresh()->price_error]);

        // Amazon refuses everything about prices: the stock still goes, and the channel stays on.
        app(PriceBook::class)->set($mug->item->refresh(), 52000);
        $this->book->move($mug->item_id, 'received', 3);
        $this->amazon([], 403);
        $channel = $this->sync($channel);
        $this->assertSame([['stock MUG' => 8], 'active', null, 1], [$this->sent, $channel->status, $channel->last_error, $channel->price_failures]);
        $this->assertNotNull($channel->price_error);
        $this->assertTrue($channel->price_next_try_at->equalTo(now()->addSeconds(300)));
        $this->amazon();
        app(Prices::class)->again($channel);
        $channel = $this->sync($channel->refresh());
        $this->assertSame([['MUG' => 520], null, 0], [$this->sent, $channel->price_error, $channel->price_failures]);

        // Switched off by the platform owner: the rule stays, nothing is sent.
        app(PriceBook::class)->set($mug->item->refresh(), 53000);
        $this->amazon();
        $this->switches(['inventory.prices']);
        $this->sync($channel);
        $this->assertSame([], $this->sent);
        $this->switches([]);
        $this->sync($channel);
        $this->assertSame(['MUG' => 530], $this->sent);
    }

    public function test_a_price_changed_there_is_noticed_and_corrected(): void
    {
        $channel = $this->channel('amazon', ['orders_checked_at' => now(), 'price_rule' => [], 'prices_on_at' => now()]);
        $mug = $this->priced($channel, 'MUG', 50000, 50000);
        $book = app(PriceBook::class);
        $seen = function (?array $price) use ($mug, $book): Listing {
            $book->seen($mug->refresh(), $price);
            $mug->save();

            return $mug;
        };
        $this->assertSame(47000, $seen(['minor' => 47000, 'currency' => 'INR'])->price_minor);
        $this->assertSame([[PriceChange::THERE, 50000, 47000, 'INR']], $this->history());
        $this->amazon();
        $this->sync($channel);
        $this->assertSame([['MUG' => 500], 50000], [$this->sent, $mug->refresh()->price_minor]);
        // Amazon still shows the old price for a while. That is not somebody's change.
        $this->assertSame(50000, $seen(['minor' => 47000, 'currency' => 'INR'])->price_minor);
        $this->travel(31)->minutes();
        $this->assertSame(47000, $seen(['minor' => 47000, 'currency' => 'INR'])->price_minor);
        $this->assertNull($seen(null)->price_minor);
    }

    public function test_answers_to_single_listings_and_taking_over_prices(): void
    {
        $channel = $this->channel('amazon', ['price_rule' => ['percent' => 10], 'listings_read_at' => now()]);
        $jump = $this->priced($channel, 'JUMP', 50000, 20000);
        $this->priced($channel, 'FREE', null, 55000);
        $this->priced($channel, 'OTHER', null, 700, [], ['price_currency' => 'USD']);
        $prices = app(Prices::class);
        $this->targets($channel);
        try {
            $prices->agree($channel, $jump->refresh(), 54000);
            $this->fail('agreed to a price that was not shown');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame('jump', $jump->refresh()->price_hold);
        }
        $this->assertNull($prices->agree($channel, $jump, 55000)->price_hold);
        $this->assertSame([53000, null], [$prices->choose($channel, $jump, Prices::OWN, 53000)->price_target_minor, $jump->refresh()->price_ok_minor]);
        $this->assertSame(['jump', 'kept'], [$jump->price_hold, $prices->choose($channel, $jump, Prices::KEEP)->price_hold]);
        $this->assertSame([55000, null], [$prices->choose($channel, $jump, Prices::FOLLOW)->price_target_minor, $jump->refresh()->own_price_minor]);
        $this->assertSame(1, $prices->agreeAll($channel, $prices->mark($prices->held($channel, $prices->agreeable()))));
        $this->assertNull($jump->refresh()->price_hold);

        // The price there, less the rule: nothing changes at Amazon, and dollars are never taken for rupees.
        $this->assertSame([1, 0], $prices->take($channel, $this->owner->id));
        $this->assertSame([50000, null], [Item::query()->where('sku', 'FREE')->value('price_minor'), Item::query()->where('sku', 'OTHER')->value('price_minor')]);
        $this->assertSame(['JUMP'], $prices->differences($channel)->pluck('external_id')->all());
        $this->assertSame([[PriceChange::HERE, null, 50000, 'INR']], $this->history());
    }

    public function test_a_marketplace_that_wants_a_break_gets_the_rest_later(): void
    {
        $this->marketplaceApp('walmart');
        $channel = $this->channel('walmart', ['orders_checked_at' => now(), 'price_rule' => ['rates' => ['INR>USD' => 100]], 'prices_on_at' => now()]);
        foreach (['A', 'B', 'C'] as $sku) {
            $this->priced($channel, $sku, 100000, 900, [], ['price_currency' => 'USD']);
        }
        $asked = 0;
        Http::fake(['*/v3/token' => Http::response(['access_token' => 'wm', 'expires_in' => 900]), '*/v3/orders*' => Http::response(['list' => ['meta' => [], 'elements' => ['order' => []]]]),
            '*/v3/price' => function () use (&$asked) {
                return ++$asked < 3 ? Http::response(['ItemPriceResponse' => []]) : Http::response([], 429);
            }]);
        $channel = $this->sync($channel);
        $this->assertSame([1000, 1000, 900], Listing::query()->orderBy('id')->pluck('price_minor')->all());
        $this->assertSame([null, true], [$channel->price_error, $channel->price_next_try_at->equalTo(now()->addMinutes(10))]);
    }
}
