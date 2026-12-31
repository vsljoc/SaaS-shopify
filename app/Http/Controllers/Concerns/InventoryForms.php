<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Models\Inventory\Item;
use App\Services\Inventory\InventoryAccess;
use App\Services\Inventory\StockBook;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** What the inventory screens share: whose stock it is, and forms with rows of "product, pieces". */
trait InventoryForms
{
    /** @return array{workspace: object, workspaces: Collection} */
    private function shell(Request $r, object $workspace): array
    {
        return ['workspace' => $workspace, 'workspaces' => app(InventoryAccess::class)->choices($r->user(), $workspace)];
    }

    /**
     * Rows of a form (partials/lines): the SKU of a product, how many, and maybe what one costs. Empty rows are left out.
     *
     * @return array<string, mixed>
     */
    private function lineRules(string $workspaceId, int $most, int $pieces): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.$most, function (string $field, mixed $value, \Closure $fail): void {
                if (is_array($value) && collect($value)->every(static fn (mixed $row): bool => ! is_array($row) || trim((string) ($row['sku'] ?? '')) === '')) {
                    $fail('Choose at least one product.');
                }
            }],
            'lines.*.sku' => ['nullable', 'string', 'max:100', 'distinct:ignore_case', function (string $field, mixed $value, \Closure $fail) use ($workspaceId): void {
                $item = $this->product($workspaceId, (string) $value);
                match (true) {
                    $item === null || $item->archived_at !== null => $fail('None of your products has the SKU "'.$value.'".'),
                    $item->is_bundle => $fail($item->name.' is a bundle. Choose the products it is made of.'),
                    default => null,
                };
            }],
            'lines.*.pieces' => ['nullable', 'required_with:lines.*.sku', 'integer', 'min:1', 'max:'.$pieces],
            'lines.*.cost' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ];
    }

    /** @return array<string, string> */
    private function lineMessages(): array
    {
        return ['lines.required' => 'Choose at least one product.', 'lines.max' => 'That are too many products at once: :max at most.', 'lines.*.sku.distinct' => 'This product is there twice.', 'lines.*.pieces.required_with' => 'How many pieces?',
            'lines.*.pieces.min' => 'At least 1 piece.', 'lines.*.pieces.max' => ':max at most.', 'lines.*.pieces.integer' => 'Whole numbers only.', 'lines.*.cost.*' => 'Write what one piece costs, like 120 or 120.50.'];
    }

    /**
     * The rows that say something. @param array<string, mixed> $d validated
     *
     * @return array<int, array{pieces: int, unit_cost_minor: ?int}> product id => row
     */
    private function lines(string $workspaceId, array $d): array
    {
        $lines = [];
        foreach ($d['lines'] ?? [] as $row) {
            $item = trim((string) ($row['sku'] ?? '')) === '' ? null : $this->product($workspaceId, (string) $row['sku']);
            if ($item) {
                $lines[$item->id] = ['pieces' => (int) $row['pieces'], 'unit_cost_minor' => ($row['cost'] ?? null) === null || $row['cost'] === '' ? null : (int) round((float) $row['cost'] * 100)];
            }
        }

        return $lines;
    }

    private function product(string $workspaceId, string $sku): ?Item
    {
        return $this->found[mb_strtolower(trim($sku))] ??= app(StockBook::class)->bySku($workspaceId, $sku);
    }

    /** @var array<string, ?Item> */
    private array $found = [];

    /** What the field for a SKU offers. @return Collection<int, Item> */
    private function skus(string $workspaceId, ?int $without = null): Collection
    {
        return Item::query()->where('workspace_id', $workspaceId)->whereNull('archived_at')->where('is_bundle', false)->when($without, fn ($q) => $q->whereKeyNot($without))->orderBy('name')->limit(1000)->get(['id', 'sku', 'name', 'cost_minor']);
    }
}
