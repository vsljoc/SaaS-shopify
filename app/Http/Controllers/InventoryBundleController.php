<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InventoryForms;
use App\Models\Inventory\Item;
use App\Services\Inventory\Bundles;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\PriceBook;
use App\Services\Inventory\StockBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Bundles and packs: products made of other products. */
final class InventoryBundleController extends Controller
{
    use InventoryForms;

    public function __construct(private readonly InventoryAccess $access, private readonly StockBook $book, private readonly Bundles $bundles, private readonly ChannelSync $sync) {}

    public function create(Request $r): View
    {
        $workspace = $this->access->workspace($r);

        return view('inventory.bundle', $this->shell($r, $workspace) + ['item' => null, 'skus' => $this->skus($workspace->id)]);
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->access->workspace($r);
        $d = $r->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100', function (string $field, mixed $value, \Closure $fail) use ($workspace): void {
                $other = $this->book->bySku($workspace->id, (string) $value);
                $other ? $fail($other->name.' already has this SKU. To make it a bundle, open it and choose “Make it a bundle”.') : null;
            }],
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ] + $this->partRules($workspace->id), $this->lineMessages(), ['sku' => 'SKU']);
        $lines = $this->lines($workspace->id, $d);
        $item = $this->bundles->make($workspace->id, ['name' => $d['name'], 'sku' => $d['sku'], 'price_minor' => ($d['price'] ?? null) === null ? null : (int) round((float) $d['price'] * 100),
            'currency' => Item::query()->whereKey(array_key_first($lines))->value('currency') ?? 'INR'], array_map(static fn (array $l): int => $l['pieces'], $lines));
        app(PriceBook::class)->changed($item, null, $r->user()->id);
        $this->sync->announce();

        return redirect()->route('inventory.items.show', $item->id)->with('status', $item->name.' is ready: you can sell '.number_format($item->available()).' now.');
    }

    public function edit(Request $r, Item $item): View
    {
        $workspace = $this->access->managed($r->user(), $item->workspace_id);
        abort_if($item->archived_at !== null, 404);

        return view('inventory.bundle', $this->shell($r, $workspace) + ['item' => $item->load('parts'), 'skus' => $this->skus($workspace->id, $item->id)]);
    }

    /** What it is made of. An ordinary product becomes a bundle with this. */
    public function update(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        abort_if($item->archived_at !== null, 404);
        $d = $r->validate($this->partRules($item->workspace_id), $this->lineMessages());
        $new = ! $item->is_bundle;
        $this->bundles->change($item, array_map(static fn (array $l): int => $l['pieces'], $this->lines($item->workspace_id, $d)), $r->user()->id);
        app(PriceBook::class)->follow([$item->id]);
        $this->sync->announce();
        $item->refresh();

        return redirect()->route('inventory.items.show', $item->id)->with('status', $item->name.($new ? ' is a bundle now' : ' saved').': you can sell '.number_format($item->available()).'.');
    }

    /** @return array<string, mixed> */
    private function partRules(string $workspaceId): array
    {
        $rules = $this->lineRules($workspaceId, Bundles::MOST_PARTS, Bundles::MOST_PIECES);
        $rules['lines'][] = static function (string $field, mixed $value, \Closure $fail): void {
            $rows = collect(is_array($value) ? $value : [])->filter(static fn (mixed $row): bool => is_array($row) && trim((string) ($row['sku'] ?? '')) !== '');
            $rows->count() === 1 && (int) ($rows->first()['pieces'] ?? 0) === 1 ? $fail('A bundle needs two products, or two pieces of one.') : null;
        };

        return $rules;
    }

    /** An ordinary product again. */
    public function destroy(Request $r, Item $item): RedirectResponse
    {
        $this->access->managed($r->user(), $item->workspace_id);
        abort_unless($item->is_bundle, 404);
        $this->bundles->dissolve($item);
        $this->sync->announce();

        return redirect()->route('inventory.items.show', $item->id)->with('status', $item->name.' has stock of its own again. Count it: it starts at 0.');
    }
}
