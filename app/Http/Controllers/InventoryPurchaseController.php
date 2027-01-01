<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InventoryForms;
use App\Models\Inventory\Item;
use App\Models\Inventory\Purchase;
use App\Models\Inventory\PurchaseLine;
use App\Models\Inventory\Supplier;
use App\Services\Billing\PlanLimits;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\Days;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\Places;
use App\Services\Inventory\Purchases;
use App\Services\Inventory\ReorderReport;
use App\Services\Inventory\SheetDownload;
use App\Services\Inventory\StockBook;
use App\Services\ToolSwitches;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Orders at suppliers, from "we need more of this" to "it is on the shelf". */
final class InventoryPurchaseController extends Controller
{
    use InventoryForms;

    public function __construct(private readonly InventoryAccess $access, private readonly Purchases $purchases, private readonly Places $places, private readonly ReorderReport $reorder, private readonly StockBook $book, private readonly PlanLimits $limits) {}

    public function index(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $f = $r->validate(['show' => ['nullable', Rule::in(['open', 'done'])]]) + ['show' => 'open'];
        $all = fn () => Purchase::query()->where('workspace_id', $workspace->id);
        $open = [Purchase::DRAFT, Purchase::ORDERED];
        $counts = ['open' => $all()->whereIn('status', $open)->count(), 'done' => $all()->whereNotIn('status', $open)->count()];
        $rows = $f['show'] === 'done' ? $all()->whereNotIn('status', $open)->orderByDesc('closed_at') : $all()->whereIn('status', $open)->orderByRaw('case when expected_on is null then 1 else 0 end')->orderBy('expected_on');

        return view('inventory.purchases', $this->shell($r, $workspace) + [
            'show' => $f['show'], 'counts' => $counts, 'purchases' => $rows->orderByDesc('seq')->with(['lines', 'supplier'])->paginate(30)->withQueryString(),
            'suppliers' => Supplier::query()->where('workspace_id', $workspace->id)->whereNull('archived_at')->withCount('purchases')->orderBy('name')->orderBy('id')->get(),
            'products' => Item::query()->where('workspace_id', $workspace->id)->whereNull('archived_at')->where('is_bundle', false)->exists(),
        ]);
    }

    /** A new order; from the reorder list it starts with the products ticked there and how many are needed. */
    public function create(Request $r): View
    {
        $workspace = $this->access->workspace($r);
        $d = $r->validate(['products' => ['nullable', 'array', 'max:'.Purchases::MOST_LINES], 'products.*' => ['integer']]);
        $wanted = isset($d['products']) ? Item::query()->where('workspace_id', $workspace->id)->whereNull('archived_at')->where('is_bundle', false)->whereKey($d['products'])->orderBy('name')->get() : collect();
        $needs = $wanted->isEmpty() || ! $this->shows('inventory.analytics') ? collect() : $this->reorder->rows($workspace->id)->keyBy('id');

        return $this->form($r, $workspace, null, $wanted->map(static fn (Item $i): array => ['sku' => $i->sku, 'name' => $i->name, 'pieces' => $needs->get($i->id)?->quantity, 'cost' => $i->cost_minor === null ? null : $i->cost_minor / 100])->all());
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        // A new supplier is only kept together with the order.
        [$purchase, $order] = $this->book->db()->transaction(function () use ($r, $workspace): array {
            [$data, $lines, $order] = $this->read($r, $workspace->id, null);
            $purchase = $this->purchases->save($workspace->id, null, $data, $lines, $r->user()->id);
            $order ? $this->purchases->order($purchase, CarbonImmutable::parse($data['expected_on'])) : null;

            return [$purchase, $order];
        });

        return redirect()->route('inventory.purchases.show', $purchase->id)->with('status', $purchase->number().($order ? ' is on its way. Book it in when it arrives.' : ' is saved. Send it to '.$purchase->supplier->name.', then mark it as ordered.'));
    }

    public function show(Request $r, Purchase $purchase): View
    {
        $workspace = $this->access->managed($r->user(), $purchase->workspace_id);

        return view('inventory.purchase', $this->shell($r, $workspace) + [
            'purchase' => $purchase->load(['lines.item', 'supplier', 'place', 'author:id,name']), 'places' => $this->shows('inventory.places') ? $this->places->all($workspace->id) : collect(),
            'lead' => $this->reorder->settings($workspace->id)['lead_days'],
        ]);
    }

    public function edit(Request $r, Purchase $purchase): View
    {
        $workspace = $this->access->managed($r->user(), $purchase->workspace_id);
        abort_unless($purchase->isOpen(), 404);

        return $this->form($r, $workspace, $purchase, $purchase->lines()->with('item')->get()->map(static fn (PurchaseLine $l): array => ['sku' => $l->item->sku, 'name' => $l->item->name, 'pieces' => $l->pieces, 'cost' => $l->unit_cost_minor === null ? null : $l->unit_cost_minor / 100])->all());
    }

    public function update(Request $r, Purchase $purchase): RedirectResponse
    {
        $this->access->managed($r->user(), $purchase->workspace_id);
        abort_unless($purchase->isOpen(), 404);
        $this->book->db()->transaction(function () use ($r, $purchase): void {
            [$data, $lines] = $this->read($r, $purchase->workspace_id, $purchase);
            $this->purchases->save($purchase->workspace_id, $purchase, $data, $lines);
        });

        return redirect()->route('inventory.purchases.show', $purchase->id)->with('status', $purchase->number().' saved.');
    }

    public function order(Request $r, Purchase $purchase): RedirectResponse
    {
        $this->access->managed($r->user(), $purchase->workspace_id);
        $d = $r->validate(['expected_on' => $this->expected(true)], $this->messages());
        $this->purchases->order($purchase, CarbonImmutable::parse($d['expected_on']));

        return back()->with('status', $purchase->number().' is on its way. Its pieces are not in your stock before you book them in.');
    }

    public function receive(Request $r, Purchase $purchase, ChannelSync $sync): RedirectResponse
    {
        $workspace = $this->access->managed($r->user(), $purchase->workspace_id);
        $d = $r->validate([
            'arrived' => ['required', 'array', function (string $field, mixed $value, \Closure $fail): void {
                is_array($value) && array_sum(array_map(intval(...), array_filter($value, is_scalar(...)))) < 1 ? $fail('Write how many pieces arrived.') : null;
            }],
            'arrived.*' => ['nullable', 'integer', 'min:0', 'max:'.Purchases::MOST_PIECES], 'known' => ['nullable', 'array'], 'known.*' => ['integer', 'min:0'],
            'place' => ['nullable', 'integer'], 'costs' => ['nullable', 'boolean'], 'note' => ['nullable', 'string', 'max:300'],
        ], ['arrived.*.integer' => 'Whole numbers only.', 'arrived.*.min' => '0 or more.', 'arrived.*.max' => ':max at most.']);
        $place = $this->places->find($workspace->id, isset($d['place']) ? (int) $d['place'] : $purchase->place_id);
        $pieces = $this->purchases->receive($purchase, array_map(intval(...), $d['arrived']), array_map(intval(...), $d['known'] ?? []), $place?->id, (bool) ($d['costs'] ?? false), $d['note'] ?? null, $r->user()->id);
        $sync->announce();

        return redirect()->route('inventory.purchases.show', $purchase->id)->with('status', number_format($pieces).' '.Str::plural('piece', $pieces).' booked in'.($place ? ' at '.$place->name : '').'. Your channels follow in a moment.');
    }

    public function close(Request $r, Purchase $purchase): RedirectResponse
    {
        $this->access->managed($r->user(), $purchase->workspace_id);
        $this->purchases->close($purchase);

        return back()->with('status', $purchase->number().' is closed. Nothing more is expected from it.');
    }

    public function destroy(Request $r, Purchase $purchase): RedirectResponse
    {
        $workspace = $this->access->managed($r->user(), $purchase->workspace_id);
        $this->purchases->discard($purchase);

        return redirect()->route('inventory.purchases.index', ['workspace' => $workspace->id])->with('status', $purchase->number().' is deleted. It was never ordered.');
    }

    /** The order as a list for the supplier. */
    public function file(Request $r, Purchase $purchase): StreamedResponse
    {
        $this->access->managed($r->user(), $purchase->workspace_id);
        $lines = $purchase->lines()->with('item')->get();

        return SheetDownload::table($r, $purchase->number(), ['SKU', 'Product', 'Pieces', 'Price of one', 'Total', 'Currency'], static fn (): iterable => $lines->map(static fn (PurchaseLine $l): array => [
            $l->item->sku, $l->item->name, $l->pieces, $l->unit_cost_minor === null ? null : $l->unit_cost_minor / 100, $l->unit_cost_minor === null ? null : $l->pieces * $l->unit_cost_minor / 100, $purchase->currency,
        ]));
    }

    // ---- Suppliers ----------------------------------------------------------------------------

    public function updateSupplier(Request $r, Supplier $supplier): RedirectResponse
    {
        $this->access->managed($r->user(), $supplier->workspace_id);
        abort_if($supplier->archived_at !== null, 404);
        $supplier->update($r->validate($this->supplierRules($supplier->workspace_id, $supplier->id)));

        return back()->with('status', $supplier->name.' saved.');
    }

    /** Orders keep the name; it is only not offered any more. */
    public function removeSupplier(Request $r, Supplier $supplier): RedirectResponse
    {
        $this->access->managed($r->user(), $supplier->workspace_id);
        $supplier->update(['archived_at' => now()]);

        return back()->with('status', $supplier->name.' is removed. Past orders keep the name.');
    }

    // -------------------------------------------------------------------------------------------

    /** Whether the platform offers this option, asked anew in each request. */
    private function shows(string $option): bool
    {
        return app(ToolSwitches::class)->on($option);
    }

    /** @param list<array{sku: string, name: string, pieces: ?int, cost: int|float|null}> $rows */
    private function form(Request $r, object $workspace, ?Purchase $purchase, array $rows): View
    {
        return view('inventory.purchase-form', $this->shell($r, $workspace) + [
            'room' => $purchase === null ? $this->limits->missing($r->user(), $workspace->id, Purchases::LIMIT) : [],
            'purchase' => $purchase, 'rows' => $rows, 'skus' => $this->skus($workspace->id), 'suppliers' => $this->suppliers($workspace->id, $purchase?->supplier_id),
            'places' => $this->shows('inventory.places') ? $this->places->all($workspace->id) : collect(),
            'expected' => ($purchase?->expected_on ?? Days::today()->addDays($this->reorder->settings($workspace->id)['lead_days']))->format('Y-m-d'),
        ]);
    }

    private function suppliers(string $workspaceId, ?int $also = null): Collection
    {
        return Supplier::query()->where('workspace_id', $workspaceId)->where(fn ($q) => $q->whereNull('archived_at')->when($also, fn ($q) => $q->orWhere('id', $also)))->orderBy('name')->orderBy('id')->get();
    }

    /** @return array{0: array{supplier_id: int, place_id: ?int, expected_on: ?string, note: ?string}, 1: array<int, array{pieces: int, unit_cost_minor: ?int}>, 2: bool} */
    private function read(Request $r, string $workspaceId, ?Purchase $purchase): array
    {
        $suppliers = $this->suppliers($workspaceId, $purchase?->supplier_id);
        $new = $suppliers->isEmpty() || $r->input('supplier') === 'new';
        $d = $r->validate(['supplier' => [$suppliers->isEmpty() ? 'nullable' : 'required', Rule::in(['new', ...$suppliers->pluck('id')->map(strval(...))->all()])]]
            + ($new ? array_combine(array_map(static fn (string $k): string => 'supplier_'.$k, array_keys($this->supplierRules($workspaceId))), array_values($this->supplierRules($workspaceId))) : [])
            + $this->lineRules($workspaceId, Purchases::MOST_LINES, Purchases::MOST_PIECES)
            + ['place' => ['nullable', 'integer'], 'expected_on' => $this->expected($purchase === null || $purchase->status === Purchase::ORDERED, $purchase), 'note' => ['nullable', 'string', 'max:500'], 'do' => ['nullable', Rule::in(['draft', 'order'])]],
            $this->messages() + $this->lineMessages(), ['supplier_name' => 'name of the supplier', 'supplier_email' => 'email', 'supplier_phone' => 'phone number', 'supplier_note' => 'note']);
        $lines = $this->lines($workspaceId, $d);
        $supplier = $new ? Supplier::create(['workspace_id' => $workspaceId, 'name' => trim($d['supplier_name']), 'email' => $d['supplier_email'] ?? null, 'phone' => $d['supplier_phone'] ?? null])->id : (int) $d['supplier'];
        $place = $this->places->find($workspaceId, isset($d['place']) ? (int) $d['place'] : null);

        return [['supplier_id' => $supplier, 'place_id' => $place && ! $place->is_main ? $place->id : null, 'expected_on' => $d['expected_on'] ?? null, 'note' => $d['note'] ?? null], $lines, ($d['do'] ?? 'draft') === 'order'];
    }

    /** @return list<mixed> */
    private function expected(bool $needed, ?Purchase $purchase = null): array
    {
        // A date that has passed may stay on an order that is late.
        $from = min(Days::today()->format('Y-m-d'), $purchase?->expected_on?->format('Y-m-d') ?? '9999');

        return [$needed ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$from, 'before:'.Days::today()->addYears(2)->format('Y-m-d')];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['supplier.*' => 'Choose a supplier.', 'expected_on.required' => 'When should it arrive?', 'expected_on.after_or_equal' => 'This day has passed.', 'expected_on.*' => 'Write a day within the next two years.'];
    }

    /** @return array<string, list<mixed>> */
    private function supplierRules(string $workspaceId, ?int $ignore = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', static function (string $field, mixed $value, \Closure $fail) use ($workspaceId, $ignore): void {
                Supplier::query()->where('workspace_id', $workspaceId)->whereNull('archived_at')->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $value))])->exists()
                    ? $fail('You already have a supplier called "'.trim((string) $value).'".') : null;
            }],
            'email' => ['nullable', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:40'],
        ];
    }
}
