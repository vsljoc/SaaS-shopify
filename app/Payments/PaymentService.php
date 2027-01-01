<?php

declare(strict_types=1);

namespace App\Payments;

use App\Models\Tenant\Order;
use App\Models\Tenant\OrderPayment;
use App\Models\Tenant\PaymentGatewaySetting;
use App\Repositories\StoreOrderRepository;
use App\Services\OrderNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Online payments for the current store (design/notes/PAYMENTS.md §3). Runs inside the store's
 * tenant context (storefront and webhook requests). Every way an order becomes paid goes through
 * markPaid(), which locks the order, checks amount and currency and does nothing the second time.
 */
class PaymentService
{
    public function __construct(private readonly StoreOrderRepository $orders) {}

    /**
     * Gateways the store has switched on with their keys saved, in a fixed order.
     *
     * @return array<string, PaymentGatewaySetting>
     */
    public function activeSettings(): array
    {
        $rows = PaymentGatewaySetting::query()->where('is_active', true)->get()->keyBy('provider');
        $out = [];
        foreach (Order::ONLINE_METHODS as $provider) {
            $row = $rows->get($provider);
            if ($row && filled($row->api_key) && filled($row->api_secret)) {
                $out[$provider] = $row;
            }
        }

        return $out;
    }

    /** @throws GatewayException when the provider is not switched on */
    public function gateway(string $provider): PaymentGateway
    {
        $setting = $this->activeSettings()[$provider] ?? throw new GatewayException('This way of paying is not available right now.');

        return self::make($setting);
    }

    /** A gateway for a settings row, active or not (webhooks still arrive after a switch-off). */
    public static function make(PaymentGatewaySetting $setting): PaymentGateway
    {
        $extra = is_array($setting->extra) ? $setting->extra : [];

        return match ($setting->provider) {
            'razorpay' => new RazorpayGateway((string) $setting->api_key, (string) $setting->api_secret, $setting->webhook_secret),
            'stripe' => new StripeGateway((string) $setting->api_secret, $setting->webhook_secret),
            'phonepe' => new PhonePeGateway(
                (string) $setting->api_key, (string) $setting->api_secret, (string) ($extra['client_version'] ?? '1'),
                (bool) $setting->is_test_mode, isset($extra['webhook_username']) ? (string) $extra['webhook_username'] : null, $setting->webhook_secret,
            ),
            default => throw new GatewayException('Unknown payment provider.'),
        };
    }

    /**
     * Starts (or restarts) paying an order with a provider.
     *
     * @param  array{return: string, cancel: string, callback: string}  $urls
     * @return array{payment: OrderPayment, redirect_url: ?string, client: ?array}
     *
     * @throws GatewayException
     */
    public function start(Order $order, string $provider, array $urls): array
    {
        if (! $order->awaitsPayment()) {
            throw new GatewayException('This order does not need paying.');
        }
        $setting = $this->activeSettings()[$provider] ?? throw new GatewayException('This way of paying is not available right now.');
        // Reloading the pay page reuses an attempt from the last 30 minutes instead of opening a new one.
        $recent = OrderPayment::query()->where('order_id', $order->id)->where('provider', $provider)
            ->where('status', OrderPayment::STATUS_CREATED)->whereNotNull('gateway_order_id')
            ->where('amount_minor', (int) $order->total_minor)->where('created_at', '>=', now()->subMinutes(30))
            ->orderByDesc('id')->first();
        if ($recent && (isset($recent->payload['client']) || isset($recent->payload['redirect_url']))) {
            return ['payment' => $recent, 'redirect_url' => $recent->payload['redirect_url'] ?? null, 'client' => $recent->payload['client'] ?? null];
        }
        $gateway = self::make($setting);
        $order->loadMissing('customer');

        $payment = OrderPayment::query()->create([
            'order_id' => $order->id, 'provider' => $provider, 'mode' => $setting->is_test_mode ? 'test' : 'live',
            'amount_minor' => (int) $order->total_minor, 'currency' => (string) ($order->currency ?: 'INR'),
            'status' => OrderPayment::STATUS_CREATED,
        ]);
        try {
            $started = $gateway->start($payment, $order, $urls);
        } catch (GatewayException $failure) {
            $payment->update(['status' => OrderPayment::STATUS_FAILED, 'error' => mb_substr($failure->getMessage(), 0, 300)]);
            throw $failure;
        }
        $payment->update(['gateway_order_id' => $started['gateway_order_id'], 'payload' => $started['payload'] + array_filter(['client' => $started['client'], 'redirect_url' => $started['redirect_url']])]);
        if ($order->payment_method !== $provider) {
            $order->update(['payment_method' => $provider, 'payment_provider' => $provider]);
        }

        return ['payment' => $payment, 'redirect_url' => $started['redirect_url'], 'client' => $started['client']];
    }

    /**
     * The shopper is back from the provider: confirm the latest payment of the order.
     *
     * @throws GatewayException
     */
    public function confirm(Order $order, string $provider, array $input): OrderPayment
    {
        $payment = OrderPayment::query()->where('order_id', $order->id)->where('provider', $provider)
            ->whereNotNull('gateway_order_id')->orderByDesc('id')->first()
            ?? throw new GatewayException('There is no payment to confirm for this order.');
        if ($payment->status === OrderPayment::STATUS_PAID) {
            return $payment;
        }
        $setting = PaymentGatewaySetting::query()->where('provider', $provider)->first() ?? throw new GatewayException('This way of paying is not available right now.');
        $result = self::make($setting)->confirm($payment, $input);

        return $this->apply($payment, $result);
    }

    /**
     * A webhook from a provider. Returns false when the signature is wrong (the caller answers
     * 400), true otherwise, including events this store does not track.
     */
    public function webhook(string $provider, string $body, array $headers): bool
    {
        $setting = PaymentGatewaySetting::query()->where('provider', $provider)->first();
        if (! $setting) {
            return false;
        }
        try {
            $result = self::make($setting)->webhook($body, $headers);
        } catch (GatewayException) {
            return false;
        }
        if ($result === null) {
            return true;
        }
        $payment = OrderPayment::query()->where('provider', $provider)->where('gateway_order_id', $result->gatewayOrderId)->first();
        if ($payment) {
            $this->apply($payment, $result);
        }

        return true;
    }

    /** Marks the payment (and its order) paid or failed from a provider's answer. */
    public function apply(OrderPayment $payment, GatewayResult $result): OrderPayment
    {
        if ($result->paid) {
            $this->markPaid($payment, $result);
        } elseif ($result->failed && $payment->status === OrderPayment::STATUS_CREATED) {
            $payment->update(['status' => OrderPayment::STATUS_FAILED, 'error' => mb_substr((string) $result->error, 0, 300), 'payload' => $result->payload + $payment->payload]);
        }

        return $payment->refresh();
    }

    private function markPaid(OrderPayment $payment, GatewayResult $result): void
    {
        $paid = DB::connection('tenant')->transaction(function () use ($payment, $result): ?Order {
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $locked = OrderPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->status === OrderPayment::STATUS_PAID) {
                return null;
            }
            if ($result->amountMinor !== null && $result->amountMinor !== $locked->amount_minor
                || $result->currency !== null && strtoupper($result->currency) !== strtoupper($locked->currency)) {
                Log::warning('Payment amount or currency does not match the order', ['payment' => $locked->id, 'provider' => $locked->provider]);
                $locked->update(['status' => OrderPayment::STATUS_FAILED, 'error' => 'The amount paid does not match the order. Contact the store.']);

                return null;
            }
            $locked->update([
                'status' => OrderPayment::STATUS_PAID, 'gateway_payment_id' => $result->paymentId,
                'error' => null, 'payload' => $result->payload + $locked->payload,
            ]);
            if ($order->payment_status === Order::PAYMENT_PAID) {
                return null;
            }
            $label = Order::PROVIDER_LABELS[$locked->provider] ?? ucfirst($locked->provider);
            $order->update([
                'payment_status' => Order::PAYMENT_PAID, 'paid_at' => now(), 'payment_reference' => $result->paymentId,
                'payment_method' => $locked->provider, 'payment_provider' => $locked->provider,
            ]);
            if ($order->status === Order::STATUS_PENDING) {
                $order->update(['status' => Order::STATUS_CONFIRMED]);
                $order->addStatusEntry(Order::STATUS_CONFIRMED, 'Payment received ('.$label.')');
            } elseif ($order->status === Order::STATUS_CANCELLED) {
                // Paid after the order lapsed: keep it cancelled and flag it for a refund.
                $order->addStatusEntry(Order::STATUS_CANCELLED, 'Payment received ('.$label.') after the order was cancelled. Refund it from the '.$label.' dashboard.');
            } else {
                $order->addStatusEntry((string) $order->status, 'Payment received ('.$label.')');
            }

            return $order;
        });
        if ($paid !== null) {
            app(OrderNotices::class)->placed($paid);
        }
    }

    /** The shopper gives up on paying: the order is cancelled and its stock goes back. */
    public function cancelUnpaid(Order $order, string $note = 'Cancelled before payment'): void
    {
        DB::connection('tenant')->transaction(function () use ($order, $note): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->awaitsPayment() || $locked->status !== Order::STATUS_PENDING) {
                return;
            }
            $locked->update(['status' => Order::STATUS_CANCELLED]);
            $locked->addStatusEntry(Order::STATUS_CANCELLED, $note);
            OrderPayment::query()->where('order_id', $locked->id)->where('status', OrderPayment::STATUS_CREATED)->update(['status' => OrderPayment::STATUS_CANCELLED]);
            $this->orders->restock($locked);
        });
    }

    /** Switches an unpaid online order to cash on delivery (when the store offers it). */
    public function switchToCod(Order $order, int $codFee): void
    {
        $changed = DB::connection('tenant')->transaction(function () use ($order, $codFee): ?Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->awaitsPayment() || $locked->status !== Order::STATUS_PENDING) {
                return null;
            }
            $locked->update([
                'payment_method' => 'cod', 'payment_provider' => 'cod', 'cod_fee_minor' => $codFee,
                'total_minor' => (int) $locked->subtotal_minor + (int) $locked->shipping_minor + $codFee,
            ]);
            $locked->addStatusEntry(Order::STATUS_PENDING, 'Payment changed to cash on delivery');
            OrderPayment::query()->where('order_id', $locked->id)->where('status', OrderPayment::STATUS_CREATED)->update(['status' => OrderPayment::STATUS_CANCELLED]);

            return $locked;
        });
        if ($changed !== null) {
            app(OrderNotices::class)->placed($changed);
        }
    }
}
