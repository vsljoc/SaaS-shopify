<?php

declare(strict_types=1);

namespace App\Payments;

/** What the gateway forms say about each provider (resources/views/partials/gateway-form.blade.php). */
final class GatewayCopy
{
    private const COPY = [
        'razorpay' => [
            'about' => 'UPI, cards, netbanking and wallets in rupees. Copy the keys from Account and settings, API keys in your Razorpay dashboard. Saved keys are never shown again.',
            'covers' => 'UPI, cards, netbanking and wallets',
            'mode' => 'Use keys that start with rzp_test in test mode and rzp_live in live mode.',
            'placeholders' => ['api_key' => 'rzp_test_…'],
            'hook' => 'Confirms payments even when a shopper closes the window before coming back to your shop. In Razorpay, open Webhooks, add this address with the events payment.captured and order.paid, and choose a secret.',
            'webhook' => 'The secret you chose when you created the webhook in Razorpay.',
        ],
        'stripe' => [
            'about' => 'Cards, including cards issued outside India. Copy the keys from Developers, API keys in your Stripe dashboard. Saved keys are never shown again.',
            'covers' => 'Cards, including cards issued outside India',
            'mode' => 'Test keys start with pk_test and sk_test; live keys with pk_live and sk_live.',
            'placeholders' => ['api_key' => 'pk_test_…', 'webhook_secret' => 'whsec_…'],
            'hook' => 'In Stripe, open Developers, Webhooks and add an endpoint with this address for the event checkout.session.completed. Paste its signing secret below.',
            'webhook' => 'Shown as the signing secret on the endpoint in Stripe.',
        ],
        'phonepe' => [
            'about' => 'UPI through PhonePe Standard Checkout. Copy the client ID, client secret and client version from Developer settings in your PhonePe business dashboard.',
            'covers' => 'UPI with PhonePe or any UPI app',
            'mode' => 'Test mode uses PhonePe\'s sandbox and its test app; no money moves.',
            'placeholders' => [],
            'hook' => 'In the PhonePe dashboard, add this address as the webhook for the event checkout.order.completed, with a username and password you choose. Enter the same two below.',
            'webhook' => 'The password you chose for the webhook in PhonePe.',
            // Not secret: shown, and posted as client_version / webhook_username.
            'extra' => [
                'client_version' => ['label' => 'Client version', 'hint' => 'Shown next to the client ID in PhonePe, usually 1.', 'maxlength' => 10, 'inputmode' => 'numeric', 'where' => 'keys', 'style' => 'max-width:160px'],
                'webhook_username' => ['label' => 'Webhook username', 'hint' => 'The username you chose for the webhook in PhonePe.', 'maxlength' => 100, 'inputmode' => null, 'where' => 'hook', 'style' => ''],
            ],
        ],
        'paytm' => [
            'about' => 'UPI, cards, netbanking and the Paytm wallet. Copy the merchant ID and merchant key from Developer settings, API keys in your Paytm business dashboard. Saved keys are never shown again.',
            'covers' => 'UPI, cards, netbanking and the Paytm wallet',
            'mode' => 'Paytm has one pair of keys for test and another for live. Test mode uses its test site; no money moves.',
            'placeholders' => [],
            'hook' => 'In the Paytm dashboard, open Developer settings, Webhook URL and add this address for payment notifications. Paytm signs them with your merchant key.',
            'webhook' => '',
            'extra' => [
                'website_name' => ['label' => 'Website name', 'hint' => 'Leave it empty unless Paytm gave you one of your own.', 'maxlength' => 30, 'inputmode' => null, 'where' => 'keys', 'style' => 'max-width:240px'],
            ],
        ],
    ];

    private const OTHER = ['about' => 'Saved keys are never shown again.', 'covers' => 'Online payments', 'mode' => '', 'placeholders' => [], 'hook' => 'Add this address as the webhook in the gateway\'s dashboard.', 'webhook' => 'The secret you chose for the webhook.'];

    /** @return array<string, mixed> */
    public static function for(string $provider): array
    {
        return self::COPY[$provider] ?? self::OTHER;
    }
}
