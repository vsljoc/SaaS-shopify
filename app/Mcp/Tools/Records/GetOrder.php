<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Records;

use App\Mcp\Tools\AccountTool;
use App\Models\Tenant\OrderItem;
use App\Models\Tenant\OrderStatusHistory;
use App\Services\Mcp\ToolProblem;
use App\Services\StoreOrderService;
use App\Support\Money;
use App\Support\OrderLabels;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class GetOrder extends AccountTool
{
    use ShowsOrders;

    protected const SCOPES = ['orders:read'];

    protected const SWITCH = 'orders';

    protected string $name = 'get_order';

    protected string $title = 'Look at an order';

    protected string $description = 'One order: its products, amounts, delivery and history. Names, contact details, address and notes only if you may read customer details. Read only.';

    public function __construct(private readonly StoreOrderService $orders) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Id of an online store from list_sites.')->required(),
            'order_id' => $schema->integer()->description('Order id from list_orders.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'order_id' => ['required', 'integer', 'min:1', 'max:2147483647']];
    }

    protected function run(array $input): array
    {
        $site = $this->site($input);
        if ($site->site_type !== 'ecommerce') {
            throw new ToolProblem('This site is not an online store, so it has no orders.');
        }
        $order = $this->orders->find($this->session()->user, $site, (int) $input['order_id'])['order'];
        $customers = $this->session()->can('orders:customers');
        $money = static fn (int|string|null $minor): string => Money::format($minor, (string) $order->currency);

        return $this->order($order) + [
            'products' => $order->items->map(static fn (OrderItem $i): array => array_filter([
                'product_id' => $i->product_id, 'name' => $i->product_name, 'variant' => $i->variant_title, 'sku' => $i->sku,
                'quantity' => $i->quantity, 'price' => $money($i->unit_price_minor), 'sum' => $money($i->line_total_minor),
            ], static fn (mixed $value): bool => $value !== null && $value !== ''))->all(),
            'amounts' => ['products' => $money($order->subtotal_minor), 'delivery' => $money($order->shipping_minor), 'cash_on_delivery_fee' => $money($order->cod_fee_minor), 'tax_included' => $money($order->tax_minor), 'discount' => $money($order->discount_minor)],
            'delivery' => array_filter(['courier' => $order->courier, 'shipped_at' => $order->shipped_at?->toIso8601String(), 'delivered_at' => $order->delivered_at?->toIso8601String()]
                + ($customers ? ['tracking_number' => $order->tracking_number, 'tracking_url' => $order->tracking_url] : [])),
            // Notes are typed by people and often name the customer.
            'history' => $order->statusHistory->map(static fn (OrderStatusHistory $h): array => array_filter(['status' => OrderLabels::status($h->status), 'at' => (string) $h->created_at,
                'note' => $customers ? $h->note : null]))->values()->all(),
        ] + ($customers ? ['customer' => array_filter([
            'name' => $order->shipping_name ?: $order->customer?->name, 'email' => $order->customer?->email, 'phone' => $order->shipping_phone,
            'address' => $order->shipping_address, 'city' => $order->shipping_city, 'state' => $order->shipping_state,
            'postal_code' => $order->shipping_postal_code, 'country' => $order->shipping_country, 'note' => $order->notes,
        ])] : ['customer' => 'Not shown: you may not read customer details.']);
    }
}
