<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant\Coupon;
use App\Models\Tenant\Order;
use Illuminate\Support\Carbon;
use Tests\Concerns\MakesStores;
use Tests\TestCase;

/** Business details, legal pages, the time zone, GST, invoices and coupons of a store. */
final class StoreMoneyTest extends TestCase
{
    use MakesStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStores();
    }

    public function test_business_details_make_the_legal_pages_and_the_time_zone(): void
    {
        $store = $this->site('varnam-legal');
        $this->get($this->host($store).'/refund-policy')->assertNotFound();
        $url = $this->tool($store, '/business');
        $this->get($url)->assertOk()->assertSee('Waiting');
        $this->put($url, $this->business(['gst_on' => '1']))->assertSessionHasErrors('gstin');
        $this->put($url, $this->business(['timezone' => 'Mars/Base']))->assertSessionHasErrors('timezone');
        $this->put($url, $this->business(['timezone' => 'Asia/Tokyo']))->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('/refund-policy');
        $this->assertSame('Asia/Tokyo', $store->refresh()->timezone);

        $this->get($this->host($store).'/refund-policy')->assertOk()->assertSee('within 10 days')->assertSee('Varnam Textiles');
        $this->get($this->host($store).'/shipping-policy')->assertOk()->assertSee('within 5 days');
        $this->get($this->host($store).'/')->assertOk()->assertSee('/privacy-policy', false);
        $this->get($this->host($store).'/sitemap.xml')->assertSee('/terms<', false);

        // 20:00 UTC is the next morning in Tokyo.
        $this->in($store, fn () => Order::query()->forceCreate(['customer_id' => \App\Models\Tenant\Customer::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'correct-horse-9'])->id, 'order_number' => 'ORD-ZONE', 'status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cod', 'total_minor' => 100,
            'shipping_name' => 'A', 'created_at' => '2026-12-20 20:00:00', 'updated_at' => '2026-12-20 20:00:00']));
        $this->get($this->tool($store, '/orders'))->assertOk()->assertSee('21 Dec, 05:00');

        $this->actingAs($this->person())->get('http://127.0.0.1/sites/'.$store->id.'/business')->assertForbidden();
    }

    public function test_gst_is_inside_the_price_and_the_invoice_keeps_its_number_and_seller(): void
    {
        $store = $this->site('varnam-gst');
        $this->put($this->tool($store, '/business'), $this->business(['gst_on' => '1', 'gstin' => '27abcde1234f1z5']))->assertSessionHasNoErrors();
        $a = $this->product($store, 'Lamp', 11800);
        $b = $this->product($store, 'Book', 10500, 10, ['tax_rate' => 500, 'hsn_code' => '4901']);
        $this->shopper($store);
        foreach ([$a, $b] as $p) {
            $this->post($this->host($store).'/cart/add', ['product_id' => $p->id, 'quantity' => 1]);
        }
        $quote = $this->getJson($this->host($store).'/checkout/quote?state=Maharashtra&pincode=411001&method=cod')->assertOk()->json();
        $this->assertSame(22300 + $quote['shipping'] + $quote['cod_fee'], $quote['total']);
        $this->post($this->host($store).'/checkout', $this->address())->assertSessionHasNoErrors();
        $order = $this->in($store, fn () => Order::query()->with('items')->sole());
        $this->assertSame([1800, 500], $order->items->sortBy('id')->pluck('tax_minor')->map(fn ($m) => (int) $m)->all());
        $this->assertSame($quote['tax'], (int) $order->tax_minor);
        $this->assertSame('4901', $order->items->firstWhere('product_id', $b->id)->hsn_code);

        $page = $this->host($store).'/account/orders/'.$order->order_number;
        $this->get($page.'/invoice')->assertNotFound();
        $this->in($store, fn () => Order::query()->whereKey($order->id)->update(['status' => 'delivered']));
        $this->get($page)->assertOk()->assertSee('Invoice')->assertSee('GST included');
        $this->get($page.'/invoice')->assertOk()->assertSee('Tax invoice')->assertSee('CGST')->assertSee('27ABCDE1234F1Z5')->assertSee('/00001');
        $this->put($this->tool($store, '/business'), $this->business(['legal_name' => 'Another Name']))->assertSessionHasNoErrors();
        $this->get($this->tool($store, '/orders/'.$order->id.'/invoice'))->assertOk()->assertSee('Varnam Textiles')->assertSee('/00001')->assertDontSee('Another Name');
    }

    public function test_coupons_take_off_what_they_say_and_keep_their_limits(): void
    {
        $store = $this->site('varnam-coupon');
        $url = $this->tool($store, '/coupons');
        $this->post($url, ['code' => 'x', 'kind' => 'percent'])->assertSessionHasErrors(['code', 'percent']);
        $this->post($url, ['code' => 'welcome 10', 'kind' => 'percent', 'percent' => '10', 'max' => '1,000', 'min_order' => '500', 'max_uses' => '1'])->assertSessionHasNoErrors();
        $this->post($url, ['code' => 'WELCOME10', 'kind' => 'shipping'])->assertSessionHasErrors('code');
        $this->post($url, ['code' => 'OLD', 'kind' => 'amount', 'amount' => '100', 'ends_on' => '2020-01-01'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('WELCOME10')->assertSee('10% off');

        $product = $this->product($store, 'Table runner', 185000);
        $this->shopper($store);
        $this->post($this->host($store).'/cart/add', ['product_id' => $product->id, 'quantity' => 1]);
        $this->get($this->host($store).'/checkout')->assertOk()->assertSee('Discount code');
        $ask = fn (string $code) => $this->getJson($this->host($store).'/checkout/quote?state=Maharashtra&pincode=411001&method=cod&coupon='.$code)->json();
        $this->assertSame([18500, null], [$ask('welcome10')['discount'], $ask('welcome10')['coupon_problem']]);
        $this->assertSame('This code is no longer valid.', $ask('OLD')['coupon_problem']);
        $this->assertStringContainsString('don’t know', $ask('NOPE')['coupon_problem']);

        $this->post($this->host($store).'/checkout', $this->address(['coupon' => 'NOPE']))->assertRedirect($this->host($store).'/checkout')->assertSessionHasErrors('coupon');
        $this->post($this->host($store).'/checkout', $this->address(['coupon' => 'welcome10']))->assertSessionHasNoErrors();
        $order = $this->in($store, fn () => Order::query()->sole());
        $this->assertSame(['WELCOME10', 18500], [$order->coupon_code, $order->discount_minor]);
        $this->assertSame(185000 - 18500 + $order->shipping_minor + $order->cod_fee_minor, (int) $order->total_minor);

        // Used up; a cancelled order gives it back.
        $this->post($this->host($store).'/cart/add', ['product_id' => $product->id, 'quantity' => 1]);
        $this->assertSame('This code has been used up.', $ask('WELCOME10')['coupon_problem']);
        $this->in($store, fn () => Order::query()->update(['status' => 'cancelled']));
        $this->assertNull($ask('WELCOME10')['coupon_problem']);
        $id = $this->in($store, fn () => Coupon::query()->where('code', 'WELCOME10')->value('id'));
        $this->put($this->tool($store, '/coupons/'.$id), ['switch' => '0'])->assertSessionHasNoErrors();
        $this->shopper($store);
        $this->assertSame('This code is no longer valid.', $ask('WELCOME10')['coupon_problem']);
        $this->delete($this->tool($store, '/coupons/'.$id))->assertSessionHasNoErrors();
        $this->assertSame('WELCOME10', $this->in($store, fn () => Order::query()->sole()->coupon_code));
    }

    public function test_a_hotel_can_use_its_own_home_page(): void
    {
        $hotel = $this->site('atlas-home', 'dynamic_website', ['template_key' => 'hotel-grand-atlas']);
        $ready = $this->get($this->host($hotel).'/')->assertOk()->getContent();
        $this->put($this->tool($hotel, '/hotels/home'), ['home' => 'own'])->assertSessionHasNoErrors();
        $this->get($this->tool($hotel, '/hotels'))->assertOk()->assertSee('Use the ready-made page');
        $own = $this->get($this->host($hotel).'/')->assertOk()->getContent();
        $this->assertStringContainsString('id="main"', $own);
        $this->assertNotSame($ready, $own);
        $this->get($this->host($hotel).'/stays')->assertOk();
    }
}
