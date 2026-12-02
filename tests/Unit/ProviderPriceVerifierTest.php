<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Billing\ProviderPriceVerifier;
use App\Models\BillingCheckoutIntent;
use App\Models\BillingProviderPrice;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ProviderPriceVerifierTest extends TestCase
{
    public function test_stripe_price_must_match_exact_checkout_snapshot(): void
    {
        config()->set('platform_billing.stripe.secret_key', 'test-secret');
        $intent = $this->intent('stripe', 'USD', 'monthly', 1299);
        $mapping = $this->mapping('stripe', 'USD', 'monthly', 'price_12345');
        Http::fake(['api.stripe.com/*' => Http::response([
            'id' => 'price_12345', 'currency' => 'usd', 'unit_amount' => 1299,
            'active' => true, 'type' => 'recurring', 'billing_scheme' => 'per_unit',
            'recurring' => ['interval' => 'month', 'interval_count' => 1],
        ])]);

        app(ProviderPriceVerifier::class)->verify($intent, $mapping);
        Http::assertSentCount(1);

        $intent->amount_minor = 1300;
        $this->expectException(RuntimeException::class);
        app(ProviderPriceVerifier::class)->verify($intent, $mapping);
    }

    public function test_razorpay_plan_must_match_exact_checkout_snapshot(): void
    {
        config()->set('platform_billing.razorpay.key_id', 'test-id');
        config()->set('platform_billing.razorpay.key_secret', 'test-secret');
        $intent = $this->intent('razorpay', 'INR', 'annual', 159900);
        $mapping = $this->mapping('razorpay', 'INR', 'annual', 'plan_12345');
        Http::fakeSequence('api.razorpay.com/*')->push([
            'id' => 'plan_12345', 'entity' => 'plan', 'period' => 'yearly', 'interval' => 1,
            'item' => ['currency' => 'INR', 'amount' => 159900],
        ])->push([
            'id' => 'plan_12345', 'entity' => 'plan', 'period' => 'yearly', 'interval' => 1,
            'item' => ['currency' => 'INR', 'amount' => 159800],
        ]);

        app(ProviderPriceVerifier::class)->verify($intent, $mapping);
        Http::assertSentCount(1);
        $this->expectException(RuntimeException::class);
        app(ProviderPriceVerifier::class)->verify($intent, $mapping);
    }

    public function test_missing_credentials_fail_before_any_network_request(): void
    {
        config()->set('platform_billing.stripe.secret_key', null);
        Http::fake();
        try {
            app(ProviderPriceVerifier::class)->verify(
                $this->intent('stripe', 'USD', 'monthly', 1299),
                $this->mapping('stripe', 'USD', 'monthly', 'price_12345'),
            );
            $this->fail('Missing credentials must fail closed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Stripe credentials are unavailable.', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_wrong_provider_identifier_is_rejected_before_network_request(): void
    {
        config()->set('platform_billing.stripe.secret_key', 'test-secret');
        Http::fake();
        $this->expectException(RuntimeException::class);
        try {
            app(ProviderPriceVerifier::class)->verify(
                $this->intent('stripe', 'USD', 'monthly', 1299),
                $this->mapping('stripe', 'USD', 'monthly', 'plan_12345'),
            );
        } finally {
            Http::assertNothingSent();
        }
    }

    private function intent(string $provider, string $currency, string $interval, int $amount): BillingCheckoutIntent
    {
        return new BillingCheckoutIntent([
            'plan_id' => '11111111-1111-4111-8111-111111111111',
            'provider' => $provider, 'currency' => $currency,
            'interval' => $interval, 'amount_minor' => $amount,
        ]);
    }

    private function mapping(string $provider, string $currency, string $interval, string $id): BillingProviderPrice
    {
        return new BillingProviderPrice([
            'plan_id' => '11111111-1111-4111-8111-111111111111',
            'provider' => $provider, 'currency' => $currency,
            'interval' => $interval, 'provider_price_id' => $id,
        ]);
    }
}
