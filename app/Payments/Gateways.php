<?php

declare(strict_types=1);

namespace App\Payments;

/** The payment providers the tool knows: what each one needs, and how to talk to it. */
final class Gateways
{
    public const SECRETS = ['api_key', 'api_secret', 'webhook_secret'];

    public const PROVIDERS = [
        'razorpay' => [
            'label' => 'Razorpay',
            'fields' => ['api_key' => 'Key ID', 'api_secret' => 'Key secret', 'webhook_secret' => 'Webhook secret'],
        ],
        'stripe' => [
            'label' => 'Stripe',
            'fields' => ['api_key' => 'Publishable key', 'api_secret' => 'Secret key', 'webhook_secret' => 'Webhook signing secret'],
        ],
        'phonepe' => [
            'label' => 'PhonePe',
            'fields' => ['api_key' => 'Client ID', 'api_secret' => 'Client secret', 'webhook_secret' => 'Webhook password'],
            // Not secret: shown back on the page.
            'extra' => ['client_version' => 'Client version', 'webhook_username' => 'Webhook username'],
        ],
        'paytm' => [
            'label' => 'Paytm',
            // Paytm signs its webhooks with the merchant key, so there is no secret of its own.
            'fields' => ['api_key' => 'Merchant ID', 'api_secret' => 'Merchant key'],
            'extra' => ['website_name' => 'Website name'],
        ],
    ];

    public static function label(string $provider): string
    {
        return self::PROVIDERS[$provider]['label'] ?? ucfirst($provider);
    }

    public static function make(string $provider, string $key, string $secret, ?string $webhook, bool $test, array $extra = []): PaymentGateway
    {
        return match ($provider) {
            'razorpay' => new RazorpayGateway($key, $secret, $webhook),
            'stripe' => new StripeGateway($secret, $webhook),
            'phonepe' => new PhonePeGateway($key, $secret, (string) (($extra['client_version'] ?? '') ?: '1'), $test, isset($extra['webhook_username']) ? (string) $extra['webhook_username'] : null, $webhook),
            'paytm' => new PaytmGateway($key, $secret, $test, (string) ($extra['website_name'] ?? '')),
            default => throw new GatewayException('Unknown payment provider.'),
        };
    }

    /** Test keys in live mode, or the other way round: a payment would be lost or not be real. Null when they fit. */
    public static function wrongMode(string $provider, ?string $key, ?string $secret, bool $test): ?string
    {
        $value = $provider === 'razorpay' ? (string) $key : ($provider === 'stripe' ? (string) $secret : '');
        $other = $test ? '/\A(?:rzp|sk|rk)_live_/' : '/\A(?:rzp|sk|rk)_test_/';

        return preg_match($other, $value) === 1
            ? 'This is a '.($test ? 'live' : 'test').' key, but '.($test ? 'test' : 'live').' mode is chosen. Choose the other mode, or copy the '.($test ? 'test' : 'live').' key.'
            : null;
    }
}
