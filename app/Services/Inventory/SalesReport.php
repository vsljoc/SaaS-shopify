<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Order;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * What sells where, from the order lines of every channel (INVENTORY_PLAN.md, phase 5).
 *
 * A piece is sold when its order is paid for (or paid on delivery), not cancelled and not sent back. Orders from
 * before a connection count too: they never touched the stock, but they were sales.
 * Profit uses the cost saved with the sale, or today's cost of the product when none was saved. Pieces without
 * any cost are left out of the profit, and "costed" says how many are in it.
 * A bundle is sold as itself, and costs what its parts cost together.
 */
final class SalesReport
{
    public const PERIODS = ['7d' => 'Last 7 days', '30d' => 'Last 30 days', '13w' => 'Last 13 weeks', '12m' => 'Last 12 months'];

    public const SORTS = ['value' => 'Most money', 'pieces' => 'Most pieces', 'slow' => 'Fewest pieces', 'profit' => 'Most profit', 'back' => 'Most sent back'];

    private const SUMS = 'coalesce(sum(sold), 0) as pieces, coalesce(sum(sold * price), 0) as value, coalesce(sum(case when cost is null then 0 else sold end), 0) as costed, '
        .'coalesce(sum(case when cost is null then 0 else sold * price end), 0) as costed_value, coalesce(sum(case when cost is null then 0 else sold * (price - cost) end), 0) as profit, '
        .'coalesce(sum(back), 0) as back, coalesce(sum(undone), 0) as undone, count(distinct case when sold > 0 then order_id end) as orders';

    private readonly CarbonImmutable $from;

    private readonly CarbonImmutable $to;

    private readonly CarbonImmutable $beforeFrom;

    private readonly CarbonImmutable $beforeTo;

    public function __construct(private readonly StockBook $book, private readonly string $workspaceId, private readonly string $period, private readonly ?int $channelId, public readonly string $currency)
    {
        $today = Days::today();
        $now = CarbonImmutable::now();
        [$this->from, $before] = match ($period) {
            '7d' => [$today->subDays(6), static fn (CarbonImmutable $t): CarbonImmutable => $t->subDays(7)],
            '13w' => [$today->subDays(90), static fn (CarbonImmutable $t): CarbonImmutable => $t->subDays(91)],
            '12m' => [$today->startOfMonth()->subMonths(11), static fn (CarbonImmutable $t): CarbonImmutable => $t->subYearNoOverflow()],
            default => [$today->subDays(29), static fn (CarbonImmutable $t): CarbonImmutable => $t->subDays(30)],
        };
        $this->to = $now;
        // The same stretch before it, up to the same time of day: an unfinished day is compared with an unfinished day.
        $this->beforeFrom = $before($this->from);
        $this->beforeTo = $before($now->setTimezone(Days::ZONE));
    }

    /** The currencies this inventory sells in, most used first. Money of two currencies is never added up. @return list<string> */
    public static function currencies(StockBook $book, string $workspaceId): array
    {
        return $book->db()->table('inv_orders')->where('workspace_id', $workspaceId)->groupBy('currency')->orderByRaw('count(*) desc')->orderBy('currency')->pluck('currency')->all() ?: ['INR'];
    }

    public function from(): CarbonImmutable
    {
        return $this->from;
    }

    /** @return array{totals: object, before: ?object, sold: Collection<int, object>, days: list<array<string, mixed>>, unlinked: int} */
    public function overview(): array
    {
        $channels = $this->byChannel($this->from, $this->to);
        $before = $this->comparable() ? $this->byChannel($this->beforeFrom, $this->beforeTo) : null;
        $names = Channel::query()->whereIn('id', $channels->keys())->get(['id', 'name', 'kind', 'removed_at'])->keyBy('id');
        $value = (int) $channels->sum('value');
        foreach ($channels as $id => $row) {
            $row->channel = $names[$id];
            $row->share = $value > 0 ? $row->value / $value * 100 : 0.0;
            $row->change = $before === null ? null : self::change($row->value, (int) ($before[$id]->value ?? 0));
        }

        return ['totals' => self::total($channels), 'before' => $before === null ? null : self::total($before),
            'sold' => $channels->sortBy([['value', 'desc'], ['pieces', 'desc']]), 'days' => $this->columns(),
            'unlinked' => (int) $this->sold($this->from, $this->to)->whereNull('item_id')->sum('sold')];
    }

    /** One page of products, with how many pieces each channel sold of them. */
    public function products(string $sort, int $perPage = 25): LengthAwarePaginator
    {
        $page = $this->byProduct($sort)->paginate($perPage)->withQueryString();
        $where = $this->sold($this->from, $this->to)->whereIn('item_id', $page->getCollection()->pluck('item_id'))->groupBy('item_id', 'channel_id')->havingRaw('sum(sold) > 0')
            ->selectRaw('item_id, channel_id, sum(sold) as pieces')->orderByRaw('sum(sold) desc')->orderBy('channel_id')->get()->groupBy('item_id');
        $names = Channel::query()->whereIn('id', $where->flatten(1)->pluck('channel_id')->unique())->pluck('name', 'id');
        $page->setCollection($page->getCollection()->map(function (object $row) use ($where, $names): object {
            $row = self::numbers($row);
            $row->where = ($where[$row->item_id] ?? collect())->map(static fn (object $w): array => ['id' => (int) $w->channel_id, 'name' => $names[$w->channel_id] ?? '', 'pieces' => (int) $w->pieces])->values()->all();

            return $row;
        }));

        return $page;
    }

    /** Every product on every channel, for the file. */
    public function lines(): iterable
    {
        $rows = $this->sold($this->from, $this->to)->leftJoin('inv_items as p', 'p.id', '=', 'r.item_id')->join('inv_channels as c', 'c.id', '=', 'r.channel_id')
            ->groupBy('r.item_id', 'p.sku', 'p.name', 'r.channel_id', 'c.name')->havingRaw('sum(sold) + sum(back) + sum(undone) > 0')
            ->selectRaw('p.sku, p.name, c.name as channel, '.self::SUMS)->orderByRaw('case when p.name is null then 1 else 0 end')->orderBy('p.name')->orderBy('r.item_id')->orderBy('c.name')->orderBy('r.channel_id');
        foreach ($rows->cursor() as $row) {
            yield self::numbers($row);
        }
    }

    /** Percent more or less than before; null when there was nothing before. */
    public static function change(int $now, int $before): ?float
    {
        return $before <= 0 ? null : ($now - $before) / $before * 100;
    }

    // -------------------------------------------------------------------------------------------

    /** One row per order line: pieces sold, sent back and cancelled, the price and the cost of one piece. */
    private function sold(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $db = $this->book->db();
        [$from, $to] = [$from->utc(), $to->utc()];
        $costs = $db->table('inv_movements')->where('workspace_id', $this->workspaceId)->where('kind', 'sale')->whereNotNull('order_id')->whereNotNull('unit_cost_minor')->whereBetween('happened_at', [$from, $to])
            ->groupBy('order_id', 'item_id')->selectRaw('order_id, item_id, max(unit_cost_minor) as cost');
        $bundles = $db->table('inv_line_parts as n')->join('inv_order_lines as nl', 'nl.id', '=', 'n.order_line_id')->join('inv_items as ni', 'ni.id', '=', 'n.item_id')->where('nl.workspace_id', $this->workspaceId)
            ->groupBy('n.order_line_id')->selectRaw('n.order_line_id, case when count(*) = count(case when ni.currency = ? then coalesce(n.unit_cost_minor, ni.cost_minor) end) then sum(n.pieces * coalesce(n.unit_cost_minor, ni.cost_minor)) end as cost', [$this->currency]);
        $lines = $db->table('inv_order_lines as l')->join('inv_orders as o', 'o.id', '=', 'l.order_id')->leftJoin('inv_items as i', 'i.id', '=', 'l.item_id')->leftJoinSub($bundles, 'b', 'b.order_line_id', '=', 'l.id')
            ->leftJoinSub($costs, 'k', fn ($on) => $on->on('k.order_id', '=', 'l.order_id')->on('k.item_id', '=', 'l.item_id'))
            ->where('o.workspace_id', $this->workspaceId)->where('o.currency', $this->currency)->whereBetween('o.ordered_at', [$from, $to])->when($this->channelId, fn ($q) => $q->where('o.channel_id', $this->channelId))
            ->selectRaw('o.id as order_id, o.channel_id, l.item_id, l.unit_price_minor as price, '
                ."case when o.status in ('".Order::OPEN."', '".Order::SHIPPED."') then l.quantity - l.cancelled else 0 end as sold, "
                ."case when o.status = '".Order::RETURNED."' then l.quantity - l.cancelled else 0 end as back, "
                ."case when o.status = '".Order::CANCELLED."' then l.quantity when o.status = '".Order::WAITING."' then 0 else l.cancelled end as undone, "
                .'case when b.order_line_id is not null then b.cost when i.currency = o.currency then coalesce(k.cost, i.cost_minor) end as cost, '.Days::sql($db, 'o.ordered_at').' as day');

        return $db->query()->fromSub($lines, 'r');
    }

    /** @return Collection<int, object> channel id => numbers */
    private function byChannel(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->sold($from, $to)->groupBy('channel_id')->selectRaw('channel_id, '.self::SUMS)->get()->map(self::numbers(...))
            ->filter(static fn (object $r): bool => $r->pieces + $r->back + $r->undone > 0)->keyBy('channel_id');
    }

    private function byProduct(string $sort): Builder
    {
        $rows = $this->sold($this->from, $this->to)->join('inv_items as p', 'p.id', '=', 'r.item_id')->groupBy('r.item_id', 'p.name', 'p.sku', 'p.archived_at', 'p.cost_minor', 'p.currency', 'p.is_bundle')
            ->havingRaw('sum(sold) + sum(back) > 0')->selectRaw('r.item_id, p.name, p.sku, p.archived_at, p.cost_minor, p.currency, p.is_bundle, '.self::SUMS);
        match ($sort) {
            'pieces' => $rows->orderByRaw('sum(sold) desc'),
            'slow' => $rows->orderByRaw('sum(sold) asc'),
            // A product without a cost has no profit to compare, so it comes last.
            'profit' => $rows->orderByRaw('case when sum(case when cost is null then 0 else sold end) = 0 then 1 else 0 end')->orderByRaw('sum(case when cost is null then 0 else sold * (price - cost) end) desc'),
            'back' => $rows->orderByRaw('sum(back) desc'),
            default => null,
        };

        return $rows->orderByRaw('sum(sold * price) desc')->orderBy('p.name')->orderBy('r.item_id');
    }

    /** Whether orders are known from the whole stretch before. Otherwise "twice as much" would only mean "connected later". */
    private function comparable(): bool
    {
        $first = $this->book->db()->table('inv_orders')->where('workspace_id', $this->workspaceId)->when($this->channelId, fn ($q) => $q->where('channel_id', $this->channelId))->min('ordered_at');

        return $first !== null && CarbonImmutable::parse($first, 'UTC')->lessThan($this->beforeFrom->addDay());
    }

    /** The columns of the chart: days, weeks or months. @return list<array{label: string, title: string, value: int, pieces: int}> */
    private function columns(): array
    {
        $days = $this->sold($this->from, $this->to)->groupBy('day')->selectRaw('day, sum(sold) as pieces, sum(sold * price) as value')->get()->keyBy('day');
        $columns = [];
        for ($at = $this->from, $end = Days::today(); $at->lessThanOrEqualTo($end); $at = $next) {
            [$next, $label, $title] = match ($this->period) {
                '12m' => [$at->addMonth(), $at->format('M'), $at->format('F Y')],
                '13w' => [$at->addDays(7), $at->format('j M'), $at->format('j M').' – '.$at->addDays(6)->format('j M Y')],
                '7d' => [$at->addDay(), $at->format('D j'), $at->format('D j M Y')],
                default => [$at->addDay(), $at->format('j M'), $at->format('D j M Y')],
            };
            $column = ['label' => $label, 'title' => $title, 'value' => 0, 'pieces' => 0];
            for ($day = $at; $day->lessThan($next) && $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
                $column['value'] += (int) ($days[$day->format('Y-m-d')]->value ?? 0);
                $column['pieces'] += (int) ($days[$day->format('Y-m-d')]->pieces ?? 0);
            }
            $columns[] = $column;
        }

        return $columns;
    }

    /** @param Collection<int, object> $rows */
    private static function total(Collection $rows): object
    {
        return (object) collect(['pieces', 'value', 'costed', 'costed_value', 'profit', 'back', 'undone', 'orders'])->mapWithKeys(static fn (string $key): array => [$key => (int) $rows->sum($key)])->all();
    }

    /** PostgreSQL gives sums as text. */
    private static function numbers(object $row): object
    {
        foreach (['pieces', 'value', 'costed', 'costed_value', 'profit', 'back', 'undone', 'orders'] as $key) {
            $row->{$key} = (int) $row->{$key};
        }

        return $row;
    }
}
