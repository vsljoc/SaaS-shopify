<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Item;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * What runs out, and when to order it again (INVENTORY_PLAN.md, phase 5).
 *
 *   sold a day  = pieces sold in the last 30 (or 90) days ÷ the days the product could be bought
 *   lasts       = pieces offered ÷ sold a day
 *   order by    = the day it runs out − the days new stock takes to arrive
 *   order       = enough for the days it should last, less what is still there when it arrives
 *
 * Days without stock are left out, or a product that was sold out for weeks would look like a slow one. With less
 * than a week to go by there is no estimate at all: a guess that looks like a number is worse than none.
 */
final class ReorderReport
{
    public const BASES = [30 => 'the last 30 days', 90 => 'the last 90 days'];

    public const LEAD = 7;

    public const COVER = 30;

    public const MAX_DAYS = 365;

    /** Stock for longer than this is only called "more than a year". */
    private const FAR = 3650;

    /** Shorter than this says nothing yet. It is also the least a rate is divided by, so one good day is no trend. */
    public const ENOUGH_DAYS = 7;

    /** Order by a day within this many days: worth planning now. */
    public const SOON_DAYS = 7;

    public const OUT = 'out';
    public const NOW = 'now';
    public const SOON = 'soon';
    public const ENOUGH = 'enough';
    /** In stock, but nobody bought one. */
    public const STILL = 'still';
    public const UNKNOWN = 'unknown';

    public const LABELS = [self::OUT => ['bad', 'Sold out'], self::NOW => ['bad', 'Order now'], self::SOON => ['warn', 'Order soon'], self::ENOUGH => ['ok', 'Enough'], self::STILL => ['', 'Not selling'], self::UNKNOWN => ['', 'Too early to say']];

    public function __construct(private readonly StockBook $book) {}

    /** @return array{lead_days: int, cover_days: int} */
    public function settings(string $workspaceId): array
    {
        $row = $this->book->db()->table('inv_settings')->where('workspace_id', $workspaceId)->first(['lead_days', 'cover_days']);

        return ['lead_days' => (int) ($row->lead_days ?? self::LEAD), 'cover_days' => (int) ($row->cover_days ?? self::COVER)];
    }

    public function save(string $workspaceId, int $leadDays, int $coverDays): void
    {
        $this->book->db()->table('inv_settings')->upsert([['workspace_id' => $workspaceId, 'lead_days' => $leadDays, 'cover_days' => $coverDays, 'created_at' => now(), 'updated_at' => now()]], ['workspace_id'], ['lead_days', 'cover_days', 'updated_at']);
    }

    /**
     * Every product that is not archived, most urgent first.
     *
     * @return Collection<int, object{id: int, name: string, sku: string, on_hand: int, offered: int, cost_minor: ?int, currency: string, sold: int, a_day: ?float, lasts: ?int, runs_out: ?CarbonImmutable,
     *     order_by: ?CarbonImmutable, lead: int, quantity: ?int, state: string, why: string}>
     */
    public function rows(string $workspaceId, int $days = 30, ?int $itemId = null): Collection
    {
        $items = Item::query()->where('workspace_id', $workspaceId)->whereNull('archived_at')->when($itemId, fn ($q) => $q->whereKey($itemId))->toBase()
            ->get(['id', 'name', 'sku', 'on_hand', 'buffer', 'cost_minor', 'currency', 'lead_days', 'created_at']);

        return $this->work($workspaceId, $items, $days)->sortBy([['rank', 'asc'], ['sold', 'desc'], ['name', 'asc'], ['id', 'asc']])->values();
    }

    /** How many products run out before new stock could arrive, if it is not ordered now. Sold-out ones have their own alert. */
    public function due(string $workspaceId, int $days = 30): int
    {
        $items = Item::query()->where('workspace_id', $workspaceId)->whereNull('archived_at')->whereRaw(Item::AVAILABLE_SQL.' > 0')->whereIn('inv_items.id', $this->sales($workspaceId, $days)->whereNotNull('l.item_id')->select('l.item_id'))->toBase()
            ->get(['id', 'name', 'sku', 'on_hand', 'buffer', 'cost_minor', 'currency', 'lead_days', 'created_at']);

        return $items->isEmpty() ? 0 : $this->work($workspaceId, $items, $days)->where('state', self::NOW)->count();
    }

    /** The last sale of these products in the last two years. @param list<int> $itemIds @return array<int, CarbonImmutable> */
    public function lastSold(string $workspaceId, array $itemIds): array
    {
        return $this->sales($workspaceId, 730)->whereIn('l.item_id', $itemIds)->groupBy('l.item_id')->selectRaw('l.item_id, max(o.ordered_at) as at')->pluck('at', 'item_id')
            ->map(static fn (string $at): CarbonImmutable => CarbonImmutable::parse($at, 'UTC')->setTimezone(Days::ZONE))->all();
    }

    // -------------------------------------------------------------------------------------------

    private function work(string $workspaceId, Collection $items, int $days): Collection
    {
        if ($items->isEmpty()) {
            return $items;
        }
        $today = Days::today();
        $start = $today->subDays($days - 1);
        ['lead_days' => $lead, 'cover_days' => $cover] = $this->settings($workspaceId);
        $sold = $this->sales($workspaceId, $days)->whereNotNull('l.item_id')->groupBy('l.item_id')->selectRaw('l.item_id, sum(l.quantity - l.cancelled) as pieces')->pluck('pieces', 'item_id');
        // Added here a short while ago, but maybe sold for months before that: then its first sale is its beginning.
        $first = $this->sales($workspaceId, 730)->whereIn('l.item_id', $items->filter(static fn (object $i): bool => isset($sold[$i->id]) && CarbonImmutable::parse($i->created_at, 'UTC')->greaterThan($start))->pluck('id'))
            ->groupBy('l.item_id')->selectRaw('l.item_id, min(o.ordered_at) as first_at')->pluck('first_at', 'item_id');
        $gaps = $this->gaps($workspaceId, $start, $items->pluck('buffer', 'id')->all());

        return $items->map(function (object $i) use ($today, $start, $lead, $cover, $sold, $first, $gaps): object {
            $pieces = (int) ($sold[$i->id] ?? 0);
            $known = CarbonImmutable::parse($i->created_at, 'UTC')->min(CarbonImmutable::parse($first[$i->id] ?? $i->created_at, 'UTC'))->setTimezone(Days::ZONE)->startOfDay()->max($start);
            $age = (int) $known->diffInDays($today) + 1;
            $stocked = $this->stocked($i, $known, $today, $gaps[$i->id] ?? null);
            $left = (int) $i->on_hand - (int) $i->buffer;
            $leadDays = (int) ($i->lead_days ?? $lead);
            $row = (object) ['id' => (int) $i->id, 'name' => $i->name, 'sku' => $i->sku, 'on_hand' => (int) $i->on_hand, 'offered' => max(0, $left), 'cost_minor' => $i->cost_minor === null ? null : (int) $i->cost_minor, 'currency' => $i->currency,
                'sold' => $pieces, 'a_day' => null, 'lasts' => null, 'runs_out' => null, 'order_by' => null, 'lead' => $leadDays, 'quantity' => null, 'why' => '', 'state' => self::UNKNOWN];

            if ($pieces === 0) {
                [$row->state, $row->why] = match (true) {
                    $left <= 0 => [self::UNKNOWN, 'Nothing to sell and no sale in this time'],
                    $stocked < self::ENOUGH_DAYS => [self::UNKNOWN, 'In stock for '.self::count($stocked).' only'],
                    default => [self::STILL, 'No sale in '.self::count($stocked).' in stock'],
                };
            } elseif ($age < self::ENOUGH_DAYS) {
                [$row->state, $row->why] = [$left <= 0 ? self::OUT : self::UNKNOWN, 'Sold '.number_format($pieces).' in '.self::count($age).', too early for an estimate'];
            } else {
                $row->a_day = (float) ($pieces / max(self::ENOUGH_DAYS, $stocked));
                $row->lasts = $left <= 0 ? 0 : (int) min(self::FAR, floor($left / $row->a_day + 1e-9));
                $row->runs_out = $today->addDays($row->lasts);
                $row->order_by = $row->runs_out->subDays($leadDays);
                $row->state = match (true) {
                    $left <= 0 => self::OUT,
                    $row->order_by->lessThanOrEqualTo($today) => self::NOW,
                    $row->order_by->lessThanOrEqualTo($today->addDays(self::SOON_DAYS)) => self::SOON,
                    default => self::ENOUGH,
                };
                if ($row->state !== self::ENOUGH) {
                    // Pieces sold twice ($left below zero) are owed on top.
                    $row->quantity = max(1, (int) ceil($row->a_day * $cover - max(0.0, $left - $row->a_day * $leadDays) + max(0, -$left) - 1e-9));
                }
                $row->why = $stocked < $age ? 'Counted over '.self::count($stocked).' with stock' : '';
            }
            $row->rank = match ($row->state) {
                self::OUT => $row->a_day === null ? -99999 : -100000,
                self::NOW, self::SOON, self::ENOUGH => (int) $today->diffInDays($row->order_by),
                self::STILL => 100000,
                default => 200000,
            };

            return $row;
        });
    }

    /** Lines of paid orders that were neither cancelled nor sent back. */
    private function sales(string $workspaceId, int $days): Builder
    {
        return $this->book->db()->table('inv_order_lines as l')->join('inv_orders as o', 'o.id', '=', 'l.order_id')->where('o.workspace_id', $workspaceId)->whereIn('o.status', [Order::OPEN, Order::SHIPPED])
            ->whereColumn('l.cancelled', '<', 'l.quantity')->whereBetween('o.ordered_at', [Days::today()->subDays($days - 1)->utc(), CarbonImmutable::now()->utc()]);
    }

    /**
     * The stock at the end of each day something changed, for products that had none at some point.
     *
     * @param  array<int, int>  $buffers  product id => pieces kept back
     * @return array<int, list<array{day: string, before: int, before_known: bool, top: int, after: int}>>
     */
    private function gaps(string $workspaceId, CarbonImmutable $start, array $buffers): array
    {
        $db = $this->book->db();
        $moves = fn (): Builder => $db->table('inv_movements as m')->where('m.workspace_id', $workspaceId)->where('m.created_at', '>=', $start->utc())
            ->when(count($buffers) === 1, fn ($q) => $q->where('m.item_id', array_key_first($buffers)));
        // Only products that were at or below their buffer before or after one of these changes.
        $low = $moves()->join('inv_items as i', 'i.id', '=', 'm.item_id')->whereRaw('(m.balance <= i.buffer or m.balance - m.quantity <= i.buffer)')->distinct()->select('m.item_id');
        $days = $moves()->whereIn('m.item_id', $low)->selectRaw('m.item_id, '.Days::sql($db, 'm.created_at').' as day, max(m.balance) as top, min(m.id) as first_id, max(m.id) as last_id')->groupBy('m.item_id', 'day');
        $rows = $db->query()->fromSub($days, 'd')->join('inv_movements as f', 'f.id', '=', 'd.first_id')->join('inv_movements as l', 'l.id', '=', 'd.last_id')->orderBy('d.item_id')->orderBy('d.day')
            ->selectRaw('d.item_id, d.day, d.top, f.balance - f.quantity as before_first, f.kind, l.balance as after_last')->get();
        $gaps = [];
        foreach ($rows as $r) {
            // Before the first line of its history nobody knows what there was.
            $gaps[(int) $r->item_id][] = ['day' => $r->day, 'before' => (int) $r->before_first, 'before_known' => $r->kind !== Movement::OPENING, 'top' => (int) $r->top, 'after' => (int) $r->after_last];
        }

        return $gaps;
    }

    /** On how many days from $from to today a buyer could have bought it. @param ?list<array{day: string, before: int, before_known: bool, top: int, after: int}> $changes */
    private function stocked(object $item, CarbonImmutable $from, CarbonImmutable $today, ?array $changes): int
    {
        $all = (int) $from->diffInDays($today) + 1;
        $buffer = (int) $item->buffer;
        if ($changes === null) {
            return (int) $item->on_hand > $buffer ? $all : 0;
        }
        $has = ! $changes[0]['before_known'] || $changes[0]['before'] > $buffer;
        $byDay = array_column($changes, null, 'day');
        // Changes before $from cannot exist: $from is the day it was added, or the start of the time looked at.
        $days = 0;
        for ($day = $from; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $change = $byDay[$day->format('Y-m-d')] ?? null;
            $days += $has || ($change !== null && $change['top'] > $buffer) ? 1 : 0;
            $has = $change === null ? $has : $change['after'] > $buffer;
        }

        return $days;
    }

    private static function count(int $days): string
    {
        return $days === 1 ? '1 day' : $days.' days';
    }
}
