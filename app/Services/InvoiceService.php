<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant\Order;
use App\Support\Gst;
use Illuminate\Support\Facades\DB;

/**
 * The invoice of a store's order. Its number is given once, without gaps, when the invoice is first opened, and the
 * seller is written down with it, so an old invoice never changes. Call inside the store's tenant context.
 */
final class InvoiceService
{
    private const COUNTER = 'invoice_counter';

    public function __construct(private readonly SiteBusiness $business) {}

    /** An invoice exists once the goods are paid for or on their way, and the store says who it is. */
    public function possible(Order $order): bool
    {
        return $order->invoice_number !== null || (! in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED], true)
            && ($order->payment_status === Order::PAYMENT_PAID || in_array($order->status, [Order::STATUS_SHIPPED, Order::STATUS_OUT_FOR_DELIVERY, Order::STATUS_DELIVERED], true))
            && \App\Site\Policies::missing($this->business->current()) === []);
    }

    /** @return array<string, mixed> for storefront.orders.invoice */
    public function of(Order $order): array
    {
        abort_unless($this->possible($order), 404);
        if ($order->invoice_number === null) {
            $order = $this->number($order);
        }
        $order->loadMissing('items');
        $seller = $order->invoice_seller;
        $gstin = (string) ($seller['gstin'] ?? '');
        $same = $gstin !== '' && Gst::sameState($gstin, $order->shipping_state);
        $extra = (int) $order->shipping_minor + (int) $order->cod_fee_minor;

        return [
            'order' => $order, 'seller' => $seller, 'extra' => $extra, 'extraTax' => max(0, (int) $order->tax_minor - (int) $order->items->sum('tax_minor')),
            'taxes' => $order->tax_minor > 0 ? Gst::split((int) $order->tax_minor, $same) : [], 'title' => $gstin !== '' && $order->tax_minor > 0 ? 'Tax invoice' : 'Invoice',
        ];
    }

    private function number(Order $order): Order
    {
        return DB::connection('tenant')->transaction(function () use ($order): Order {
            $db = DB::connection('tenant');
            $db->table('site_settings')->insertOrIgnore(['key' => self::COUNTER, 'value' => '{}']);
            $row = $db->table('site_settings')->where('key', self::COUNTER)->lockForUpdate()->value('value');
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->invoice_number !== null) {
                return $order;
            }
            $counts = is_string($row) ? (array) json_decode($row, true) : (array) $row;
            $today = now()->local();
            $from = $today->month >= 4 ? $today->year : $today->year - 1; // the Indian financial year
            $year = substr((string) $from, 2).'-'.substr((string) ($from + 1), 2);
            $counts[$year] = (int) ($counts[$year] ?? 0) + 1;
            $db->table('site_settings')->where('key', self::COUNTER)->update(['value' => json_encode($counts, JSON_THROW_ON_ERROR)]);
            $who = $this->business->current();
            $order->forceFill([
                'invoice_number' => 'INV/'.$year.'/'.str_pad((string) $counts[$year], 5, '0', STR_PAD_LEFT), 'invoiced_at' => now(),
                'invoice_seller' => array_intersect_key($who, array_flip(['legal_name', 'address', 'email', 'phone'])) + ['gstin' => SiteBusiness::taxRate($who) !== null ? $who['gstin'] : null],
            ])->save();

            return $order;
        });
    }
}
