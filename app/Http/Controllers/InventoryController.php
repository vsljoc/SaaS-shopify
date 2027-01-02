<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use App\Models\Inventory\Place;
use App\Models\Inventory\PriceChange;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\LowStock;
use App\Services\Inventory\Places;
use App\Services\Inventory\PriceBook;
use App\Services\Inventory\ReorderReport;
use App\Services\Inventory\SheetDownload;
use App\Services\Inventory\StockBook;
use App\Services\ToolSwitches;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The shared stock: products, their numbers, orders of every channel and the history. */
final class InventoryController extends Controller
{
    public const MAX = 1000000;

    /** What a line of the history tells. */
    private const TOLD = ['channel:id,name,kind', 'user:id,name', 'order:id,number', 'place:id,name', 'toPlace:id,name', 'purchase:id,seq'];

    public function __construct(private readonly InventoryAccess $access, private readonly StockBook $book, private readonly ChannelSync $sync, private readonly Places $places, private readonly PriceBook $prices) {}

    public function index(Request $r, LowStock $alerts): View
    {
        $workspace = $this->access->workspace($r);
        $f = $r->validate(['q' => ['nullable', 'string', 'max:100'], 'show' => ['nullable', Rule::in(['low', 'out', 'oversold', 'unsold', 'bundles', 'archived'])]]) + ['q' => '', 'show' => ''];
        $all = Item::query()->where('inv_items.workspace_id', $workspace->id);
        $active = (clone $all)->whereNull('archived_at');
        $low = Item::AVAILABLE_SQL;
        $show = [
            'low' => fn (Builder $q) => $q->whereRaw($low.' > 0 and '.$low.' <= inv_items.low_at'),
            'out' => fn (Builder $q) => $q->whereRaw($low.' = 0'),
            'oversold' => fn (Builder $q) => $q->where('on_hand', '<', 0),
            'unsold' => fn (Builder $q) => $q->whereDoesntHave('listings', fn ($l) => $l->live()),
            'bundles' => fn (Builder $q) => $q->where('inv_items.is_bundle', true),
        ];
        $items = ($f['show'] === 'archived' ? (clone $all)->whereNotNull('archived_at') : (clone $active)->when($f['show'], fn ($q) => $show[$f['show']]($q)))
            ->when($f['q'], fn ($q) => $q->search($f['q']))
            ->with(['parts', 'listings' => fn ($q) => $q->live()->with('channel:id,name,kind')])->orderBy('name')->orderBy('id')->paginate(40)->withQueryString();

        return view('inventory.stock', $this->shell($r, $workspace) + [
            'items' => $items, 'filters' => $f,
            'counts' => ['all' => (clone $active)->count()] + array_map(fn ($only) => $only(clone $active)->count(), $show) + ['archived' => (clone $all)->whereNotNull('archived_at')->count()],
            'places' => $this->placesOf($workspace->id), 'elsewhere' => $this->elsewhere($items->getCollection()->pluck('id')->all()),
            'alerts' => $this->shows('inventory.alerts') ? $alerts->settings($workspace->id) + ['people' => $alerts->people($workspace->id)] : null,
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        $d = $r->validate($this->rules($workspace->id) + ['on_hand' => ['required', 'integer', 'min:0', 'max:'.self::MAX], 'place' => ['nullable', 'integer']], [], $this->names());
        $item = $this->book->create($workspace->id, $this->fields($d), (int) $d['on_hand'], ['user_id' => $r->user()->id, 'place_id' => $this->place($workspace->id, $d['place'] ?? null)?->id]);
        $this->prices->changed($item, null, $r->user()->id);
        $this->sync->announce();

        return redirect()->route('inventory.items.show', $item->id)->with('status', $item->name.' added.');
    }

    public function show(Request $r, Item $item, ReorderReport $report): View
    {
        $workspace = $this->access->managed($r->user(), $item->workspace_id);
        $places = $item->is_bundle ? collect() : $this->placesOf($workspace->id);

        return view('inventory.item', $this->shell($r, $workspace) + [
            'item' => $item->load(['parts', 'bundles']), 'places' => $places, 'there' => $places->isEmpty() ? [] : $this->book->stockAt($item),
            'plan' => $this->shows('inventory.analytics') ? $report->rows($workspace->id, 30, $item->id)->first() : null,
            'listings' => $item->listings()->live()->with('channel')->orderBy('channel_id')->orderBy('id')->get(),
            'changes' => $this->shows('inventory.prices') ? PriceChange::query()->where('item_id', $item->id)->with(['channel:id,name,kind', 'user:id,name'])->orderByDesc('id')->limit(12)->get() : null,
            'movements' => $item->movements()->with(self::TOLD)->orderByDesc('id')->paginate(25),
        ]);
    }

    public function update(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        $d = $r->validate($this->rules($item->workspace_id, $item->id), [], $this->names());
        $price = $item->price_minor;
        // A bundle keeps nothing back and costs what its parts cost.
        $item->update(($item->is_bundle ? ['buffer' => 0, 'cost_minor' => null] : []) + $this->fields($d));
        $this->book->touch($item->id); // The buffer may have changed.
        $this->prices->changed($item, $price, $r->user()->id);
        $this->sync->announce();

        return back()->with('status', 'Product saved.');
    }

    /** Only the cost price, from the lists where it is missing. */
    public function cost(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        abort_if($item->is_bundle, 404);
        $d = $r->validate(['cost' => ['required', 'numeric', 'min:0', 'max:100000000']], [], ['cost' => 'cost price']);
        $item->update(['cost_minor' => (int) round((float) $d['cost'] * 100)]);
        $this->prices->follow([$item->id]);

        return back()->with('status', 'Cost of '.$item->name.' saved. Its profit is counted now, for older sales too.');
    }

    /** New stock, returns, damage, or a new count. */
    public function move(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        abort_if($item->is_bundle, 404);
        $there = $this->book->stockAt($item);
        $d = $r->validate([
            'reason' => ['required', Rule::in([...array_keys(Movement::BY_HAND), Movement::COUNT])],
            'pieces' => ['required', 'integer', $r->input('reason') === Movement::COUNT ? 'min:0' : 'min:1', 'max:'.self::MAX],
            'was' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:300'],
            // A count is of one place. Where all pieces are at the main one, there is nothing to ask.
            // (While places are switched off the screens know one number for all of them.)
            'known' => ['nullable', 'array'], 'known.*' => ['integer'],
            'place' => [count(array_filter($there)) > 1 && $r->input('reason') === Movement::COUNT && $this->shows('inventory.places') ? 'required' : 'nullable', 'integer', ...($there === [] ? [] : [Rule::in(array_keys($there))])],
        ], ['place.*' => 'Choose the place where this happened.'], $this->names());
        $place = isset($d['place'], $there[(int) $d['place']]) ? (int) $d['place'] : null;
        if ($place !== null && $d['reason'] === Movement::DAMAGED && $there[$place] < (int) $d['pieces']) {
            throw ValidationException::withMessages(['pieces' => 'There '.($there[$place] === 1 ? 'is' : 'are').' '.number_format(max(0, $there[$place])).' at that place. If that is wrong, choose “I counted” instead.']);
        }
        $details = ['user_id' => $r->user()->id, 'note' => $d['note'] ?? null, 'place_id' => $place];
        if ($d['reason'] === Movement::COUNT) {
            // The change is applied to the stock of this moment, so a sale made while the page was open still counts.
            $by = (int) $d['pieces'] - (int) ($place === null ? $d['was'] ?? $item->on_hand : $d['known'][$place] ?? $there[$place]);
            $item = $by === 0 ? $item->refresh() : $this->book->move($item->id, Movement::COUNT, $by, $details);
        } else {
            $item = $this->book->move($item->id, $d['reason'], Movement::BY_HAND[$d['reason']] * (int) $d['pieces'], $details);
        }
        $this->sync->announce();

        return back()->with('status', $item->name.': '.number_format($item->on_hand).' in stock. Your channels follow in a moment.');
    }

    /** From one place to another. What can be sold stays the same, so no channel hears of it. */
    public function carry(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        $there = $item->is_bundle ? [] : $this->book->stockAt($item);
        abort_if(count($there) < 2, 404);
        $d = $r->validate([
            'from' => ['required', 'integer', Rule::in(array_keys($there))], 'to' => ['required', 'integer', 'different:from', Rule::in(array_keys($there))],
            'pieces' => ['required', 'integer', 'min:1', 'max:'.self::MAX], 'note' => ['nullable', 'string', 'max:300'],
        ], ['to.different' => 'Choose another place than the one they leave.', 'from.*' => 'Choose a place.', 'to.*' => 'Choose a place.'], $this->names());
        $this->book->carry($item->id, (int) $d['from'], (int) $d['to'], (int) $d['pieces'], ['user_id' => $r->user()->id, 'note' => $d['note'] ?? null]);
        $names = Place::query()->whereKey([(int) $d['from'], (int) $d['to']])->pluck('name', 'id');

        return back()->with('status', number_format((int) $d['pieces']).' moved from '.$names[(int) $d['from']].' to '.$names[(int) $d['to']].'.');
    }

    /** Who gets the morning email about what runs low. */
    public function lowMail(Request $r, LowStock $alerts): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        $people = $alerts->people($workspace->id);
        $d = $r->validate(['on' => ['nullable', 'boolean'], 'to' => ['nullable', 'required_if_accepted:on', 'array'], 'to.*' => ['integer', Rule::in($people->pluck('id')->all())]], ['to.*' => 'Choose who gets it.', 'to.*.in' => 'This person does not manage this stock any more.']);
        $to = $people->whereIn('id', array_map(intval(...), $d['to'] ?? []));
        $alerts->save($workspace->id, (bool) ($d['on'] ?? false), $to->pluck('id')->all());

        return back()->with('status', ($d['on'] ?? false) ? 'On. The first email comes at 8 in the morning after something runs low.' : 'Off. No more emails about low stock.');
    }

    /** Archived products offer nothing anywhere; their history stays. */
    public function archive(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        $archive = $item->archived_at === null;
        $item->update(['archived_at' => $archive ? now() : null]);
        $this->book->touch($item->id);
        $this->prices->follow([$item->id]);
        $this->sync->announce();

        return back()->with('status', $archive ? 'Product archived. Its channels show it as sold out.' : 'Product is back in your stock.');
    }

    public function orders(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $f = $r->validate(['channel' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100']]) + ['channel' => null, 'q' => ''];
        $orders = Order::query()->where('workspace_id', $workspace->id)->when($f['channel'], fn ($q) => $q->where('channel_id', $f['channel']))
            ->when($f['q'], fn ($q) => $q->whereRaw("lower(number) like ? escape '!'", [Like::has(mb_strtolower($f['q']))]))
            ->with(['channel', 'lines.item:id,name'])->orderByDesc('ordered_at')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('inventory.orders', $this->shell($r, $workspace) + ['orders' => $orders, 'filters' => $f, 'channels' => $this->channelNames($workspace->id)]);
    }

    public function history(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $f = $this->historyFilters($r);

        return view('inventory.history', $this->shell($r, $workspace) + [
            'movements' => $this->movements($workspace->id, $f)->with(['item:id,name,sku', ...self::TOLD])->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => $f, 'channels' => $this->channelNames($workspace->id),
        ]);
    }

    public function export(Request $r): StreamedResponse
    {
        $workspace = $this->access->workspace($r);
        $f = $this->historyFilters($r);

        return SheetDownload::table($r, 'stock-history', ['Recorded (UTC)', 'Happened (UTC)', 'SKU', 'Product', 'What', 'Pieces', 'Stock after', 'Channel', 'Order', 'Price', 'Cost', 'Currency', 'By', 'Note', 'Place', 'Moved to', 'Pieces moved'], function () use ($workspace, $f): iterable {
            foreach ($this->movements($workspace->id, $f)->with(['item:id,name,sku', ...self::TOLD])->lazyByIdDesc(500) as $m) {
                yield [
                    $m->created_at->format('Y-m-d H:i:s'), $m->happened_at->format('Y-m-d H:i:s'), $m->item->sku, $m->item->name, $m->label(), $m->quantity, $m->balance,
                    $m->channel?->name, $m->order?->number ?? $m->purchase?->number(), $m->unit_price_minor === null ? null : $m->unit_price_minor / 100,
                    $m->unit_cost_minor === null ? null : $m->unit_cost_minor / 100, $m->currency, $m->user?->name, $m->note, $m->place?->name, $m->toPlace?->name, $m->moved,
                ];
            }
        });
    }

    // -------------------------------------------------------------------------------------------

    /** Whether the platform offers this option, asked anew in each request. */
    private function shows(string $option): bool
    {
        return app(ToolSwitches::class)->on($option);
    }

    private function shell(Request $r, object $workspace): array
    {
        return ['workspace' => $workspace, 'workspaces' => $this->access->choices($r->user(), $workspace)];
    }

    /** The places to choose from; none while there is only one, or while they are switched off. @return Collection<int, Place> */
    private function placesOf(string $workspaceId): Collection
    {
        return $this->shows('inventory.places') ? $this->places->all($workspaceId) : collect();
    }

    private function place(string $workspaceId, mixed $id): ?Place
    {
        return $this->places->find($workspaceId, $id === null ? null : (int) $id);
    }

    /** Which of these products have pieces at another place than the main one. @param list<int> $itemIds @return array<int, int> product id => places */
    private function elsewhere(array $itemIds): array
    {
        return $this->book->db()->table('inv_place_stock')->whereIn('item_id', $itemIds)->where('on_hand', '<>', 0)->groupBy('item_id')->selectRaw('item_id, count(*) as places')->pluck('places', 'item_id')->all();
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
