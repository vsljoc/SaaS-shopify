<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Checkout\OrderTax;
use App\Support\Gst;
use PHPUnit\Framework\TestCase;

final class OrderTaxTest extends TestCase
{
    public function test_the_tax_is_inside_the_price_and_the_discount_is_shared_without_losing_a_paisa(): void
    {
        $this->assertSame(1800, Gst::inside(11800, 1800));
        $all = OrderTax::share(['a' => ['minor' => 11800, 'rate' => 1800], 'b' => ['minor' => 10500, 'rate' => 500], 'c' => ['minor' => 333, 'rate' => 0]], 1001, 1180);
        $this->assertSame(1001, array_sum(array_column($all['lines'], 'discount')));
        $this->assertSame(0, $all['lines']['c']['tax']);
        // Delivery is taxed like the highest rate.
        $this->assertSame(array_sum(array_column($all['lines'], 'tax')) + 180, $all['tax']);
        $this->assertSame(0, OrderTax::share([], 0, 0)['tax']);
    }

    public function test_the_tax_is_split_inside_one_state_only(): void
    {
        $this->assertTrue(Gst::sameState('27ABCDE1234F1Z5', 'Maharashtra'));
        $this->assertTrue(Gst::sameState('01ABCDE1234F1Z5', 'Jammu & Kashmir'));
        $this->assertFalse(Gst::sameState('27ABCDE1234F1Z5', 'Goa'));
        $this->assertSame(['CGST' => 50, 'SGST' => 51], Gst::split(101, true));
        $this->assertSame(['IGST' => 101], Gst::split(101, false));
        $this->assertSame('0.25%', Gst::percent(25));
        $this->assertSame('18%', Gst::percent(1800));
    }
}
