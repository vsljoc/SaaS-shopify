<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * One online payment provider (design/notes/PAYMENTS.md §3). Implementations talk to the provider with the keys of a
 * store, or of the platform; nothing here touches the database.
 */
interface PaymentGateway
{
    public function provider(): string;

    /**
     * Starts a payment. The buyer goes on in one of three ways: a page to open (redirect_url), a form to post (form),
     * or a window on our own page (client).
     *
     * @param  array{return: string, cancel: string, callback: string}  $urls
     * @return array{gateway_order_id: string, redirect_url: ?string, client: ?array, form?: ?array{action: string, fields: array<string, string>}, payload: array}
     *
     * @throws GatewayException
     */
    public function start(PaymentRequest $payment, array $urls): array;

    /**
     * Checks a payment after the shopper comes back (callback form or return URL).
     *
     * @throws GatewayException
     */
    public function confirm(PaymentRequest $payment, array $input): GatewayResult;

    /**
     * Reads a webhook after checking its signature. Null when the event is not about a payment
     * this store tracks.
     *
     * @param  array<string, string>  $headers  lower-case header names
     *
     * @throws GatewayException  on a bad signature
     */
    public function webhook(string $body, array $headers): ?GatewayResult;

    /**
     * Gives the whole amount back. Asking twice with one $reference refunds once. Returns the provider's refund number.
     *
     * @throws GatewayException
     */
    public function refund(PaymentRequest $payment, string $paymentId, string $reference): string;

    /**
     * Asks the provider whether it knows these keys. No money moves.
     *
     * @throws GatewayException with the reason when it does not
     */
    public function check(): void;
}
