<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Billing\PlatformWebhookSignatures;
use PHPUnit\Framework\TestCase;

class PlatformWebhookSignaturesTest extends TestCase
{
    public function test_razorpay_checks_exact_raw_bytes_and_secret(): void
    {
        $body = '{"id":"evt_1","amount":100}';
        $signature = hash_hmac('sha256', $body, 'webhook-secret');
        $this->assertTrue(PlatformWebhookSignatures::razorpay($body, $signature, 'webhook-secret'));
        $this->assertFalse(PlatformWebhookSignatures::razorpay($body.' ', $signature, 'webhook-secret'));
        $this->assertFalse(PlatformWebhookSignatures::razorpay($body, $signature, ''));
    }

    public function test_stripe_checks_timestamp_and_v1_signature(): void
    {
        $body = '{"id":"evt_1"}';
        $timestamp = 1796010000;
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'stripe-secret');
        $header = 't='.$timestamp.',v1='.$signature.',v0=ignored';
        $this->assertTrue(PlatformWebhookSignatures::stripe($body, $header, 'stripe-secret', $timestamp + 10));
        $this->assertFalse(PlatformWebhookSignatures::stripe($body.' ', $header, 'stripe-secret', $timestamp + 10));
        $this->assertFalse(PlatformWebhookSignatures::stripe($body, $header, 'stripe-secret', $timestamp + 301));
        $this->assertFalse(PlatformWebhookSignatures::stripe($body, $header, '', $timestamp));
    }
}
