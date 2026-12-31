<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Item;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Place;
use App\Services\Inventory\Bundles;
use App\Services\Inventory\OrderBook;
use App\Services\Inventory\Places;
use App\Services\Inventory\ReorderReport;
use App\Services\Inventory\SalesReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Where pieces are, and products made of other products. */
final class PlacesAndBundlesTest extends InventoryTestCase
{
    private OrderBook $orders;

    private Places $places;

    private Bundles $bundles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = app(OrderBook::class);
        $this->places = app(Places::class);
        $this->bundles = app(Bundles::class);
    }

    /** @return array{0: Place, 1: Place} the main place and a second one */
    private function shopAndStore(): array
    {
        $store = $this->places->add($this->workspace->id, 'Warehouse', null, 'Shop');

        return [Place::query()->where('is_main', true)->sole(), $store];
    }

    private function bundle(string $sku, array $parts): Item
    {
        return $this->bundles->make($this->workspace->id, ['sku' => $sku, 'name' => 'Bundle '.$sku], $parts);
    }

    /** @return list<int> pieces per place, main first */
    private function at(Item $item): array
    {
        return array_values($this->book->stockAt($item->refresh()));
    }

    private function refused(string $field, callable $work): string
    {
        try {
            $work();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());

            return $e->errors()[$field][0];
        }
        $this->fail('This was allowed.');
    }

    // ---- Places -------------------------------------------------------------------------------

    public function test_the_first_place_changes_no_number_and_pieces_move_without_changing_the_total(): void
    {
        $mug = $this->item('MUG', 10);
        $this->assertSame([], $this->book->stockAt($mug));
        [$shop, $store] = $this->shopAndStore();
        $this->assertSame([10, 0], $this->at($mug));
        $this->book->takeTouched();

        $this->book->carry($mug->id, $shop->id, $store->id, 4, ['user_id' => $this->owner->id]);
        $this->assertSame([6, 4], $this->at($mug));
        $this->assertSame(10, $mug->on_hand);
        $this->assertSame([], $this->book->takeTouched(), 'No channel has to hear of it.');
        $line = Movement::query()->where('kind', Movement::MOVED)->sole();
        $this->assertSame([0, 10, 4, $shop->id, $store->id], [$line->quantity, $line->balance, $line->moved, $line->place_id, $line->to_place_id]);
        $this->assertStringContainsString('only 6', $this->refused('pieces', fn () => $this->book->carry($mug->id, $shop->id, $store->id, 7)));
        $this->refused('to', fn () => $this->book->carry($mug->id, $shop->id, $shop->id, 1));

        // By hand at one place, and a count of one place.
        $this->book->move($mug->id, Movement::RECEIVED, 5, ['place_id' => $store->id]);
        $this->assertSame([6, 9], $this->at($mug));
        $this->book->setTo($mug->id, 2, ['place_id' => $shop->id]);
        $this->assertSame([2, 9], $this->at($mug));
        $this->assertSame(11, $mug->on_hand);
        $this->assertSame(['products' => 1, 'pieces' => 9], $this->places->sums($store));
        $this->assertSame(['products' => 1, 'pieces' => 2], $this->places->sums($shop));
        $this->assertHistoryAddsUp();
    }

    public function test_sales_come_from_where_the_channel_ships_and_cancelled_ones_go_back_there(): void
    {
        $mug = $this->item('MUG', 10);
        [$shop, $store] = $this->shopAndStore();
        $this->book->carry($mug->id, $shop->id, $store->id, 4);
        $amazon = $this->channel('amazon', ['place_id' => $store->id]);
        $meesho = $this->channel('meesho');
        $this->listing($amazon, 'MUG', $mug, 10);
        $this->listing($meesho, 'MUG', $mug, 10);

        $this->orders->record($amazon, $this->order('A1', [['sku' => 'MUG', 'quantity' => 3]]));
        $this->assertSame([6, 1], $this->at($mug));
        $this->orders->record($meesho, $this->order('M1', [['sku' => 'MUG', 'quantity' => 1]]));
        $this->assertSame([5, 1], $this->at($mug));
        // One order, two places.
        $big = $this->order('A2', [['sku' => 'MUG', 'quantity' => 4]]);
        $this->orders->record($amazon, $big);
        $this->assertSame([2, 0], $this->at($mug));
        $this->orders->record($amazon, ['status' => 'cancelled'] + $big);
        $this->assertSame([5, 1], $this->at($mug));
        // More than there is: the place it ships from owes them.
        $this->orders->record($amazon, $this->order('A3', [['sku' => 'MUG', 'quantity' => 8]]));
        $this->assertSame([0, -2], $this->at($mug));
        $this->assertSame(-2, $mug->on_hand);
        $this->assertHistoryAddsUp();
    }

    public function test_another_main_place_and_removing_places_keep_every_number(): void
    {
        $mug = $this->item('MUG', 10);
        $cup = $this->item('CUP', 3);
        [$shop, $store] = $this->shopAndStore();
        $this->book->carry($mug->id, $shop->id, $store->id, 4);
        $amazon = $this->channel('amazon', ['place_id' => $store->id]);

        $this->places->makeMain($store);
        $this->assertSame([[4, 6], [0, 3]], [$this->at($mug), $this->at($cup)]);
        $this->places->makeMain($store->refresh());
        $this->assertSame([4, 6], $this->at($mug));
        $this->assertStringContainsString('main place', $this->refused('place', fn () => $this->places->remove($store->refresh())));
        $this->assertStringContainsString('2 products', $this->refused('place', fn () => $this->places->remove($shop->refresh())));
        $this->places->makeMain($shop->refresh());
        $this->assertSame([6, 4], $this->at($mug));

        $this->book->carry($mug->id, $store->id, $shop->id, 4);
        $this->places->remove($store->refresh());
        $this->assertNull($amazon->refresh()->place_id);
        $this->assertSame([10], $this->at($mug));
        $this->places->remove($shop->refresh());
        $this->assertSame([], $this->at($mug));
        $this->assertSame([10, 3], [$mug->on_hand, $cup->refresh()->on_hand]);
        $this->assertSame(0, DB::table('inv_place_stock')->count());
        $this->assertHistoryAddsUp();
    }

    public function test_a_place_name_is_there_once(): void
    {
        $this->shopAndStore();
        $this->refused('name', fn () => $this->places->add($this->workspace->id, ' warehouse ', null));
        $this->places->add($this->workspace->id, 'Attic', 'Key at the neighbour');
        $this->assertSame(['Shop', 'Attic', 'Warehouse'], $this->places->all($this->workspace->id)->pluck('name')->all());
        $this->assertNull($this->places->find($this->workspaceFor($this->owner, 'Other')->id, $this->places->all($this->workspace->id)->first()->id));
    }

    // ---- Bundles ------------------------------------------------------------------------------

    public function test_a_bundle_can_be_sold_as_often_as_its_parts_allow(): void
    {
        $mug = $this->item('MUG', 10, ['buffer' => 1, 'cost_minor' => 5000]);
        $tea = $this->item('TEA', 7, ['cost_minor' => 2000]);
        $set = $this->bundle('SET', [$mug->id => 2, $tea->id => 1]);
        foreach ([[10, 7, 4], [3, 7, 1], [2, 7, 0], [10, 0, 0], [30, 2, 2], [-1, 5, 0]] as [$mugs, $teas, $want]) {
            $this->book->setTo($mug->id, $mugs);
            $this->book->setTo($tea->id, $teas);
            $this->assertSame($want, Item::query()->findOrFail($set->id)->available(), "$mugs mugs, $teas teas");
            $this->assertSame($want, (int) Item::query()->whereKey($set->id)->selectRaw(Item::AVAILABLE_SQL.' as a')->value('a'), "$mugs mugs, $teas teas in SQL");
        }
        $this->book->setTo($mug->id, 10);
        $this->assertSame(12000, Item::query()->findOrFail($set->id)->costMinor());
        $tea->refresh()->update(['archived_at' => now()]);
        $this->assertSame(0, Item::query()->findOrFail($set->id)->available());
        $this->assertSame(0, (int) Item::query()->whereKey($set->id)->selectRaw(Item::AVAILABLE_SQL.' as a')->value('a'));
        $this->expectException(LogicException::class);
        $this->book->move($set->id, Movement::RECEIVED, 1);
    }

    public function test_selling_a_bundle_takes_its_parts_and_a_cancelled_one_brings_them_back(): void
    {
        $mug = $this->item('MUG', 10);
        $tea = $this->item('TEA', 7);
        $set = $this->bundle('SET', [$mug->id => 2, $tea->id => 1]);
        $amazon = $this->channel('amazon');
        $this->listing($amazon, 'SET', $set, 5);
        $this->book->takeTouched();

        $order = $this->order('B1', [['sku' => 'SET', 'quantity' => 3]]);
        $this->orders->record($amazon, $order);
        $this->assertSame([4, 4, 0], [$mug->refresh()->on_hand, $tea->refresh()->on_hand, $set->refresh()->on_hand]);
        $this->assertSame(2, $set->available());
        $this->assertEqualsCanonicalizing([$mug->id, $tea->id], $this->book->takeTouched());
        // What is in it changes later; the old order still gives back what it took.
        $this->bundles->change($set, [$mug->id => 1, $tea->id => 1]);
        $this->orders->record($amazon, ['status' => 'cancelled'] + $order);
        $this->assertSame([10, 7], [$mug->refresh()->on_hand, $tea->refresh()->on_hand]);
        $this->orders->record($amazon, $this->order('B2', [['sku' => 'SET', 'quantity' => 1]]));
        $this->assertSame([9, 6], [$mug->refresh()->on_hand, $tea->refresh()->on_hand]);
        $this->assertHistoryAddsUp();
    }

    public function test_what_can_be_in_a_bundle(): void
    {
        $mug = $this->item('MUG', 10);
        $tea = $this->item('TEA', 7);
        $set = $this->bundle('SET', [$mug->id => 2]);
        $this->assertStringContainsString('two products', $this->refused('lines', fn () => $this->bundle('ONE', [$mug->id => 1])));
        $this->refused('lines', fn () => $this->bundle('BOX', [$set->id => 1, $tea->id => 1]));
        $this->refused('lines', fn () => $this->bundles->change($set, [$set->id => 2]));
        $this->assertStringContainsString('another bundle', $this->refused('lines', fn () => $this->bundles->change($mug, [$tea->id => 2])));
        $other = $this->workspaceFor($this->owner, 'Other');
        $theirs = $this->book->create($other->id, ['sku' => 'X', 'name' => 'X'], 5);
        $this->refused('lines', fn () => $this->bundle('MIX', [$mug->id => 1, $theirs->id => 1]));
    }

    public function test_an_ordinary_product_becomes_a_bundle_and_back(): void
    {
        $mug = $this->item('MUG', 12);
        $six = $this->item('MUG-6', 3, ['buffer' => 1, 'cost_minor' => 100]);
        [$shop, $store] = $this->shopAndStore();
        $this->book->carry($six->id, $shop->id, $store->id, 2);
        $amazon = $this->channel('amazon');
        $this->listing($amazon, 'MUG-6', $six, 3);
        $order = $this->order('P1', [['sku' => 'MUG-6', 'quantity' => 1]]);
        $this->orders->record($amazon, $order);
        $this->assertSame(2, $six->refresh()->on_hand);

        $this->bundles->change($six, [$mug->id => 6], $this->owner->id);
        $six->refresh();
        $this->assertSame([true, 0, 2, null], [$six->is_bundle, $six->on_hand, $six->available(), $six->cost_minor]);
        $this->assertSame(0, DB::table('inv_place_stock')->where('item_id', $six->id)->count());
        // The pack sold before that was a pack of its own: cancelling it gives back the mugs in it, once.
        $this->orders->record($amazon, ['status' => 'cancelled'] + $order);
        $this->assertSame(0, $six->refresh()->on_hand);
        $this->assertSame(18, $mug->refresh()->on_hand);

        $this->bundles->dissolve($six);
        $this->assertSame([false, 0], [$six->refresh()->is_bundle, $six->available()]);
        $this->book->setTo($six->id, 4);
        $this->assertSame(4, $six->refresh()->available());
        $this->assertHistoryAddsUp();
    }

    public function test_reports_count_a_bundle_for_what_is_in_it(): void
    {
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->subDays(20));
        $mug = $this->item('MUG', 100, ['cost_minor' => 5000]);
        $tea = $this->item('TEA', 100, ['cost_minor' => 2000]);
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
        $set = $this->bundle('SET', [$mug->id => 2, $tea->id => 1]);
        $amazon = $this->channel('amazon', ['counting_from' => now()->subDays(30)]);
        $this->listing($amazon, 'SET', $set, 5);
        $this->listing($amazon, 'MUG', $mug, 5);
        $this->orders->record($amazon, $this->order('B1', [['sku' => 'SET', 'quantity' => 4], ['sku' => 'MUG', 'quantity' => 1]]));

        $rows = app(ReorderReport::class)->rows($this->workspace->id)->keyBy('sku');
        $this->assertSame(['MUG', 'TEA'], $rows->keys()->sort()->values()->all());
        $this->assertSame([9, 4], [$rows['MUG']->sold, $rows['TEA']->sold]);

        $sales = new SalesReport($this->book, $this->workspace->id, '30d', null, 'INR');
        $row = collect($sales->products('value')->items())->firstWhere('sku', 'SET');
        $this->assertSame([4, 200000, 200000 - 4 * 12000], [$row->pieces, $row->value, $row->profit]);
    }
}
