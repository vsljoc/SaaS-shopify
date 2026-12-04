<?php

declare(strict_types=1);

namespace App\Payments;

use App\Models\Tenant\Order;
use App\Models\Tenant\OrderPayment;

/**
 * One online payment provider (design/notes/PAYMENTS.md §3). Implementations talk to the
 * provider with the store's own keys; nothing here touches the database.
 */
interface PaymentGateway
{
    public function provider(): string;

    /**
     * Starts a payment.
     *
     * @param  array{return: string, cancel: string, callback: string}  $urls
     * @return array{gateway_order_id: string, redirect_url: ?string, client: ?array, payload: array}
     *
     * @throws GatewayException
     */
    public function start(OrderPayment $payment, Order $order, array $urls): array;

    /**
     * Checks a payment after the shopper comes back (callback form or return URL).
     *
     * @return GatewayResult
     *
     * @throws GatewayException
     */
    public function confirm(OrderPayment $payment, array $input): GatewayResult;

    /**
     * Reads a webhook after checking its signature. Null when the event is not about a payment
     * this store tracks.
     *
     * @param  array<string, string>  $headers  lower-case header names
     *
     * @throws GatewayException  on a bad signature
     */
    public function webhook(string $body, array $headers): ?GatewayResult;
}
