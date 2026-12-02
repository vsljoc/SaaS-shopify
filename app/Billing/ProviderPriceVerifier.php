<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\BillingCheckoutIntent;
use App\Models\BillingProviderPrice;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ProviderPriceVerifier
{
    public function verify(BillingCheckoutIntent $intent, BillingProviderPrice $mapping): void
    {
        $expectedPrefix = match ($intent->provider) {
            'stripe' => 'price_',
            'razorpay' => 'plan_',
            default => throw new RuntimeException('Unsupported payment provider.'),
        };
        if ($mapping->plan_id !== $intent->plan_id
            || $mapping->currency !== $intent->currency
            || $mapping->interval !== $intent->interval
            || $mapping->provider !== $intent->provider
            || ! in_array($intent->interval, ['monthly', 'annual'], true)
            || ! preg_match('/\A'.preg_quote($expectedPrefix, '/').'[A-Za-z0-9]{4,110}\z/', $mapping->provider_price_id)) {
            throw new RuntimeException('Provider price mapping does not match checkout intent.');
        }

        $price = match ($intent->provider) {
            'stripe' => $this->stripePrice($mapping->provider_price_id),
            'razorpay' => $this->razorpayPlan($mapping->provider_price_id),
            default => throw new RuntimeException('Unsupported payment provider.'),
        };

        $period = $intent->interval === 'monthly' ? 'month' : 'year';
        $valid = $price['id'] === $mapping->provider_price_id
            && $price['currency'] === $intent->currency
            && $price['amount_minor'] === $intent->amount_minor
            && $price['period'] === $period
            && $price['interval_count'] === 1
            && $price['active'];
        if (! $valid) {
            throw new RuntimeException('Provider price differs from checkout intent.');
        }
    }

    private function stripePrice(string $id): array
    {
        $key = config('platform_billing.stripe.secret_key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Stripe credentials are unavailable.');
        }
        $response = Http::withToken($key)->timeout(10)->get('https://api.stripe.com/v1/prices/'.$id);
        if (! $response->successful()) {
            throw new RuntimeException('Stripe price lookup failed.');
        }
        $data = $response->json();
        return [
            'id' => $data['id'] ?? null,
            'currency' => strtoupper((string) ($data['currency'] ?? '')),
            'amount_minor' => $data['unit_amount'] ?? null,
            'period' => $data['recurring']['interval'] ?? null,
            'interval_count' => $data['recurring']['interval_count'] ?? null,
            'active' => ($data['active'] ?? false) === true
                && ($data['type'] ?? null) === 'recurring'
                && ($data['billing_scheme'] ?? null) === 'per_unit',
        ];
    }

    private function razorpayPlan(string $id): array
    {
        $keyId = config('platform_billing.razorpay.key_id');
        $secret = config('platform_billing.razorpay.key_secret');
        if (! is_string($keyId) || $keyId === '' || ! is_string($secret) || $secret === '') {
            throw new RuntimeException('Razorpay credentials are unavailable.');
        }
        $response = Http::withBasicAuth($keyId, $secret)->timeout(10)
            ->get('https://api.razorpay.com/v1/plans/'.$id);
        if (! $response->successful()) {
            throw new RuntimeException('Razorpay plan lookup failed.');
        }
        $data = $response->json();
        return [
            'id' => $data['id'] ?? null,
            'currency' => strtoupper((string) ($data['item']['currency'] ?? '')),
            'amount_minor' => $data['item']['amount'] ?? null,
            'period' => ($data['period'] ?? null) === 'monthly' ? 'month'
                : (($data['period'] ?? null) === 'yearly' ? 'year' : null),
            'interval_count' => $data['interval'] ?? null,
            'active' => ($data['entity'] ?? null) === 'plan',
        ];
    }
}
