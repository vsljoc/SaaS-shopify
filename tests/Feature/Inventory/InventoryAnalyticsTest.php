<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Movement;
use App\Services\Attention;
use App\Services\Inventory\OrderBook;
use App\Services\Inventory\ReorderReport;
use App\Services\Inventory\SalesReport;
use App\Support\ChartScale;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What sells where, what runs out and when to order again. "Now" is Monday 4 January 2027, 11:30 in India. */
final class InventoryAnalyticsTest extends InventoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->owner);
    }

    /** Sells at that moment, as if everything else happened then too. */
    private function sell(Channel $channel, array $pieces, int $daysAgo = 0, string $status = 'open', array $over = []): void
    {
        static $n = 0;
        $at = Carbon::parse(self::NOW, 'UTC')->subDays($daysAgo);
        Carbon::setTestNow($at);
        foreach (array_keys($pieces) as $sku) {
            // Marketplaces connected directly only know what is linked to a product.
            if (($item = $this->book->bySku($channel->workspace_id, $sku)) && $channel->listings()->where('sku', $sku)->doesntExist()) {
                $this->listing($channel, $sku, $item, null);
            }
        }
        app(OrderBook::class)->record($channel, $over + $this->order('O'.++$n, array_map(static fn (string $sku, int $q): array => ['sku' => $sku, 'quantity' => $q], array_keys($pieces), $pieces), $status, $at->toDateTimeString()));
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
    }

    private function itemSince(int $daysAgo, string $sku, int $onHand, array $over = []): Item
    {
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->subDays($daysAgo));
        $item = $this->item($sku, $onHand, $over);
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));

        return $item;
    }

    private function report(string $period = '30d', ?int $channel = null, string $currency = 'INR'): SalesReport
    {
        return new SalesReport($this->book, $this->workspace->id, $period, $channel, $currency);
    }

    private function plan(string $sku, int $days = 30): object
    {
        return app(ReorderReport::class)->rows($this->workspace->id, $days)->firstWhere('sku', $sku);
    }

    // ---- What sells where ---------------------------------------------------------------------

    public function test_only_what_was_really_sold_counts_and_profit_uses_the_cost_of_that_day(): void
    {
        $mug = $this->item('MUG', 100, ['cost_minor' => 20000]);
        $this->item('BOWL', 100);
        $amazon = $this->channel('amazon');
        $meesho = $this->channel('meesho');

        $this->sell($amazon, ['MUG' => 3]);
        $this->sell($meesho, ['MUG' => 2, 'BOWL' => 1], 10); // before the connection: a sale, but not off this stock
        $this->sell($amazon, ['MUG' => 7], 0, 'cancelled');
        $this->sell($amazon, ['MUG' => 9], 0, 'waiting');
        $this->sell($amazon, ['MUG' => 1], 2, 'returned');
        $this->sell($amazon, ['UNKNOWN' => 4], 1);
        $this->assertSame(97, $mug->refresh()->on_hand);
        $mug->update(['cost_minor' => 30000]); // dearer from now on

        $o = $this->report()->overview();
        // 3 sold at a cost of 200 as saved, 2 older ones at today's 300; the bowl and the unknown one have no cost.
        $this->assertSame(['pieces' => 10, 'value' => 500000, 'costed' => 5, 'costed_value' => 250000, 'profit' => 3 * 30000 + 2 * 20000, 'back' => 1, 'undone' => 7, 'orders' => 3], (array) $o['totals']);
        $this->assertSame(4, $o['unlinked']);
        $this->assertSame([['Amazon', 7, 350000, 70], ['Meesho', 3, 150000, 30]], $o['sold']->map(fn ($r) => [$r->channel->name, $r->pieces, $r->value, (int) round($r->share)])->values()->all());

        $products = collect($this->report()->products('value')->items());
        $this->assertSame(['MUG', 'BOWL'], $products->pluck('sku')->all());
        $this->assertSame([['Amazon', 3], ['Meesho', 2]], array_map(fn ($w) => [$w['name'], $w['pieces']], $products[0]->where));
        $this->assertSame([5, 250000, 130000, 1], [$products[0]->pieces, $products[0]->value, $products[0]->profit, $products[0]->back]);
        $this->assertSame(['BOWL', 'MUG'], collect($this->report()->products('slow')->items())->pluck('sku')->all());
        $this->assertSame(['MUG', 'BOWL'], collect($this->report()->products('profit')->items())->pluck('sku')->all());

        // One channel, one shorter time.
        $this->assertSame(3, $this->report('30d', $meesho->id)->overview()['totals']->pieces);
        $this->assertSame(7, $this->report('7d')->overview()['totals']->pieces);
        // A disconnected channel keeps its sales.
        $meesho->update(['removed_at' => now()]);
        $this->assertSame(10, $this->report()->overview()['totals']->pieces);
    }

    public function test_days_are_indian_days_and_the_columns_add_up_in_every_period(): void
    {
        $amazon = $this->channel('amazon');
        $this->item('MUG', 100);
        foreach (['2027-01-03 18:29:00' => 1, '2027-01-03 18:31:00' => 2, '2026-12-06 18:31:00' => 4, '2026-12-05 18:31:00' => 8, '2026-02-03 12:00:00' => 16, '2026-01-31 12:00:00' => 32] as $at => $pieces) {
            app(OrderBook::class)->record($amazon, $this->order($at, [['sku' => 'MUG', 'quantity' => $pieces]], 'shipped', $at));
        }
        $day = $this->report('7d')->overview()['days'];
        $this->assertCount(7, $day);
        // Half past six in the evening in London is midnight in India.
        $this->assertSame([['Sun 3', 1], ['Mon 4', 2]], array_map(fn ($c) => [$c['label'], $c['pieces']], array_slice($day, -2)));
        foreach (['30d' => [30, 15], '13w' => [13, 15], '12m' => [12, 31]] as $period => [$columns, $pieces]) {
            $o = $this->report($period)->overview();
            $this->assertCount($columns, $o['days'], $period);
            $this->assertSame($pieces, array_sum(array_column($o['days'], 'pieces')), $period);
            $this->assertSame([$pieces, $pieces * 50000], [$o['totals']->pieces, $o['totals']->value], $period);
            $this->assertSame($pieces * 50000, array_sum(array_column($o['days'], 'value')), $period);
        }
        $this->assertSame(['Feb', 16], [$this->report('12m')->overview()['days'][0]['label'], $this->report('12m')->overview()['days'][0]['pieces']]);
    }

    public function test_it_is_compared_with_the_time_before_only_when_that_is_known(): void
    {
        $amazon = $this->channel('amazon');
        $this->item('MUG', 100);
        $this->sell($amazon, ['MUG' => 6], 3);
        $this->sell($amazon, ['MUG' => 4], 40);
        // Nothing is known of the first days of the time before, so "50% more" could just mean "connected later".
        $this->assertNull($this->report()->overview()['before']);
        $this->sell($amazon, ['MUG' => 1], 80);
        $o = $this->report()->overview();
        $this->assertSame(4, $o['before']->pieces);
        $this->assertSame(50.0, $o['sold']->first()->change);
        $this->assertNull(SalesReport::change(5, 0));
    }

    public function test_money_of_two_currencies_and_two_sellers_never_mixes(): void
    {
        $amazon = $this->channel('amazon');
        $this->item('MUG', 100, ['cost_minor' => 20000]);
        $this->sell($amazon, ['MUG' => 2], 1);
        $this->sell($amazon, ['MUG' => 2], 2);
        $this->sell($amazon, ['MUG' => 5], 1, 'open', ['currency' => 'USD']);
        $other = $this->user('Ravi', 'ravi@example.test');
        $theirs = $this->workspaceFor($other, 'Ravi Toys');
        $this->sell($this->channel('amazon', ['workspace_id' => $theirs->id]), ['CAR' => 50], 1);

        $this->assertSame(['INR', 'USD'], SalesReport::currencies($this->book, $this->workspace->id));
        $this->assertSame(4, $this->report()->overview()['totals']->pieces);
        // The cost is in rupees, so nothing is said about the profit in dollars.
        $dollars = $this->report('30d', null, 'USD')->overview()['totals'];
        $this->assertSame([5, 0], [$dollars->pieces, $dollars->costed]);
        $this->get('/inventory/analytics')->assertOk()->assertSee('₹2,000')->assertDontSee('CAR')->assertSee('Orders in');
        $this->get('/inventory/analytics?currency=USD')->assertOk()->assertSee('$2,500');
        $this->get('/inventory/analytics?workspace='.$theirs->id)->assertNotFound();
        $this->get('/inventory/reorder?workspace='.$theirs->id)->assertNotFound();
        $this->put('/inventory/reorder/times?workspace='.$theirs->id, ['lead_days' => 3, 'cover_days' => 10])->assertNotFound();
        $this->assertDatabaseCount('inv_settings', 0);
    }

    // ---- What runs out ------------------------------------------------------------------------

    public function test_when_to_order_and_how_many(): void
    {
        $amazon = $this->channel('amazon', ['counting_from' => now()->subYear()]);
        $this->itemSince(40, 'MUG', 100, ['cost_minor' => 20000]);
        for ($d = 29; $d >= 0; $d--) {
            $this->sell($amazon, ['MUG' => 2], $d);
        }
        // 60 in 30 days = 2 a day; the 40 left last 20 days, until 24 January.
        $mug = $this->plan('MUG');
        $this->assertSame([40, 2.0, 20, '2027-01-24', '2027-01-17', ReorderReport::ENOUGH, null], [$mug->offered, $mug->a_day, $mug->lasts, $mug->runs_out->format('Y-m-d'), $mug->order_by->format('Y-m-d'), $mug->state, $mug->quantity]);
        $this->assertSame(0, app(ReorderReport::class)->due($this->workspace->id));

        // 15 days to arrive: order by the 9th. 10 are still there then, so 50 more last another 30 days.
        app(ReorderReport::class)->save($this->workspace->id, 15, 30);
        $mug = $this->plan('MUG');
        $this->assertSame([ReorderReport::SOON, '2027-01-09', 50], [$mug->state, $mug->order_by->format('Y-m-d'), $mug->quantity]);
        // This product takes longer than the others.
        Item::query()->where('sku', 'MUG')->update(['lead_days' => 21]);
        $mug = $this->plan('MUG');
        $this->assertSame([ReorderReport::NOW, '2027-01-03', 60], [$mug->state, $mug->order_by->format('Y-m-d'), $mug->quantity]);
        $this->assertSame(1, app(ReorderReport::class)->due($this->workspace->id));
        // Pieces kept back are not sold, so it runs out sooner.
        Item::query()->where('sku', 'MUG')->update(['buffer' => 30]);
        $this->assertSame([10, 5], [$this->plan('MUG')->offered, $this->plan('MUG')->lasts]);

        $items = app(Attention::class)->for($this->owner, collect(), true)['items'];
        $this->assertContains('1 product runs out before new stock can arrive', array_column($items, 'text'));
        $this->assertHistoryAddsUp();
    }

    public function test_days_without_stock_do_not_make_a_product_look_slow(): void
    {
        $amazon = $this->channel('amazon', ['counting_from' => now()->subYear()]);
        $bowl = $this->itemSince(40, 'BOWL', 20);
        for ($d = 29; $d >= 20; $d--) {
            $this->sell($amazon, ['BOWL' => 2], $d);
        }
        // Sold out for the last 19 days: 20 in 10 days is 2 a day, not 0.7.
        $plan = $this->plan('BOWL');
        $this->assertSame([ReorderReport::OUT, 2.0, 60, 'Counted over 10 days with stock'], [$plan->state, $plan->a_day, $plan->quantity, $plan->why]);
        // Three more were sold than there were: those buyers wait, so they come on top.
        $this->sell($amazon, ['BOWL' => 3], 0);
        $this->assertSame(-3, $bowl->refresh()->on_hand);
        $plan = $this->plan('BOWL');
        // Today it sold, but there was nothing to sell, so today is no day with stock: 23 in 10 days.
        $this->assertSame([2.3, 72], [$plan->a_day, $plan->quantity]);
        // New stock this morning: one more day on which it could be bought.
        $this->book->move($bowl->id, Movement::RECEIVED, 100);
        $this->assertEqualsWithDelta(23 / 11, $this->plan('BOWL')->a_day, 1e-9);
        // Added today, but sold here for a long time: all 30 days count, not only those since a sale.
        $this->item('OLDER', 10);
        $this->sell($this->channel('meesho'), ['OLDER' => 1], 50);
        $this->sell(Channel::query()->where('kind', 'meesho')->sole(), ['OLDER' => 6], 4);
        $this->assertEqualsWithDelta(0.2, $this->plan('OLDER')->a_day, 1e-9);
        // Sold out for good is not a reason to order what nobody wants.
        $this->itemSince(40, 'OLD', 0);
        $this->assertSame([ReorderReport::UNKNOWN, null], [$this->plan('OLD')->state, $this->plan('OLD')->quantity]);
        $this->assertHistoryAddsUp();
    }

    public function test_slow_ones_are_named_and_new_ones_get_no_guess(): void
    {
        $amazon = $this->channel('amazon', ['counting_from' => now()->subYear()]);
        $this->itemSince(100, 'VASE', 10, ['cost_minor' => 50000]);
        $this->sell($amazon, ['VASE' => 2], 60);
        $this->itemSince(3, 'NEW', 10);
        $this->sell($amazon, ['NEW' => 4], 1);
        $this->itemSince(2, 'GONE', 1);
        $this->sell($amazon, ['GONE' => 1], 1);
        $late = $this->itemSince(100, 'LATE', 0);
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->subDays(2));
        $this->book->move($late->id, Movement::RECEIVED, 5);
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));

        $this->assertSame([ReorderReport::STILL, 'No sale in 30 days in stock'], [$this->plan('VASE')->state, $this->plan('VASE')->why]);
        // Over 90 days it did sell, slowly: 2 in 90 days, so 8 last a year.
        $slow = $this->plan('VASE', 90);
        $this->assertSame([ReorderReport::ENOUGH, 360], [$slow->state, $slow->lasts]);
        $this->assertSame([ReorderReport::UNKNOWN, 'Sold 4 in 4 days, too early for an estimate', null], [$this->plan('NEW')->state, $this->plan('NEW')->why, $this->plan('NEW')->a_day]);
        $this->assertSame([ReorderReport::OUT, null], [$this->plan('GONE')->state, $this->plan('GONE')->quantity]);
        $this->assertSame([ReorderReport::UNKNOWN, 'In stock for 3 days only'], [$this->plan('LATE')->state, $this->plan('LATE')->why]);

        $this->get('/inventory/reorder')->assertOk()->assertSee('Product GONE')->assertSee('You decide')->assertDontSee('Product VASE');
        $this->get('/inventory/reorder?show=still')->assertOk()->assertSee('Product VASE')->assertSee('5 Nov 2026')->assertSee('₹4,000');
        $this->get('/inventory/reorder?show=unknown')->assertOk()->assertSee('Product NEW')->assertSee('Product LATE')->assertSee('too early for an estimate');
        $this->get('/inventory/reorder?show=still&q=nothing')->assertOk()->assertSee('No product matches.');
    }

    // ---- Screens ------------------------------------------------------------------------------

    public function test_the_screens_say_what_to_do_when_there_is_nothing_yet(): void
    {
        $this->get('/inventory/analytics')->assertOk()->assertSee('No sales to show yet');
        $this->get('/inventory/reorder')->assertOk()->assertSee('No products yet');
        $item = $this->item('MUG', 5);
        $this->get('/inventory/reorder')->assertOk()->assertSee('Too early to say');
        $this->sell($this->channel('amazon'), ['MUG' => 1], 200);
        $this->get('/inventory/analytics')->assertOk()->assertSee('Nothing was sold in the last 30 days')->assertSee('Look at the last 12 months');
        $this->get('/inventory/analytics?period=12m')->assertOk()->assertSee('Product MUG')->assertSee('Its cost');
        // The missing cost is filled in where it is missing.
        $this->post('/inventory/products/'.$item->id.'/cost', ['cost' => 'x'])->assertSessionHasErrors('cost');
        $this->post('/inventory/products/'.$item->id.'/cost', ['cost' => '120.50'])->assertSessionHasNoErrors();
        $this->assertSame([12050, 'MUG', 5], [$item->refresh()->cost_minor, $item->sku, $item->on_hand]);
        $this->get('/inventory/analytics?period=12m')->assertOk()->assertDontSee('Its cost')->assertSee('₹380');
        $item->update(['archived_at' => now()]);
        $this->get('/inventory/reorder')->assertOk()->assertSee('All your products are archived');
        foreach (['period=1d', 'sort=x', 'channel=x', 'currency=RUPEE'] as $bad) {
            $this->get('/inventory/analytics?'.$bad)->assertRedirect();
        }
        $this->get('/inventory/reorder?days=5')->assertRedirect();
    }

    public function test_the_files_hold_the_same_numbers_and_no_formulas(): void
    {
        $amazon = $this->channel('amazon', ['name' => '=Shop', 'counting_from' => now()->subYear()]);
        $this->itemSince(20, 'MUG', 12, ['name' => '=1+1', 'cost_minor' => 12050]);
        $this->sell($amazon, ['MUG' => 6], 10);
        $this->sell($amazon, ['MUG' => 6], 5);
        $this->sell($amazon, ['LOOSE' => 2], 5);
        $sales = $this->get('/inventory/analytics/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("MUG,'=1+1,'=Shop,2,12,6000,12,4554,0,0,INR", $sales);
        $this->assertStringContainsString("Not linked to a product\",'=Shop,1,2,1000,0,,0,0,INR", $sales);
        // On the shelf for 16 of its 21 days: 0.75 a day, 30 days of that is 23.
        $order = $this->get('/inventory/reorder/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("MUG,'=1+1,\"Sold out\",0,12,0.75,2027-01-04,2027-01-04,23,0,7,120.5,2771.5,INR", $order);
        $this->get('/inventory/reorder')->assertOk()->assertSee('₹2,771.50');
    }

    public function test_delivery_times_are_checked_and_saved_for_everyone_who_keeps_this_stock(): void
    {
        $item = $this->item('MUG', 5);
        $this->put('/inventory/reorder/times?workspace='.$this->workspace->id, ['lead_days' => 0, 'cover_days' => 400])->assertSessionHasErrors(['lead_days', 'cover_days']);
        $this->put('/inventory/reorder/times?workspace='.$this->workspace->id, ['lead_days' => 10, 'cover_days' => 45])->assertSessionHasNoErrors()->assertRedirect('/inventory/reorder?workspace='.$this->workspace->id);
        $this->put('/inventory/reorder/times?workspace='.$this->workspace->id, ['lead_days' => 12, 'cover_days' => 45])->assertSessionHasNoErrors();
        $this->assertSame(['lead_days' => 12, 'cover_days' => 45], app(ReorderReport::class)->settings($this->workspace->id));
        // Asking first gives the same words and saves nothing.
        $this->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'lead_days,cover_days', 'Accept' => 'application/json'])->put('/inventory/reorder/times?workspace='.$this->workspace->id, ['lead_days' => 0, 'cover_days' => 1])->assertStatus(422)->assertJsonValidationErrors('lead_days');
        $this->flushHeaders();

        $url = '/inventory/products/'.$item->id;
        $this->put($url, ['name' => 'Mug', 'sku' => 'MUG', 'lead_days' => 20])->assertSessionHasNoErrors();
        $this->assertSame(20, $item->refresh()->lead_days);
        $this->get($url)->assertOk()->assertSee('Days until new stock arrives')->assertSee('Too early to say');
        $this->put($url, ['name' => 'Mug', 'sku' => 'MUG', 'lead_days' => 999])->assertSessionHasErrors('lead_days');

        // Somebody without a say in this stock.
        $this->actingAs($this->user('Mina', 'mina@example.test'));
        $this->get('/inventory/reorder?workspace='.$this->workspace->id)->assertNotFound();
        $this->post($url.'/cost', ['cost' => 1])->assertNotFound();
    }

    public function test_the_platform_owner_can_switch_it_off_alone(): void
    {
        $item = $this->item('MUG', 5, ['lead_days' => 20]);
        $this->get('/inventory')->assertOk()->assertSee('Reorder')->assertSee('Analytics');
        $this->switches(['inventory.analytics']);
        foreach (['/analytics', '/analytics/export', '/reorder', '/reorder/export'] as $screen) {
            $this->get('/inventory'.$screen)->assertNotFound();
        }
        $this->get('/inventory')->assertOk()->assertDontSee('/inventory/reorder')->assertDontSee('/inventory/analytics');
        $url = '/inventory/products/'.$item->id;
        $this->get($url)->assertOk()->assertDontSee('Days until new stock arrives')->assertDontSee('/inventory/reorder');
        // The field is not on the form then, so saving leaves the number alone.
        $this->put($url, ['name' => 'Mug', 'sku' => 'MUG'])->assertSessionHasNoErrors();
        $this->assertSame(20, $item->refresh()->lead_days);
        $this->assertNotContains('inventory.reorder', array_column(app(Attention::class)->for($this->owner, collect(), true)['items'], 'route'));
        $this->switches(['inventory']);
        $this->get('/inventory/analytics')->assertNotFound();
    }

    public function test_the_scale_of_a_chart_is_round(): void
    {
        foreach ([0 => 2, 1 => 2, 3 => 4, 7 => 8, 9 => 10, 11 => 20, 45 => 60, 100 => 100, 101 => 200] as $highest => $top) {
            $this->assertSame($top, ChartScale::top($highest), (string) $highest);
        }
        $this->assertSame(2000000, ChartScale::top(1234567, 100));
        $this->assertSame(['₹950', '₹12.5k', '₹1.5 L', '₹2 Cr', '$2k', '₹0'], [Money::short(95000), Money::short(1250000), Money::short(15000000), Money::short(2000000000), Money::short(200000, 'USD'), Money::short(0)]);
    }
}
