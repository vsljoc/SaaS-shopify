<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\ReorderReport;
use App\Services\Inventory\StockBook;
use App\Services\Inventory\StockFiles;
use App\Services\ToolSwitches;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The shared stock: products, their numbers, orders of every channel and the history. */
final class InventoryController extends Controller
{
    public const MAX = 1000000;

    public function __construct(private readonly InventoryAccess $access, private readonly StockBook $book, private readonly ChannelSync $sync) {}

    public function index(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $f = $r->validate(['q' => ['nullable', 'string', 'max:100'], 'show' => ['nullable', Rule::in(['low', 'out', 'oversold', 'unsold', 'archived'])]]) + ['q' => '', 'show' => ''];
        $all = Item::query()->where('inv_items.workspace_id', $workspace->id);
        $active = (clone $all)->whereNull('archived_at');
        $low = Item::AVAILABLE_SQL;
        $show = [
            'low' => fn (Builder $q) => $q->whereRaw($low.' > 0 and '.$low.' <= inv_items.low_at'),
            'out' => fn (Builder $q) => $q->whereRaw($low.' = 0'),
            'oversold' => fn (Builder $q) => $q->where('on_hand', '<', 0),
            'unsold' => fn (Builder $q) => $q->whereDoesntHave('listings', fn ($l) => $l->live()),
        ];
        $items = ($f['show'] === 'archived' ? (clone $all)->whereNotNull('archived_at') : (clone $active)->when($f['show'], fn ($q) => $show[$f['show']]($q)))
            ->when($f['q'], fn ($q) => $q->search($f['q']))
            ->with(['listings' => fn ($q) => $q->live()->with('channel:id,name,kind')])->orderBy('name')->orderBy('id')->paginate(40)->withQueryString();

        return view('inventory.stock', $this->shell($r, $workspace) + [
            'items' => $items, 'filters' => $f,
            'counts' => ['all' => (clone $active)->count()] + array_map(fn ($only) => $only(clone $active)->count(), $show) + ['archived' => (clone $all)->whereNotNull('archived_at')->count()],
            'channels' => Channel::query()->connected()->where('workspace_id', $workspace->id)->count(),
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        $d = $r->validate($this->rules($workspace->id) + ['on_hand' => ['required', 'integer', 'min:0', 'max:'.self::MAX]], [], $this->names());
        $item = $this->book->create($workspace->id, $this->fields($d), (int) $d['on_hand'], ['user_id' => $r->user()->id]);

        return redirect()->route('inventory.items.show', $item->id)->with('status', $item->name.' added.');
    }

    public function show(Request $r, Item $item, ReorderReport $report, ToolSwitches $tools): View
    {
        $workspace = $this->access->managed($r->user(), $item->workspace_id);

        return view('inventory.item', $this->shell($r, $workspace) + [
            'item' => $item,
            'plan' => $tools->on('inventory.analytics') ? $report->rows($workspace->id, 30, $item->id)->first() : null,
            'listings' => $item->listings()->live()->with('channel')->orderBy('channel_id')->orderBy('id')->get(),
            'movements' => $item->movements()->with(['channel:id,name,kind', 'user:id,name', 'order:id,number'])->orderByDesc('id')->paginate(25),
        ]);
    }

    public function update(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        $d = $r->validate($this->rules($item->workspace_id, $item->id), [], $this->names());
        $item->update($this->fields($d));
        $this->book->touch($item->id); // The buffer may have changed.
        $this->sync->announce();

        return back()->with('status', 'Product saved.');
    }

    /** Only the cost price, from the lists where it is missing. */
    public function cost(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        $d = $r->validate(['cost' => ['required', 'numeric', 'min:0', 'max:100000000']], [], ['cost' => 'cost price']);
        $item->update(['cost_minor' => (int) round((float) $d['cost'] * 100)]);

        return back()->with('status', 'Cost of '.$item->name.' saved. Its profit is counted now, for older sales too.');
    }

    /** New stock, returns, damage, or a new count. */
    public function move(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        $d = $r->validate([
            'reason' => ['required', Rule::in([...array_keys(Movement::BY_HAND), Movement::COUNT])],
            'pieces' => ['required', 'integer', $r->input('reason') === Movement::COUNT ? 'min:0' : 'min:1', 'max:'.self::MAX],
            'was' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:300'],
        ], [], $this->names());
        $details = ['user_id' => $r->user()->id, 'note' => $d['note'] ?? null];
        if ($d['reason'] === Movement::COUNT) {
            // The change is applied to the stock of this moment, so a sale made while the page was open still counts.
            $by = (int) $d['pieces'] - (int) ($d['was'] ?? $item->on_hand);
            $item = $by === 0 ? $item->refresh() : $this->book->move($item->id, Movement::COUNT, $by, $details);
        } else {
            $item = $this->book->move($item->id, $d['reason'], Movement::BY_HAND[$d['reason']] * (int) $d['pieces'], $details);
        }
        $this->sync->announce();

        return back()->with('status', $item->name.': '.number_format($item->on_hand).' in stock. Your channels follow in a moment.');
    }

    /** Archived products offer nothing anywhere; their history stays. */
    public function archive(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        $archive = $item->archived_at === null;
        $item->update(['archived_at' => $archive ? now() : null]);
        $this->book->touch($item->id);
        $this->sync->announce();

        return back()->with('status', $archive ? 'Product archived. Its channels show it as sold out.' : 'Product is back in your stock.');
    }

    public function orders(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $f = $r->validate(['channel' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100']]) + ['channel' => null, 'q' => ''];
        $orders = Order::query()->where('workspace_id', $workspace->id)->when($f['channel'], fn ($q) => $q->where('channel_id', $f['channel']))
            ->when($f['q'], fn ($q) => $q->whereRaw("lower(number) like ? escape '\\'", ['%'.addcslashes(mb_strtolower($f['q']), '\\%_').'%']))
            ->with(['channel', 'lines.item:id,name'])->orderByDesc('ordered_at')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('inventory.orders', $this->shell($r, $workspace) + ['orders' => $orders, 'filters' => $f, 'channels' => $this->channelNames($workspace->id)]);
    }

    public function history(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $f = $this->historyFilters($r);

        return view('inventory.history', $this->shell($r, $workspace) + [
            'movements' => $this->movements($workspace->id, $f)->with(['item:id,name,sku', 'channel:id,name,kind', 'user:id,name', 'order:id,number'])->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => $f, 'channels' => $this->channelNames($workspace->id),
        ]);
    }

    public function export(Request $r): StreamedResponse
    {
        $workspace = $this->access->workspace($r);
        $f = $this->historyFilters($r);

        return response()->streamDownload(function () use ($workspace, $f): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as UTF-8.
            fputcsv($out, ['Recorded (UTC)', 'Happened (UTC)', 'SKU', 'Product', 'What', 'Pieces', 'Stock after', 'Channel', 'Order', 'Price', 'Cost', 'Currency', 'By', 'Note'], ',', '"', '');
            foreach ($this->movements($workspace->id, $f)->with(['item:id,name,sku', 'channel:id,name,kind', 'user:id,name', 'order:id,number'])->lazyByIdDesc(500) as $m) {
                fputcsv($out, [
                    $m->created_at->format('Y-m-d H:i:s'), $m->happened_at->format('Y-m-d H:i:s'), StockFiles::safe($m->item->sku), StockFiles::safe($m->item->name), $m->label(), $m->quantity, $m->balance,
                    StockFiles::safe((string) $m->channel?->name), StockFiles::safe((string) $m->order?->number), $m->unit_price_minor === null ? '' : $m->unit_price_minor / 100,
                    $m->unit_cost_minor === null ? '' : $m->unit_cost_minor / 100, $m->currency, StockFiles::safe((string) $m->user?->name), StockFiles::safe((string) $m->note),
                ], ',', '"', '');
            }
            fclose($out);
        }, 'stock-history-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    // -------------------------------------------------------------------------------------------

    private function shell(Request $r, object $workspace): array
    {
        return ['workspace' => $workspace, 'workspaces' => $this->access->choices($r->user(), $workspace)];
    }

    private function historyFilters(Request $r): array
    {
        return $r->validate(['channel' => ['nullable', 'integer'], 'kind' => ['nullable', Rule::in(array_keys(Movement::LABELS))]]) + ['channel' => null, 'kind' => ''];
    }

    private function movements(string $workspaceId, array $f): Builder
    {
        return Movement::query()->where('workspace_id', $workspaceId)->when($f['channel'], fn ($q) => $q->where('channel_id', $f['channel']))->when($f['kind'], fn ($q) => $q->where('kind', $f['kind']));
    }

    /** Disconnected ones too: their sales are still here. */
    private function channelNames(string $workspaceId): array
    {
        return Channel::query()->where('workspace_id', $workspaceId)->orderBy('name')->get()->mapWithKeys(fn (Channel $c) => [$c->id => $c->name.($c->removed_at ? ' (disconnected)' : '')])->all();
    }

    private function rules(string $workspaceId, ?int $ignore = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // "abc-1" and "ABC-1" are the same SKU for marketplaces.
            'sku' => ['required', 'string', 'max:100', function (string $field, mixed $value, \Closure $fail) use ($workspaceId, $ignore): void {
                $other = $this->book->bySku($workspaceId, (string) $value);
                if ($other && $other->id !== $ignore) {
                    $fail($other->name.' already has this SKU'.($other->archived_at ? ' (it is archived)' : '').'.');
                }
            }],
            'buffer' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX], 'low_at' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX],
            'lead_days' => ['nullable', 'integer', 'min:1', 'max:'.ReorderReport::MAX_DAYS],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:100000000'], 'price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ];
    }

    private function fields(array $d): array
    {
        $minor = static fn ($v): ?int => $v === null || $v === '' ? null : (int) round((float) $v * 100);

        return ['name' => trim($d['name']), 'sku' => trim($d['sku']), 'buffer' => (int) ($d['buffer'] ?? 0), 'low_at' => (int) ($d['low_at'] ?? 5), 'cost_minor' => $minor($d['cost'] ?? null), 'price_minor' => $minor($d['price'] ?? null)]
            // The field is only there while the reorder screen is on.
            + (array_key_exists('lead_days', $d) ? ['lead_days' => $d['lead_days'] === null ? null : (int) $d['lead_days']] : []);
    }

    private function names(): array
    {
        return ['sku' => 'SKU', 'on_hand' => 'pieces in stock', 'pieces' => 'number of pieces', 'low_at' => 'low stock number', 'buffer' => 'pieces kept back', 'lead_days' => 'days until new stock arrives'];
    }
}
