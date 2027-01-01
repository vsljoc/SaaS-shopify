<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Payments\Gateways;
use App\Payments\PaytmChecksum;
use PHPUnit\Framework\TestCase;

final class PaytmChecksumTest extends TestCase
{
    private const KEY = 'abcdefgh12345678';

    public function test_it_signs_the_way_paytm_checks(): void
    {
        // Worked out by hand from Paytm's published library: sorted values, "|", salt, SHA-256, AES-128-CBC.
        $plain = hash('sha256', '100.00|ORD1|TXN|salt').'salt';
        $expected = openssl_encrypt($plain, 'AES-128-CBC', self::KEY, 0, '@@@@&&&&####$$$$');
        $this->assertSame($expected, PaytmChecksum::sign(['STATUS' => 'TXN', 'AMOUNT' => '100.00', 'ORDERID' => 'ORD1'], self::KEY, 'salt'));
    }

    public function test_a_changed_value_another_key_or_rubbish_is_refused(): void
    {
        $sign = PaytmChecksum::sign(['ORDERID' => 'ORD1', 'TXNAMOUNT' => '100.00'], self::KEY);
        $this->assertTrue(PaytmChecksum::verify(['TXNAMOUNT' => '100.00', 'ORDERID' => 'ORD1', 'CHECKSUMHASH' => $sign], self::KEY, $sign));
        $this->assertFalse(PaytmChecksum::verify(['ORDERID' => 'ORD1', 'TXNAMOUNT' => '1.00'], self::KEY, $sign));
        $this->assertFalse(PaytmChecksum::verify(['ORDERID' => 'ORD1', 'TXNAMOUNT' => '100.00'], 'zzzzzzzz12345678', $sign));
        $this->assertFalse(PaytmChecksum::verify(['ORDERID' => 'ORD1'], self::KEY, 'rubbish'));
    }

    public function test_keys_of_the_other_mode_are_noticed(): void
    {
        $this->assertNotNull(Gateways::wrongMode('razorpay', 'rzp_test_a', 'x', false));
        $this->assertNotNull(Gateways::wrongMode('stripe', 'pk', 'sk_live_a', true));
        $this->assertNull(Gateways::wrongMode('razorpay', 'rzp_live_a', 'x', false));
        $this->assertNull(Gateways::wrongMode('paytm', 'MID', 'x', false));
    }
}
