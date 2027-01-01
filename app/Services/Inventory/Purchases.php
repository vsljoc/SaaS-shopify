<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Item;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Purchase;
use App\Models\Inventory\PurchaseLine;
use App\Models\Inventory\Supplier;
use App\Services\Billing\PlanLimits;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Orders at suppliers: write one down, mark it as ordered, book in what arrives. Only booking in changes the stock,
 * and it can happen in parts. A piece that never comes is closed with the order, not booked.
 */
final class Purchases
{
    public const MOST_LINES = 200;

    public const MOST_PIECES = 1000000;

    public const LIMIT = 'inventory.purchases';

    public function __construct(private readonly StockBook $book, private readonly PlanLimits $limits) {}

    /**
     * Writes a new order or changes an open one.
     *
     * @param  array{supplier_id: int, place_id: ?int, expected_on: ?string, note: ?string}  $data
     * @param  array<int, array{pieces: int, unit_cost_minor: ?int}>  $lines  product id => what is ordered
     */
    public function save(string $workspaceId, ?Purchase $purchase, array $data, array $lines, ?int $userId = null): Purchase
    {
        // An open order can still be changed and booked in when the plan has ended.
        $purchase === null ? $this->limits->need($workspaceId, self::LIMIT, 'lines') : null;
        for ($try = 1; ; $try++) {
            try {
                return $this->book->db()->transaction(fn (): Purchase => $this->write($workspaceId, $purchase, $data, $lines, $userId));
            } catch (UniqueConstraintViolationException $e) {
                // Two orders written at the same moment wanted the same number.
                if ($purchase !== null || $try === 3) {
                    throw $e;
                }
            }
        }
    }

    /** It was sent to the supplier: from now on its pieces count as on their way. */
    public function order(Purchase $purchase, CarbonImmutable $expected): void
    {
        $this->locked($purchase, [Purchase::DRAFT], static fn (Purchase $p) => $p->update(['status' => Purchase::ORDERED, 'ordered_on' => Days::today()->format('Y-m-d'), 'expected_on' => $expected->format('Y-m-d')]));
    }

    /**
     * Puts what arrived into the stock.
     *
     * @param  array<int, int>  $arrived  line id => pieces
     * @param  array<int, int>  $known  line id => pieces booked in when the person looked at the order
     * @param  bool  $costs  the price paid becomes the cost of the product
     * @return int pieces booked in
     */
    public function receive(Purchase $purchase, array $arrived, array $known, ?int $placeId, bool $costs, ?string $note, ?int $userId): int
    {
        return $this->locked($purchase, [Purchase::ORDERED], function (Purchase $p) use ($arrived, $known, $placeId, $costs, $note, $userId): int {
            $total = 0;
            foreach ($p->lines()->with('item')->get()->sortBy('item_id') as $line) {
                $pieces = $arrived[$line->id] ?? 0;
                if ($pieces < 1) {
                    continue;
                }
                if (($known[$line->id] ?? $line->received) !== $line->received) {
                    throw ValidationException::withMessages(['arrived.'.$line->id => 'Somebody booked in pieces of '.$line->item->name.' a moment ago. Open the order again and look at the numbers first.']);
                }
                if ($costs && $line->unit_cost_minor !== null && $line->item->currency === $p->currency) {
                    $line->item->update(['cost_minor' => $line->unit_cost_minor]);
                }
                $this->book->move($line->item_id, Movement::RECEIVED, $pieces, [
                    'user_id' => $userId, 'note' => $note ?: null, 'place_id' => $placeId, 'purchase_id' => $p->id, 'unit_cost_minor' => $line->unit_cost_minor,
                ]);
                $line->update(['received' => $line->received + $pieces]);
                $total += $pieces;
            }
            if ($total === 0) {
                throw ValidationException::withMessages(['arrived' => 'Write how many pieces arrived.']);
            }
            $this->finish($p);

            return $total;
        });
    }

    /** The rest will not come. What arrived stays booked in. */
    public function close(Purchase $purchase): void
    {
        $this->locked($purchase, [Purchase::ORDERED], static function (Purchase $p): void {
            $some = $p->lines()->where('received', '>', 0)->exists();
            $p->update(['status' => $some ? Purchase::DONE : Purchase::CANCELLED, 'closed_at' => now()]);
        });
    }

    /** Only what was never sent to anybody disappears. */
    public function discard(Purchase $purchase): void
    {
        $this->locked($purchase, [Purchase::DRAFT], static fn (Purchase $p) => $p->delete());
    }

    // -------------------------------------------------------------------------------------------

    private function write(string $workspaceId, ?Purchase $purchase, array $data, array $lines, ?int $userId): Purchase
    {
        $items = Item::query()->where('workspace_id', $workspaceId)->where('is_bundle', false)->whereKey(array_keys($lines))->get()->keyBy('id');
        if ($lines === [] || $items->count() !== count($lines)) {
            throw ValidationException::withMessages(['lines' => 'Choose products that have stock of their own.']);
        }
        if ($items->pluck('currency')->unique()->count() > 1) {
            throw ValidationException::withMessages(['lines' => 'These products are counted in different currencies. Write one order for each currency.']);
        }
        Supplier::query()->where('workspace_id', $workspaceId)->findOrFail($data['supplier_id']);
        if ($purchase === null) {
            $purchase = Purchase::create($data + ['workspace_id' => $workspaceId, 'created_by' => $userId, 'currency' => $items->first()->currency,
                'seq' => 1 + (int) Purchase::query()->where('workspace_id', $workspaceId)->max('seq')]);
        } else {
            $purchase = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            abort_unless($purchase->isOpen(), 422, 'This order is finished.');
            $purchase->update($data + ['currency' => $items->first()->currency]);
        }
        $known = $purchase->lines()->with('item')->get()->keyBy('item_id');
        foreach ($known as $itemId => $line) {
            if ($line->received > ($lines[$itemId]['pieces'] ?? 0)) {
                throw ValidationException::withMessages(['lines' => $line->item->name.': '.number_format($line->received).' already arrived, so it cannot be ordered less than that.']);
            }
            isset($lines[$itemId]) ? null : $line->delete();
        }
        foreach ($lines as $itemId => $line) {
            ($known[$itemId] ?? new PurchaseLine(['purchase_id' => $purchase->id, 'item_id' => $itemId]))->fill($line)->save();
        }
        $purchase->unsetRelation('lines');
        $this->finish($purchase);

        return $purchase;
    }

    /** Everything is here: nothing to wait for any more. */
    private function finish(Purchase $purchase): void
    {
        if ($purchase->status === Purchase::ORDERED && ! $purchase->lines()->whereColumn('received', '<', 'pieces')->exists()) {
            $purchase->update(['status' => Purchase::DONE, 'closed_at' => now()]);
        }
    }

    /** @param list<string> $in */
    private function locked(Purchase $purchase, array $in, callable $work): mixed
    {
        return $this->book->db()->transaction(function () use ($purchase, $in, $work): mixed {
            $fresh = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if (! in_array($fresh->status, $in, true)) {
                throw ValidationException::withMessages(['purchase' => $fresh->number().' was changed a moment ago. Look at it again.']);
            }

            return $work($fresh);
        });
    }
}
