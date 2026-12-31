<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Services\Inventory\Days;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\ReorderReport;
use App\Services\Inventory\SalesReport;
use App\Services\Inventory\StockBook;
use App\Services\Inventory\StockFiles;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What sells where, what runs out and when to order again. Reads only, except for the delivery times. */
final class InventoryAnalyticsController extends Controller
{
    private const PER_PAGE = 40;

    /** What each list of the reorder screen holds. */
    private const LISTS = [
        'order' => [ReorderReport::OUT, ReorderReport::NOW, ReorderReport::SOON], 'enough' => [ReorderReport::ENOUGH], 'still' => [ReorderReport::STILL], 'unknown' => [ReorderReport::UNKNOWN],
    ];

    public function __construct(private readonly InventoryAccess $access, private readonly StockBook $book, private readonly ReorderReport $reorder) {}

    public function sales(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        [$f, $currencies] = $this->salesFilters($r, $workspace->id);
        $report = $this->report($workspace->id, $f);

        return view('inventory.analytics', $this->shell($r, $workspace) + [
            'filters' => $f, 'currencies' => $currencies, 'channels' => $this->channelNames($workspace->id), 'products' => $report->products($f['sort']),
            'any' => $this->book->db()->table('inv_orders')->where('workspace_id', $workspace->id)->exists(),
        ] + $report->overview());
    }

    public function salesFile(Request $r): StreamedResponse
    {
        $workspace = $this->access->workspace($r);
        [$f] = $this->salesFilters($r, $workspace->id);
        $report = $this->report($workspace->id, $f);

        return $this->file('sales-'.Str::slug(SalesReport::PERIODS[$f['period']]), ['SKU', 'Product', 'Channel', 'Orders', 'Pieces sold', 'Sales', 'Pieces with a cost', 'Profit of those', 'Sent back', 'Cancelled', 'Currency'], function () use ($report): iterable {
            foreach ($report->lines() as $row) {
                yield [StockFiles::safe((string) $row->sku), StockFiles::safe($row->name ?? 'Not linked to a product'), StockFiles::safe($row->channel), $row->orders, $row->pieces, $row->value / 100, $row->costed, $row->costed > 0 ? $row->profit / 100 : '', $row->back, $row->undone, $report->currency];
            }
        });
    }

    public function reorder(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $f = $this->reorderFilters($r);
        $all = $this->reorder->rows($workspace->id, (int) $f['days']);
        $lists = array_map(static fn (array $states): Collection => $all->whereIn('state', $states)->values(), self::LISTS);
        // Open where there is something to do.
        $show = $f['show'] ?: (collect($lists)->search(static fn (Collection $rows): bool => $rows->isNotEmpty()) ?: 'order');
        $found = $this->search($lists[$show], (string) $f['q']);
        $page = Paginator::resolveCurrentPage();
        $rows = (new LengthAwarePaginator($found->forPage($page, self::PER_PAGE)->values(), $found->count(), self::PER_PAGE, $page, ['path' => $r->url()]))->withQueryString();

        return view('inventory.reorder', $this->shell($r, $workspace) + [
            'filters' => $f, 'show' => $show, 'rows' => $rows, 'counts' => array_map(static fn (Collection $rows): int => $rows->count(), $lists), 'times' => $this->reorder->settings($workspace->id),
            'urgent' => $lists['order']->whereIn('state', [ReorderReport::OUT, ReorderReport::NOW])->count(), 'soon' => $lists['order']->where('state', ReorderReport::SOON)->count(),
            'cost' => self::worth($lists['order'], 'quantity'), 'uncosted' => $lists['order']->whereNotNull('quantity')->whereNull('cost_minor')->count(),
            'stuck' => self::worth($lists['still'], 'on_hand'), 'stuckUncosted' => $lists['still']->whereNull('cost_minor')->count(),
            'last' => $show === 'still' && $rows->isNotEmpty() ? $this->reorder->lastSold($workspace->id, $rows->getCollection()->pluck('id')->all()) : [],
            'archived' => $all->isEmpty() && Item::query()->where('workspace_id', $workspace->id)->exists(),
        ]);
    }

    /** What to order, as a list for a supplier. */
    public function reorderFile(Request $r): StreamedResponse
    {
        $workspace = $this->access->workspace($r);
        $f = $this->reorderFilters($r);
        $rows = $this->search($this->reorder->rows($workspace->id, (int) $f['days'])->whereIn('state', self::LISTS[$f['show'] ?: 'order'])->values(), (string) $f['q']);

        return $this->file('to-order', ['SKU', 'Product', 'State', 'Offered now', 'Sold in '.$f['days'].' days', 'Sold a day', 'Runs out', 'Order by', 'Order this many', 'Days until it arrives', 'Cost of one', 'Cost of the order', 'Currency'], static function () use ($rows): iterable {
            $today = Days::today();
            foreach ($rows as $row) {
                yield [StockFiles::safe($row->sku), StockFiles::safe($row->name), ReorderReport::LABELS[$row->state][1], $row->offered, $row->sold, $row->a_day === null ? '' : round($row->a_day, 2), (string) $row->runs_out?->format('Y-m-d'), (string) $row->order_by?->max($today)->format('Y-m-d'), // a day that has passed means today
                    $row->quantity ?? '', $row->lead, $row->cost_minor === null ? '' : $row->cost_minor / 100, $row->cost_minor === null || $row->quantity === null ? '' : $row->cost_minor * $row->quantity / 100, $row->currency];
            }
        });
    }

    public function times(Request $r): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        $d = $r->validate(['lead_days' => ['required', 'integer', 'min:1', 'max:'.ReorderReport::MAX_DAYS], 'cover_days' => ['required', 'integer', 'min:1', 'max:'.ReorderReport::MAX_DAYS]], [], ['lead_days' => 'days until new stock arrives', 'cover_days' => 'days it should last']);
        $this->reorder->save($workspace->id, (int) $d['lead_days'], (int) $d['cover_days']);

        return redirect()->route('inventory.reorder', ['workspace' => $workspace->id])->with('status', 'Saved. The dates below are worked out with it.');
    }

    // -------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $f */
    private function report(string $workspaceId, array $f): SalesReport
    {
        return new SalesReport($this->book, $workspaceId, $f['period'], $f['channel'] === null ? null : (int) $f['channel'], $f['currency']);
    }

    /** @return array{0: array<string, mixed>, 1: list<string>} */
    private function salesFilters(Request $r, string $workspaceId): array
    {
        $currencies = SalesReport::currencies($this->book, $workspaceId);
        $f = $r->validate(['period' => ['nullable', Rule::in(array_keys(SalesReport::PERIODS))], 'channel' => ['nullable', 'integer'], 'sort' => ['nullable', Rule::in(array_keys(SalesReport::SORTS))], 'currency' => ['nullable', 'string', 'size:3']]);

        return [['period' => $f['period'] ?? '30d', 'channel' => $f['channel'] ?? null, 'sort' => $f['sort'] ?? 'value', 'currency' => in_array($f['currency'] ?? '', $currencies, true) ? $f['currency'] : $currencies[0]], $currencies];
    }

    /** @return array{days: int|string, show: ?string, q: ?string} */
    private function reorderFilters(Request $r): array
    {
        $f = $r->validate(['days' => ['nullable', Rule::in(array_keys(ReorderReport::BASES))], 'show' => ['nullable', Rule::in(array_keys(self::LISTS))], 'q' => ['nullable', 'string', 'max:100']]);

        return ['days' => $f['days'] ?? 30, 'show' => $f['show'] ?? null, 'q' => $f['q'] ?? ''];
    }

    private function search(Collection $rows, string $text): Collection
    {
        $words = preg_split('/\s+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $words === [] ? $rows : $rows->filter(static fn (object $row): bool => Str::containsAll(mb_strtolower($row->name.' '.$row->sku), $words))->values();
    }

    /** What these pieces cost, in words; two currencies stay two amounts. Null when no product has a cost. */
    private static function worth(Collection $rows, string $pieces): ?string
    {
        $costed = $rows->filter(static fn (object $row): bool => $row->cost_minor !== null && $row->{$pieces} !== null);

        return $costed->isEmpty() ? null : $costed->groupBy('currency')->map(static fn (Collection $same, string $currency): string => Money::format((int) $same->sum(static fn (object $row): int => $row->cost_minor * max(0, $row->{$pieces})), $currency))->implode(' + ');
    }

    private function shell(Request $r, object $workspace): array
    {
        return ['workspace' => $workspace, 'workspaces' => $this->access->choices($r->user(), $workspace)];
    }

    /** Disconnected ones too: their sales are still here. */
    private function channelNames(string $workspaceId): array
    {
        return Channel::query()->where('workspace_id', $workspaceId)->orderBy('name')->get()->mapWithKeys(static fn (Channel $c): array => [$c->id => $c->name.($c->removed_at ? ' (disconnected)' : '')])->all();
    }

    /** @param list<string> $head @param callable(): iterable<list<mixed>> $rows */
    private function file(string $name, array $head, callable $rows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($head, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as UTF-8.
            fputcsv($out, $head, ',', '"', '');
            foreach ($rows() as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $name.'-'.Days::today()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
