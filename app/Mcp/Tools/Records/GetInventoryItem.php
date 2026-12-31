<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Records;

use App\Mcp\Tools\AccountTool;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Support\Money;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetInventoryItem extends AccountTool
{
    protected const SCOPES = ['inventory:read'];

    protected const SWITCH = 'inventory';

    protected string $name = 'get_inventory_item';

    protected string $title = 'Look at a product in stock';

    protected string $description = 'One product of the shared stock: its numbers, where it is for sale and the last 30 changes of its stock. Read only.';

    public function schema(JsonSchema $schema): array
    {
        return ['item_id' => $schema->integer()->description('Id from list_inventory.')->required()];
    }

    protected function rules(): array
    {
        return ['item_id' => ['required', 'integer', 'min:1']];
    }

    protected function run(array $input): array
    {
        $item = Item::query()->whereIn('workspace_id', $this->session()->workspaceIds())->findOrFail((int) $input['item_id']);
        $money = static fn (?int $minor): ?string => $minor === null ? null : Money::format($minor, $item->currency);

        return [
            'item' => ['id' => $item->id, 'name' => $item->name, 'sku' => $item->sku, 'in_stock' => $item->on_hand, 'kept_back' => $item->buffer, 'for_sale' => $item->available(),
                'low_at' => $item->low_at, 'state' => $item->level()[1], 'price' => $money($item->price_minor), 'cost' => $money($item->cost_minor)],
            'for_sale_on' => $item->listings()->live()->with('channel:id,name,kind')->orderBy('id')->limit(100)->get()
                ->map(static fn (Listing $l): array => ['channel' => $l->channel?->name, 'title' => $l->title, 'sku' => $l->sku, 'shows' => $l->quantity])->all(),
            'changes' => $item->movements()->with(['channel:id,name', 'order:id,number'])->orderByDesc('id')->limit(30)->get()
                ->map(static fn (Movement $m): array => array_filter(['at' => $m->happened_at?->toIso8601String(), 'what' => $m->label(), 'pieces' => $m->quantity, 'left' => $m->balance,
                    'channel' => $m->channel?->name, 'order' => $m->order?->number, 'note' => $m->note], static fn (mixed $value): bool => $value !== null && $value !== ''))->all(),
        ];
    }
}
