<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Mail\LowStockMail;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Purchase;
use App\Models\Inventory\Supplier;
use App\Services\Inventory\Bundles;
use App\Services\Inventory\Days;
use App\Services\Inventory\LowStock;
use App\Services\Inventory\OrderBook;
use App\Services\Inventory\Places;
use App\Services\Inventory\Purchases;
use App\Services\Inventory\ReorderReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Orders at suppliers, and the morning email about what runs low. */
final class PurchasesAndAlertsTest extends InventoryTestCase
{
    private Purchases $purchases;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->purchases = app(Purchases::class);
        $this->supplier = Supplier::create(['workspace_id' => $this->workspace->id, 'name' => 'Jaipur Pottery']);
    }

    /** @param array<int, array{0: int, 1: ?int}> $lines product id => pieces, price */
    private function purchase(array $lines, bool $order = true, array $over = []): Purchase
    {
        $p = $this->purchases->save($this->workspace->id, null, $over + ['supplier_id' => $this->supplier->id, 'place_id' => null, 'expected_on' => Days::today()->addDays(5)->format('Y-m-d'), 'note' => null],
            array_map(static fn (array $l): array => ['pieces' => $l[0], 'unit_cost_minor' => $l[1]], $lines), $this->owner->id);
        $order ? $this->purchases->order($p, Days::today()->addDays(5)) : null;

        return $p->refresh();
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

    public function test_an_order_joins_the_stock_when_it_is_booked_in_and_not_before(): void
    {
        $mug = $this->item('MUG', 2, ['cost_minor' => 5000]);
        $cup = $this->item('CUP', 0);
        $p = $this->purchase([$mug->id => [10, 6000], $cup->id => [5, null]], false);
        $this->assertSame(['PO-0001', Purchase::DRAFT, 60000], [$p->number(), $p->status, $p->totalMinor()]);
        $this->refused('purchase', fn () => $this->purchases->receive($p, [$p->lines[0]->id => 1], [], null, false, null, null));
        $this->purchases->order($p, Days::today()->addDays(5));
        $this->assertSame([2, 0], [$mug->refresh()->on_hand, $cup->refresh()->on_hand]);

        [$first, $second] = $p->refresh()->lines->all();
        $this->assertSame(7, $this->purchases->receive($p, [$first->id => 7, $second->id => 0], [$first->id => 0], null, true, 'First box', $this->owner->id));
        $this->assertSame([9, 6000, Purchase::ORDERED], [$mug->refresh()->on_hand, $mug->cost_minor, $p->refresh()->status]);
        $line = Movement::query()->where('purchase_id', $p->id)->sole();
        $this->assertSame([Movement::RECEIVED, 7, 6000, 'First box'], [$line->kind, $line->quantity, $line->unit_cost_minor, $line->note]);
        // Somebody else booked in the same box from an older page.
        $this->assertStringContainsString('a moment ago', $this->refused('arrived.'.$first->id, fn () => $this->purchases->receive($p, [$first->id => 7], [$first->id => 0], null, false, null, null)));
        $this->assertSame(9, $mug->refresh()->on_hand);

        $this->purchases->receive($p, [$first->id => 4, $second->id => 5], [$first->id => 7, $second->id => 0], null, false, null, null);
        $this->assertSame([13, 5, Purchase::DONE], [$mug->refresh()->on_hand, $cup->refresh()->on_hand, $p->refresh()->status]);
        $this->assertSame('All arrived', $p->state()[1]);
        $this->assertHistoryAddsUp();
    }

    public function test_changing_and_ending_an_order(): void
    {
        $mug = $this->item('MUG', 0);
        $cup = $this->item('CUP', 0);
        $p = $this->purchase([$mug->id => [10, null]]);
        $data = ['supplier_id' => $this->supplier->id, 'place_id' => null, 'expected_on' => null, 'note' => null];
        $this->purchases->receive($p, [$p->lines[0]->id => 4], [], null, false, null, null);
        $this->assertStringContainsString('4 already arrived', $this->refused('lines', fn () => $this->purchases->save($this->workspace->id, $p, $data, [$mug->id => ['pieces' => 3, 'unit_cost_minor' => null]])));
        $this->refused('lines', fn () => $this->purchases->save($this->workspace->id, $p, $data, [$cup->id => ['pieces' => 3, 'unit_cost_minor' => null]]));
        $this->purchases->save($this->workspace->id, $p, $data, [$mug->id => ['pieces' => 8, 'unit_cost_minor' => 100], $cup->id => ['pieces' => 1, 'unit_cost_minor' => null]]);
        $this->assertSame([[8, 4], [1, 0]], $p->refresh()->lines->map(fn ($l) => [$l->pieces, $l->received])->all());
        $this->purchases->close($p);
        $this->assertSame([Purchase::DONE, 'Closed, some never came'], [$p->refresh()->status, $p->state()[1]]);

        $none = $this->purchase([$mug->id => [2, null]]);
        $this->purchases->close($none);
        $this->assertSame(Purchase::CANCELLED, $none->refresh()->status);
        $this->refused('purchase', fn () => $this->purchases->discard($none));
        $draft = $this->purchase([$mug->id => [2, null]], false);
        $this->assertSame(3, $draft->seq);
        $this->purchases->discard($draft);
        $this->assertSame(2, Purchase::query()->count());
        $set = app(Bundles::class)->make($this->workspace->id, ['sku' => 'SET', 'name' => 'Set'], [$mug->id => 2]);
        $this->refused('lines', fn () => $this->purchase([$set->id => [1, null]]));
        $this->assertSame(4, $mug->refresh()->on_hand);
    }

    public function test_what_is_on_its_way_is_not_ordered_again(): void
    {
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->subDays(20));
        $mug = $this->item('MUG', 40);
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
        $amazon = $this->channel('amazon', ['counting_from' => now()->subDays(30)]);
        $this->listing($amazon, 'MUG', $mug, 5);
        app(OrderBook::class)->record($amazon, $this->order('O1', [['sku' => 'MUG', 'quantity' => 38]]));
        $plan = fn (): object => app(ReorderReport::class)->rows($this->workspace->id)->firstWhere('sku', 'MUG');
        $needed = $plan()->quantity;
        $this->assertSame(ReorderReport::NOW, $plan()->state);

        $p = $this->purchase([$mug->id => [10, null]]);
        $this->assertSame([ReorderReport::NOW, 10, $needed - 10], [$plan()->state, $plan()->coming, $plan()->quantity]);
        $rest = $this->purchase([$mug->id => [$needed, null]]);
        $this->assertSame(ReorderReport::COMING, $plan()->state);
        $this->assertSame(Days::today()->addDays(5)->format('Y-m-d'), $plan()->arrives->format('Y-m-d'));
        // While the option is off, nobody could see or change those orders, so they do not count.
        $this->switches(['inventory.purchases']);
        $this->assertSame([ReorderReport::NOW, 0], [$plan()->state, $plan()->coming]);
        $this->switches([]);
        app(Purchases::class)->close($p);
        app(Purchases::class)->close($rest);
        $this->assertSame($needed, $plan()->quantity);
    }

    public function test_arrivals_go_to_the_chosen_place(): void
    {
        $mug = $this->item('MUG', 3);
        $store = app(Places::class)->add($this->workspace->id, 'Warehouse', null, 'Shop');
        $p = $this->purchase([$mug->id => [10, null]], true, ['place_id' => $store->id]);
        $this->purchases->receive($p, [$p->lines[0]->id => 10], [], $store->id, false, null, null);
        $this->assertSame([3, 10], array_values($this->book->stockAt($mug->refresh())));
    }

    // ---- The morning email --------------------------------------------------------------------

    public function test_the_email_tells_each_product_once(): void
    {
        Mail::fake();
        $low = app(LowStock::class);
        $mug = $this->item('MUG', 20, ['name' => 'Blue mug']);
        $this->item('CUP', 0);
        $this->assertSame(0, $low->run(), 'Nobody asked for it.');
        $low->save($this->workspace->id, true, [$this->owner->id]);
        $this->assertSame(1, $low->run());
        Mail::assertQueued(LowStockMail::class, fn (LowStockMail $m) => $m->hasTo('asha@example.test') && $m->envelope()->subject === 'Asha Crafts: 1 product sold out' && str_contains($m->render(), 'Sold out'));
        $this->assertSame(0, $low->run(), 'Told already.');

        $this->book->setTo($mug->id, 4);
        $this->assertSame(1, $low->run());
        $second = Mail::queued(LowStockMail::class)->last();
        $this->assertSame([['Blue mug', 4]], array_map(fn ($row) => [$row['name'], $row['left']], $second->rows));
        $this->assertSame([1, 1, 'Asha Crafts: 1 product is running low'], [$second->count, $second->still, $second->envelope()->subject]);
        // Worse, then better, then low again.
        $this->book->setTo($mug->id, 3);
        $this->assertSame(0, $low->run());
        $this->book->setTo($mug->id, 0);
        $this->assertSame(1, $low->run());
        $this->book->setTo($mug->id, 30);
        $this->assertSame(0, $low->run());
        $this->book->setTo($mug->id, 5);
        $this->assertSame(1, $low->run());
        Mail::assertQueuedCount(4);
    }

    public function test_who_gets_it_and_when_not(): void
    {
        Mail::fake();
        $low = app(LowStock::class);
        $helper = $this->user('Ravi', 'ravi@example.test');
        $this->member($helper, $this->workspace->id, 'admin');
        $editor = $this->user('Mira', 'mira@example.test');
        $this->member($editor, $this->workspace->id, 'editor');
        $this->assertSame(['Asha', 'Ravi'], $low->people($this->workspace->id)->pluck('name')->all());
        $this->item('CUP', 0);
        // People who left, or never confirmed their address, get nothing.
        $low->save($this->workspace->id, true, [$this->owner->id, $helper->id, $editor->id, 999]);
        $this->owner->forceFill(['email_verified_at' => null])->save();
        $this->switches(['inventory.alerts']);
        $this->assertSame(0, app(LowStock::class)->run());
        $this->switches([]);
        $this->assertSame(1, app(LowStock::class)->run());
        Mail::assertQueued(LowStockMail::class, 1);
        Mail::assertQueued(LowStockMail::class, fn (LowStockMail $m) => $m->hasTo('ravi@example.test'));
        // The delivery times of the reorder screen stay what they were.
        $this->assertSame(['lead_days' => ReorderReport::LEAD, 'cover_days' => ReorderReport::COVER], app(ReorderReport::class)->settings($this->workspace->id));
        $low->save($this->workspace->id, false, []);
        $this->assertSame(['on' => false, 'to' => []], $low->settings($this->workspace->id));
    }

    public function test_a_bundle_runs_low_with_its_parts(): void
    {
        Mail::fake();
        $mug = $this->item('MUG', 40, ['low_at' => 2]);
        app(Bundles::class)->make($this->workspace->id, ['sku' => 'SIX', 'name' => 'Six mugs'], [$mug->id => 6]);
        app(LowStock::class)->save($this->workspace->id, true, [$this->owner->id]);
        $this->assertSame(0, app(LowStock::class)->run());
        $this->book->setTo($mug->id, 20);
        $this->assertSame(1, app(LowStock::class)->run());
        $this->assertSame([['Six mugs', 3]], array_map(fn ($row) => [$row['name'], $row['left']], Mail::queued(LowStockMail::class)->last()->rows));
    }
}
