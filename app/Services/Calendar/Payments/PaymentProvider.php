<?php

declare(strict_types=1);

namespace App\Services\Calendar\Payments;

use App\Models\Calendar\BookingPayment;

/** A hosted checkout on the workspace's own payment account. */
interface PaymentProvider
{
    /** Checks the keys work. Returns a label for the account, or throws a ValidationException. */
    public function verify(array $credentials): string;

    /** @return array{ref:string, url:string} */
    public function createCheckout(array $credentials, BookingPayment $payment, array $info): array;

    /** Asks the provider directly. Null while unpaid. @return array{payment_ref:string, amount:int, currency:string}|null */
    public function paidStatus(array $credentials, BookingPayment $payment): ?array;

    /**
     * Checks the signature and reads the event. Throws PaymentSignatureException when the signature is wrong.
     *
     * @return array{event_id:string, type:string, paid:?array{checkout_ref:string, payment_ref:string, amount:int, currency:string}}
     */
    public function readWebhook(array $credentials, string $body, array $headers): array;

    /** Full refund. Returns the provider's refund id. Safe to repeat. */
    public function refund(array $credentials, BookingPayment $payment): string;

    /** Webhook events to choose in the provider's dashboard. */
    public function webhookEvents(): array;

    /** Credential fields the owner fills in: name => label. */
    public function fields(): array;

    public function isLive(array $credentials): bool;
}
