<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Records;

use App\Mcp\Tools\AccountTool;
use App\Models\Tenant\Order;
use App\Services\Mcp\ToolProblem;
use App\Services\StoreOrderService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListOrders extends AccountTool
{
    use ShowsOrders;

    protected const SCOPES = ['orders:read'];

    protected const SWITCH = 'orders';

    protected string $name = 'list_orders';

    protected string $title = 'Orders of a store';

    protected string $description = 'The orders of an online store, newest first, 20 at a time, and how many there are in each status. Read only.';

    public function __construct(private readonly StoreOrderService $orders) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Id of an online store from list_sites.')->required(),
            'status' => $schema->string()->enum(Order::statuses()),
            'page' => $schema->integer()->description('1 for the newest.'),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'status' => ['sometimes', Rule::in(Order::statuses())], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']];
    }

    protected function run(array $input): array
    {
        $site = $this->site($input);
        if ($site->site_type !== 'ecommerce') {
            throw new ToolProblem('This site is not an online store, so it has no orders.');
        }
        $overview = $this->orders->overview($this->session()->user, $site, $input['status'] ?? null, (int) ($input['page'] ?? 1));
        $customers = $this->session()->can('orders:customers');

        return [
            'orders' => array_map(fn (Order $order): array => $this->order($order) + ['pieces' => (int) $order->units, 'first_product' => $order->firstItem?->product_name]
                + ($customers ? ['customer' => $order->shipping_name ?: $order->customer?->name] : []), $overview['orders']->items()),
            'in_each_status' => $overview['counts'], 'page' => $overview['orders']->currentPage(), 'pages' => $overview['orders']->lastPage(), 'total' => $overview['orders']->total(),
        ];
    }
}
