<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Item;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use App\Models\Inventory\OrderLine;
use App\Services\Inventory\OrderBook;
use LogicException;

/** The shared stock, its history, and what orders take off it. */
final class StockAndOrdersTest extends InventoryTestCase
{
    private OrderBook $orders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = app(OrderBook::class);
    }

    public function test_every_change_is_written_down(): void
    {
        $item = $this->item('MUG', 10, ['cost_minor' => 12000]);
        $this->book->move($item->id, Movement::RECEIVED, 5, ['user_id' => $this->owner->id, 'note' => 'From Jaipur']);
        $this->book->setTo($item->id, 12);
        $this->book->setTo($item->id, 12); // Right already: no line.
        $this->assertSame([[10, 10, 'opening'], [5, 15, 'received'], [-3, 12, 'count']], Movement::query()->orderBy('id')->get()->map(fn ($m) => [$m->quantity, $m->balance, $m->kind])->all());
        $this->assertSame(12000, Movement::query()->first()->unit_cost_minor);
        $this->assertSame([$item->id], $this->book->takeTouched());
        $this->assertSame([], $this->book->takeTouched());
        $this->assertHistoryAddsUp();
        $this->expectException(LogicException::class);
        Movement::query()->first()->update(['quantity' => 99]);
    }

    public function test_skus_stay_unique_and_are_found_without_regard_to_capitals(): void
    {
        $this->item('Mug-1', 1);
        $this->assertSame('mug-1-2', $this->item('mug-1', 1)->sku);
        $this->assertSame('Mug-1', $this->book->bySku($this->workspace->id, ' MUG-1 ')->sku);
        $this->assertNull($this->book->bySku($this->workspace->id, ''));
        $this->assertNull($this->book->bySku($this->workspaceFor($this->owner, 'Other')->id, 'Mug-1'));
    }

    public function test_what_may_be_sold_is_the_same_in_php_and_in_the_database(): void
    {
        foreach ([[10, 0, false, 10], [10, 3, false, 7], [2, 3, false, 0], [-4, 0, false, 0], [5, 0, true, 0]] as $i => [$onHand, $buffer, $archived, $want]) {
            $item = $this->item('A'.$i, $onHand, ['buffer' => $buffer, 'archived_at' => $archived ? now() : null]);
            $this->assertSame($want, $item->available());
            $this->assertSame($want, (int) Item::query()->whereKey($item->id)->selectRaw(Item::AVAILABLE_SQL.' as a')->value('a'));
        }
    }

    public function test_an_order_counts_once_however_often_it_is_read(): void
    {
        $item = $this->item('MUG', 10);
        $channel = $this->channel('amazon');
        $this->listing($channel, 'MUG', $item, 10);
        $order = $this->order('O1', [['sku' => 'MUG', 'quantity' => 2]]);
        $this->assertSame(['new' => true, 'unknown' => []], $this->orders->record($channel, $order));
        $this->assertFalse($this->orders->record($channel, $order)['new']);
        $this->orders->record($channel, ['status' => 'shipped'] + $order);
        $this->assertSame(8, $item->refresh()->on_hand);
        $saved = Order::query()->sole();
        $this->assertSame(['shipped', 100000, true], [$saved->status, $saved->total_minor, $saved->counted]);
        $sale = Movement::query()->where('kind', Movement::SALE)->sole();
        $this->assertSame([-2, 50000, $channel->id, $saved->id], [$sale->quantity, $sale->unit_price_minor, $sale->channel_id, $sale->order_id]);
        $this->assertHistoryAddsUp();
    }

    public function test_cancelled_pieces_come_back_and_changed_quantities_follow(): void
    {
        $item = $this->item('MUG', 10);
        $channel = $this->channel('amazon');
        $this->listing($channel, 'MUG', $item, 10);
        $read = fn (int $quantity, int $cancelled = 0, string $status = 'open', int $lost = 0) => $this->orders->record($channel, $this->order('O1', [['sku' => 'MUG', 'quantity' => $quantity, 'cancelled' => $cancelled, 'lost' => $lost]], $status));
        $read(4);
        $this->assertSame(6, $item->refresh()->on_hand);
        $read(4, 1);
        $this->assertSame(7, $item->refresh()->on_hand);
        $read(5, 1);
        $this->assertSame(6, $item->refresh()->on_hand);
        $read(5, 0, 'cancelled', 2);
        $this->assertSame(8, $item->refresh()->on_hand, 'two of the cancelled pieces were not put back');
        $read(5, 0, 'cancelled');
        $this->assertSame(10, $item->refresh()->on_hand);
        $this->assertSame('cancelled', Order::query()->sole()->status);
        $this->assertHistoryAddsUp();
    }

    public function test_unpaid_orders_take_nothing_and_returns_give_nothing_back(): void
    {
        $item = $this->item('MUG', 10);
        $channel = $this->channel('woocommerce');
        $this->listing($channel, 'MUG', $item, 10);
        $order = $this->order('O1', [['sku' => 'mug', 'quantity' => 3]], 'waiting');
        $this->orders->record($channel, $order);
        $this->assertSame(10, $item->refresh()->on_hand);
        $this->orders->record($channel, ['status' => 'open'] + $order);
        $this->assertSame(7, $item->refresh()->on_hand);
        $this->orders->record($channel, ['status' => 'returned'] + $order);
        $this->assertSame(7, $item->refresh()->on_hand, 'the seller looks at returned pieces first');
        // The same when the first we hear of an order is its return.
        $this->orders->record($channel, $this->order('O2', [['sku' => 'MUG', 'quantity' => 1]], 'returned'));
        $this->assertSame(6, $item->refresh()->on_hand);
    }

    public function test_orders_from_before_the_start_are_kept_but_not_counted(): void
    {
        $item = $this->item('MUG', 10);
        $channel = $this->channel('amazon', ['counting_from' => now()->subHour()]);
        $this->listing($channel, 'MUG', $item, 10);
        $old = $this->order('OLD', [['sku' => 'MUG', 'quantity' => 3]], 'open', '2027-01-04 04:59:59');
        $this->orders->record($channel, $old);
        $this->orders->record($channel, ['status' => 'cancelled'] + $old);
        $this->orders->record($channel, $this->order('NEW', [['sku' => 'MUG', 'quantity' => 1]], 'open', '2027-01-04 05:00:00'));
        $this->assertSame(9, $item->refresh()->on_hand);
        $this->assertSame([false, true], Order::query()->orderBy('id')->pluck('counted')->all());
    }

    public function test_sales_of_a_listing_without_a_product_count_once_it_is_linked(): void
    {
        $channel = $this->channel('amazon');
        $listing = $this->listing($channel, 'MUG-AMZ', null, 5);
        $this->assertSame(['MUG-AMZ'], $this->orders->record($channel, $this->order('O1', [['sku' => 'MUG-AMZ', 'quantity' => 2]]))['unknown']);
        $item = $this->item('MUG', 10);
        $listing->update(['item_id' => $item->id]);
        $this->orders->adopt($channel, $listing);
        $this->orders->adopt($channel, $listing);
        $this->assertSame(8, $item->refresh()->on_hand);
        // A product made from the channel's own number already has the sale in it.
        $other = $this->listing($channel, 'CUP-AMZ', null, 3);
        $this->orders->record($channel, $this->order('O2', [['sku' => 'CUP-AMZ', 'quantity' => 2]], 'open', '2027-01-04 05:00:00'));
        $cup = $this->item('CUP', 3);
        $other->update(['item_id' => $cup->id]);
        $this->orders->adopt($channel, $other, now()->toImmutable());
        $this->assertSame(3, $cup->refresh()->on_hand);
        $this->assertSame(2, OrderLine::query()->where('item_id', $cup->id)->sole()->taken);
        $this->orders->record($channel, $this->order('O2', [['sku' => 'CUP-AMZ', 'quantity' => 2]], 'cancelled', '2027-01-04 05:00:00'));
        $this->assertSame(5, $cup->refresh()->on_hand);
        $this->assertHistoryAddsUp();
    }

    public function test_selling_more_than_there_is_shows_as_oversold(): void
    {
        $item = $this->item('MUG', 1);
        foreach (['amazon', 'flipkart'] as $kind) {
            $channel = $this->channel($kind);
            $this->listing($channel, 'MUG', $item, 1);
            $this->orders->record($channel, $this->order('O-'.$kind, [['sku' => 'MUG', 'quantity' => 1]]));
        }
        $this->assertSame([-1, 0], [$item->refresh()->on_hand, $item->available()]);
        $this->assertSame(['bad', 'Oversold by 1'], $item->level());
    }
}
