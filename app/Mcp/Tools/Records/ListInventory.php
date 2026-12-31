<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Records;

use App\Mcp\Tools\AccountTool;
use App\Models\Inventory\Item;
use App\Models\Workspace;
use App\Support\Money;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListInventory extends AccountTool
{
    private const PER_PAGE = 50;

    protected const SCOPES = ['inventory:read'];

    protected const SWITCH = 'inventory';

    protected string $name = 'list_inventory';

    protected string $title = 'Inventory';

    protected string $description = 'The shared stock of this person\'s businesses: products, pieces in stock and what is still for sale. Filter for what runs low, is sold out or oversold. Read only.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of a name or SKU.'),
            'show' => $schema->string()->enum(['low', 'out', 'oversold'])->description('Only these.'),
            'page' => $schema->integer()->description('1 for the first '.self::PER_PAGE.'.'),
        ];
    }

    protected function rules(): array
    {
        return ['search' => ['sometimes', 'string', 'max:100'], 'show' => ['sometimes', Rule::in(['low', 'out', 'oversold'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']];
    }

    protected function run(array $input): array
    {
        $workspaces = $this->session()->workspaceIds();
        $names = Workspace::query()->whereIn('id', $workspaces)->pluck('name', 'id');
        $available = Item::AVAILABLE_SQL;
        $items = Item::query()->whereIn('inv_items.workspace_id', $workspaces)->whereNull('archived_at')
            ->when($input['search'] ?? '', static fn (Builder $q, string $text) => $q->search($text))
            ->when($input['show'] ?? '', static fn (Builder $q, string $show) => match ($show) {
                'low' => $q->whereRaw($available.' > 0 and '.$available.' <= inv_items.low_at'),
                'out' => $q->whereRaw($available.' = 0'),
                'oversold' => $q->where('on_hand', '<', 0),
            })->with('parts')->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE, page: (int) ($input['page'] ?? 1));

        return [
            'items' => array_map(static fn (Item $i): array => [
                'id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'in_stock' => $i->is_bundle ? null : $i->on_hand, 'is_bundle' => $i->is_bundle, 'for_sale' => $i->available(), 'state' => $i->level()[1],
                'price' => $i->price_minor === null ? null : Money::format($i->price_minor, $i->currency), 'business' => $names[$i->workspace_id] ?? null,
            ], $items->items()),
            'total' => $items->total(), 'page' => $items->currentPage(), 'pages' => $items->lastPage(),
        ];
    }
}
