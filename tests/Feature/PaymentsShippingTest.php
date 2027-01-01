<?php

namespace Tests\Feature;

use App\Mail\NewOrder;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderPayment;
use App\Models\Tenant\PaymentGatewaySetting;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Repositories\StoreSettingsRepository;
use App\Services\Checkout\QuoteCalculator;
use App\Services\SitePageService;
use App\Shipping\ShippingSettings;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Payments, shipping charges and fulfilment (design/notes/PAYMENTS.md): the price of a cart,
 * placing orders with shipping and cash-on-delivery fees, paying with Razorpay, Stripe and
 * PhonePe (every provider call faked), webhooks, expiry of unpaid orders and shipping.
 */
class PaymentsShippingTest extends TestCase
{
    private array $schemas = [];

    private User $owner;

    private Tenant $store;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $schema = 'payments_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        config()->set('session.driver', 'database');
        Http::preventStrayRequests();
        $this->owner = User::factory()->create(['role' => 'admin', 'city' => 'Jaipur', 'state' => 'Rajasthan', 'country' => 'India', 'postal_code' => '302001']);
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, ['store_name' => 'Varnam Test', 'domain' => 'varnam-pay'], 'ecommerce');
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();
        $this->store = $tenant->refresh();
        app(SitePageService::class)->publish($this->owner, $this->store);
        $this->base = 'http://'.$this->store->platform_host;
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_the_price_of_a_cart_follows_the_owner_rules(): void
    {
        $this->inTenant(function (): void {
            $calc = fn (array $shipping, array $cod = [], ?array $platform = null): QuoteCalculator => app(QuoteCalculator::class)->using($shipping, $cod ?: ['enabled' => true, 'fee_minor' => 4900], $platform);
            $line = fn (int $price, int $qty, ?int $grams) => $this->line($price, $qty, $grams);

            // Flat rate with a state extra; free above a threshold; COD fee only when paying cash.
            $flat = ['rates' => ['type' => 'flat', 'flat_minor' => 9900, 'free_over_minor' => 300000, 'state_extra' => [['state' => 'Assam', 'minor' => 5000]]], 'eta' => '3–6 working days'];
            $q = $calc($flat)->quote([$line(185000, 1, null)], 'Maharashtra', '411001', 'cod');
            $this->assertSame([185000, 9900, 4900, 199800, '3–6 working days'], [$q->subtotal, $q->shipping, $q->codFee, $q->total, $q->eta]);
            $this->assertSame(14900, $calc($flat)->quote([$line(185000, 1, null)], 'assam', null, 'razorpay')->shipping);
            $this->assertSame(0, $calc($flat)->quote([$line(185000, 2, null)], 'Assam', null, 'razorpay')->shipping);

            // Weight bands, then a charge per started 500 g above the last band.
            $weight = ['rates' => ['type' => 'weight', 'slabs' => [['up_to_grams' => 500, 'minor' => 6000], ['up_to_grams' => 2000, 'minor' => 9000]], 'extra_per_500g_minor' => 3000]];
            $this->assertSame(6000, $calc($weight)->quote([$line(10000, 1, 400)], null, null, null)->shipping);
            $this->assertSame(9000, $calc($weight)->quote([$line(10000, 3, 600)], null, null, null)->shipping);
            $this->assertSame(15000, $calc($weight)->quote([$line(10000, 3, 900)], null, null, null)->shipping, '2.7 kg = 2 kg band + 2 started 500 g');
            $this->assertSame(9000, $calc($weight)->quote([$line(10000, 2, null)], null, null, null)->shipping, 'no weight counts as 500 g each');

            // Delivery area and cash-on-delivery limits.
            $only = ['pincodes' => ['mode' => 'only', 'list' => ['3020*', '411001']]];
            $q = $calc($only)->quote([$line(10000, 1, null)], null, '560001', 'cod');
            $this->assertFalse($q->deliverable);
            $this->assertSame("We don't deliver to 560001 yet.", $q->problem);
            $this->assertFalse($q->codAvailable);
            $this->assertTrue($calc($only)->quote([$line(10000, 1, null)], null, '302019', null)->deliverable);
            $this->assertFalse($calc(['pincodes' => ['mode' => 'except', 'list' => ['302019']]])->quote([$line(10000, 1, null)], null, '302019', null)->deliverable);
            $q = $calc([], ['enabled' => true, 'fee_minor' => 4900, 'max_order_minor' => 100000])->quote([$line(150000, 1, null)], null, null, 'cod');
            $this->assertFalse($q->codAvailable);
            $this->assertSame(0, $q->codFee);
            $this->assertSame('Cash on delivery is available on orders up to ₹1,000.', $q->codReason);

            // Studio shipping: the platform card, cheaper within the store's state.
            $studio = ['mode' => 'platform', 'origin_state' => 'Rajasthan'];
            $card = ['within_state_minor' => 5000, 'rest_of_india_minor' => 8000, 'extra_per_500g_minor' => 2000, 'cod_fee_minor' => 3500, 'eta' => '2–5 days'];
            $this->assertSame(5000, $calc($studio, [], $card)->quote([$line(10000, 1, 500)], 'Rajasthan', null, null)->shipping);
            $q = $calc($studio, [], $card)->quote([$line(10000, 2, 700)], 'Kerala', null, 'cod');
            $this->assertSame([8000 + 2 * 2000, 3500, 'platform'], [$q->shipping, $q->codFee, $q->mode]);
        });
    }

    public function test_a_cash_order_pays_shipping_and_the_fee_and_undeliverable_pincodes_are_refused(): void
    {
        $this->settings(['rates' => ['type' => 'flat', 'flat_minor' => 9900], 'pincodes' => ['mode' => 'except', 'list' => ['110001']], 'eta' => '4 days'], ['enabled' => true, 'fee_minor' => 4900]);
        Mail::fake();
        $product = $this->product('Chanderi saree', 185000, 5);
        $this->shopperWithCart($product, 1);

        $this->get($this->base.'/checkout')->assertOk();
        $this->getJson($this->base.'/checkout/quote?state=Maharashtra&pincode=411001&method=cod')->assertOk()
            ->assertJsonPath('shipping', 9900)->assertJsonPath('cod_fee', 4900)->assertJsonPath('total', 199800)
            ->assertJsonPath('total_text', '₹1,998')->assertJsonPath('deliverable', true)->assertJsonPath('methods.0.key', 'cod');

        $this->from($this->base.'/checkout')->post($this->base.'/checkout', $this->address(['shipping_postal_code' => '110001', 'payment_method' => 'cod']))
            ->assertRedirect($this->base.'/checkout')->assertSessionHasErrors(['shipping_postal_code' => "We don't deliver to 110001 yet."]);
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'cod']))->assertRedirect();
        $order = $this->inTenant(fn () => Order::query()->sole());
        $this->assertSame([185000, 9900, 4900, 199800, 'own', 'cod'], [(int) $order->subtotal_minor, (int) $order->shipping_minor, (int) $order->cod_fee_minor, (int) $order->total_minor, $order->shipping_mode, $order->payment_provider]);
        $this->assertFalse($order->awaitsPayment());

        // The owner hears about it once; the refused try above sent nothing.
        Mail::assertSent(NewOrder::class, 1);
        Mail::assertSent(NewOrder::class, fn (NewOrder $m): bool => $m->hasTo($this->owner->email) && $m->hasReplyTo('priya@example.com') && $m->number === $order->order_number
            && str_contains($m->render(), 'Chanderi saree') && str_contains($m->render(), 'collect ₹1,998') && str_contains($m->render(), '/orders/'.$order->id));
    }

    public function test_razorpay_payment_is_confirmed_by_signature_and_webhooks_are_idempotent(): void
    {
        $this->gateway('razorpay', ['api_key' => 'rzp_test_key', 'api_secret' => 'rzp_secret', 'webhook_secret' => 'whsec_rzp']);
        Mail::fake();
        $product = $this->product('Banarasi saree', 250000, 3);
        $this->shopperWithCart($product, 1);
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response(['id' => 'order_RZ1', 'amount' => 250000, 'currency' => 'INR', 'status' => 'created']),
            'api.razorpay.com/v1/payments/pay_RZ1' => Http::response(['id' => 'pay_RZ1', 'order_id' => 'order_RZ1', 'amount' => 250000, 'currency' => 'INR', 'status' => 'captured']),
        ]);

        $placed = $this->post($this->base.'/checkout', $this->address(['payment_method' => 'razorpay']));
        $order = $this->inTenant(fn () => Order::query()->sole());
        $placed->assertRedirect($this->base.'/order/'.$order->order_number.'/pay');
        $this->assertTrue($order->awaitsPayment());
        $this->assertSame(250000, (int) $order->total_minor, 'free shipping by default');

        $pay = $this->get($this->base.'/order/'.$order->order_number.'/pay')->assertOk();
        $this->get($this->base.'/order/'.$order->order_number.'/pay')->assertOk();
        Http::assertSentCount(1); // the second visit reuses the Razorpay order
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.razorpay.com/v1/orders' && $r['amount'] === 250000 && $r->hasHeader('Authorization', 'Basic '.base64_encode('rzp_test_key:rzp_secret')));

        $callback = $this->base.'/order/'.$order->order_number.'/pay/razorpay';
        $this->post($callback, ['razorpay_order_id' => 'order_RZ1', 'razorpay_payment_id' => 'pay_RZ1', 'razorpay_signature' => 'forged'])
            ->assertRedirect($this->base.'/order/'.$order->order_number.'/pay');
        Mail::assertNotSent(NewOrder::class);
        $this->assertSame(Order::PAYMENT_UNPAID, $this->inTenant(fn () => $order->fresh()->payment_status));

        $this->post($callback, ['razorpay_order_id' => 'order_RZ1', 'razorpay_payment_id' => 'pay_RZ1', 'razorpay_signature' => hash_hmac('sha256', 'order_RZ1|pay_RZ1', 'rzp_secret')])
            ->assertRedirect($this->base.'/order/'.$order->order_number.'/confirmation');
        $fresh = $this->inTenant(fn () => $order->fresh(['statusHistory']));
        $this->assertSame([Order::PAYMENT_PAID, Order::STATUS_CONFIRMED, 'pay_RZ1', 'razorpay'], [$fresh->payment_status, $fresh->status, $fresh->payment_reference, $fresh->payment_provider]);
        $this->assertNotNull($fresh->paid_at);

        // The webhook for the same payment changes nothing; a forged one is refused.
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_RZ1', 'order_id' => 'order_RZ1', 'amount' => 250000, 'currency' => 'INR', 'status' => 'captured']]]]);
        $this->call('POST', $this->base.'/webhooks/payments/razorpay', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => 'nope', 'CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);
        $this->call('POST', $this->base.'/webhooks/payments/razorpay', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_rzp'), 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        $this->assertSame(1, $this->inTenant(fn () => $order->fresh()->statusHistory()->where('note', 'Payment received (Razorpay)')->count()));
        Mail::assertSent(NewOrder::class, 1);
        Mail::assertSent(NewOrder::class, fn (NewOrder $m): bool => $m->payment === 'Paid with Razorpay');
    }

    public function test_stripe_checkout_and_a_signed_webhook_pay_the_order_and_a_wrong_amount_does_not(): void
    {
        $this->gateway('stripe', ['api_key' => 'pk_test', 'api_secret' => 'sk_test', 'webhook_secret' => 'whsec_stripe']);
        $product = $this->product('Kantha cushion', 145000, 4);
        $this->shopperWithCart($product, 1);
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::sequence()
                ->push(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1', 'amount_total' => 145000, 'currency' => 'inr', 'payment_status' => 'unpaid'])
                ->push(['id' => 'cs_2', 'url' => 'https://checkout.stripe.com/c/pay/cs_2']),
            'api.stripe.com/v1/checkout/sessions/cs_1' => Http::response(['id' => 'cs_1', 'amount_total' => 145000, 'currency' => 'inr', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']),
        ]);

        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'stripe']));
        $order = $this->inTenant(fn () => Order::query()->sole());
        $this->get($this->base.'/order/'.$order->order_number.'/pay')->assertOk();
        $this->post($this->base.'/order/'.$order->order_number.'/pay/start')->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/checkout/sessions' && $r['line_items'][0]['price_data']['unit_amount'] == 145000 && str_contains((string) $r['success_url'], 'session_id={CHECKOUT_SESSION_ID}'));

        $this->get($this->base.'/order/'.$order->order_number.'/pay/stripe?session_id=cs_other')->assertRedirect($this->base.'/order/'.$order->order_number.'/pay');
        $this->get($this->base.'/order/'.$order->order_number.'/pay/stripe?session_id=cs_1')->assertRedirect($this->base.'/order/'.$order->order_number.'/confirmation');
        $this->assertSame(Order::PAYMENT_PAID, $this->inTenant(fn () => $order->fresh()->payment_status));

        // A second order: the webhook pays it, but only with a good signature and the right amount.
        $this->shopperWithCart($product, 1, 'second@example.com');
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'stripe']));
        $second = $this->inTenant(fn () => Order::query()->latest('id')->first());
        $this->post($this->base.'/order/'.$second->order_number.'/pay/start');
        $event = fn (int $amount) => json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_2', 'amount_total' => $amount, 'currency' => 'inr', 'payment_status' => 'paid', 'payment_intent' => 'pi_2']]]);
        $sign = fn (string $body, int $t) => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, 'whsec_stripe');
        $old = $event(145000);
        $this->call('POST', $this->base.'/webhooks/payments/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sign($old, time() - 3600)], $old)->assertStatus(400);
        $wrong = $event(100);
        $this->call('POST', $this->base.'/webhooks/payments/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sign($wrong, time())], $wrong)->assertOk();
        $this->assertSame(Order::PAYMENT_UNPAID, $this->inTenant(fn () => $second->fresh()->payment_status));
        $this->assertSame(OrderPayment::STATUS_FAILED, $this->inTenant(fn () => OrderPayment::query()->where('gateway_order_id', 'cs_2')->value('status')));
    }

    public function test_phonepe_pays_after_the_status_check_and_its_webhook_needs_the_password(): void
    {
        $this->gateway('phonepe', ['api_key' => 'PPCLIENT', 'api_secret' => 'ppsecret', 'webhook_secret' => 'hookpass', 'extra' => ['client_version' => '1', 'webhook_username' => 'hookuser']]);
        $product = $this->product('Table runner', 185000, 4);
        $this->shopperWithCart($product, 1);
        Http::fake([
            'api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token' => Http::response(['access_token' => 'tok', 'expires_at' => time() + 3600]),
            'api-preprod.phonepe.com/apis/pg-sandbox/checkout/v2/pay' => Http::response(['orderId' => 'OMO1', 'state' => 'PENDING', 'redirectUrl' => 'https://mercury-uat.phonepe.com/transact/abc']),
            'api-preprod.phonepe.com/apis/pg-sandbox/checkout/v2/order/*' => Http::response(['orderId' => 'OMO1', 'state' => 'COMPLETED', 'amount' => 185000, 'paymentDetails' => [['transactionId' => 'TX1', 'state' => 'COMPLETED']]]),
        ]);

        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'phonepe']));
        $order = $this->inTenant(fn () => Order::query()->sole());
        $this->post($this->base.'/order/'.$order->order_number.'/pay/start')->assertRedirect('https://mercury-uat.phonepe.com/transact/abc');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/v2/pay') && $r->hasHeader('Authorization', 'O-Bearer tok') && $r['amount'] === 185000);
        $this->get($this->base.'/order/'.$order->order_number.'/pay/phonepe')->assertRedirect($this->base.'/order/'.$order->order_number.'/confirmation');
        $this->assertSame(['paid', 'TX1'], $this->inTenant(fn () => [$order->fresh()->payment_status, $order->fresh()->payment_reference]));

        $merchantOrderId = $this->inTenant(fn () => OrderPayment::query()->value('gateway_order_id'));
        $body = json_encode(['event' => 'checkout.order.completed', 'payload' => ['merchantOrderId' => $merchantOrderId, 'state' => 'COMPLETED', 'amount' => 185000]]);
        $this->call('POST', $this->base.'/webhooks/payments/phonepe', [], [], [], ['HTTP_AUTHORIZATION' => hash('sha256', 'hookuser:wrong')], $body)->assertStatus(400);
        $this->call('POST', $this->base.'/webhooks/payments/phonepe', [], [], [], ['HTTP_AUTHORIZATION' => hash('sha256', 'hookuser:hookpass')], $body)->assertOk();
    }

    public function test_paytm_pays_an_order_without_a_session_and_the_owner_can_refund_it_once(): void
    {
        $key = 'abcdefgh12345678';
        $this->gateway('paytm', ['api_key' => 'MID1', 'api_secret' => $key]);
        $product = $this->product('Table runner', 185000, 4);
        $this->shopperWithCart($product, 1);
        Http::fake([
            'securestage.paytmpayments.com/theia/api/v1/initiateTransaction*' => Http::response(['body' => ['resultInfo' => ['resultStatus' => 'S'], 'txnToken' => 'tok1']]),
            'securestage.paytmpayments.com/v3/order/status' => fn (HttpRequest $r) => Http::response(['body' => ['resultInfo' => ['resultStatus' => 'TXN_SUCCESS'], 'orderId' => $r['body']['orderId'], 'txnId' => 'PTM1', 'txnAmount' => '1850.00']]),
            'securestage.paytmpayments.com/refund/apply' => Http::response(['body' => ['resultInfo' => ['resultStatus' => 'PENDING'], 'refundId' => 'RF9']]),
        ]);
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'paytm']))->assertSessionHasNoErrors();
        $order = $this->inTenant(fn () => Order::query()->sole());
        $url = $this->base.'/order/'.$order->order_number.'/pay';
        $this->get($url)->assertOk()->assertSee('with Paytm');
        $this->post($url.'/start')->assertOk()->assertSee('showPaymentPage')->assertSee('tok1');

        $this->flushSession();
        app('auth')->forgetGuards();
        $answer = ['MID' => 'MID1', 'ORDERID' => $this->inTenant(fn () => OrderPayment::query()->value('gateway_order_id')), 'STATUS' => 'TXN_SUCCESS'];
        $fields = $answer + ['CHECKSUMHASH' => \App\Payments\PaytmChecksum::sign($answer, $key)];
        $this->call('POST', $url.'/paytm', $fields, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], http_build_query($fields))->assertRedirect($url.'/paytm');
        $this->assertSame(['paid', 'PTM1', 'confirmed'], $this->inTenant(fn () => [$order->fresh()->payment_status, $order->fresh()->payment_reference, $order->fresh()->status]));

        $refund = 'http://127.0.0.1'.route('admin.orders.refund', [$this->store->id, $order->id], false);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post($refund)->assertForbidden();
        $this->actingAs($this->owner)->get('http://127.0.0.1/sites/'.$this->store->id.'/orders/'.$order->id)->assertOk()->assertSee('Refund ₹1,850');
        $this->post($refund)->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => ! str_ends_with($r->url(), '/refund/apply') || $r['body']['refundAmount'] === '1850.00' && $r['body']['txnId'] === 'PTM1');
        $this->assertSame('refunded', $this->inTenant(fn () => $order->fresh()->payment_status));
        $this->post($refund)->assertSessionHasErrors('payment');
    }

    public function test_unpaid_orders_can_switch_to_cash_be_cancelled_and_expire_with_their_stock_back(): void
    {
        $this->gateway('razorpay', ['api_key' => 'rzp_test_key', 'api_secret' => 'rzp_secret']);
        $this->settings([], ['enabled' => true, 'fee_minor' => 4900]);
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'order_X', 'amount' => 100000, 'currency' => 'INR'])]);
        $product = $this->product('Cotton stole', 100000, 5);

        $this->shopperWithCart($product, 2);
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'razorpay']));
        $first = $this->inTenant(fn () => Order::query()->latest('id')->first());
        $this->assertSame(3, $this->stock($product));
        $this->post($this->base.'/order/'.$first->order_number.'/pay/switch', ['payment_method' => 'cod'])->assertRedirect($this->base.'/order/'.$first->order_number.'/confirmation');
        $first = $this->inTenant(fn () => $first->fresh());
        $this->assertSame(['cod', 204900], [$first->payment_method, (int) $first->total_minor]);

        $this->shopperWithCart($product, 1, 'b@example.com');
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'razorpay']));
        $second = $this->inTenant(fn () => Order::query()->latest('id')->first());
        $this->post($this->base.'/order/'.$second->order_number.'/cancel')->assertRedirect($this->base.'/account/orders/'.$second->order_number);
        $this->assertSame([Order::STATUS_CANCELLED, 3], [$this->inTenant(fn () => $second->fresh()->status), $this->stock($product)]);

        $this->shopperWithCart($product, 1, 'c@example.com');
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'razorpay']));
        $third = $this->inTenant(fn () => Order::query()->latest('id')->first());
        $this->inTenant(fn () => Order::query()->whereKey($third->id)->update(['created_at' => now()->subMinutes(61)]));
        $this->assertSame(0, Artisan::call('orders:expire-unpaid'));
        $this->assertSame([Order::STATUS_CANCELLED, 3], [$this->inTenant(fn () => $third->fresh()->status), $this->stock($product)]);
    }

    public function test_payment_and_email_settings_say_what_is_missing_before_they_are_sent(): void
    {
        $this->actingAs($this->owner);
        $admin = 'http://127.0.0.1/sites/'.$this->store->id;
        $ask = fn (string $path, array $form, string $fields) => $this->putJson($admin.$path, $form, ['Precognition' => 'true', 'Precognition-Validate-Only' => $fields]);

        $ask('/payment-settings', ['provider' => 'phonepe', 'client_version' => 'one'], 'provider,client_version')->assertUnprocessable()
            ->assertJsonPath('errors.client_version.0', 'Enter the client version number from the PhonePe dashboard, like 1.');
        $ask('/payment-settings', ['provider' => 'razorpay', 'api_key' => 'key', 'is_active' => 1], 'provider,api_key')->assertNoContent();
        $this->assertSame(0, $this->inTenant(fn () => \App\Models\Tenant\PaymentGatewaySetting::query()->count()));

        // Own mail server: every missing part is named, and one inside our own network is refused.
        $refused = $ask('/email', ['mailer' => 'custom', 'smtp_host' => 'localhost'], 'mailer,from_address,smtp_host,smtp_port,smtp_username,smtp_password')->assertUnprocessable()->json('errors');
        $this->assertEqualsCanonicalizing(['from_address', 'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password'], array_keys($refused));
        $this->from($admin.'/email')->put($admin.'/email', ['mailer' => 'custom', 'from_address' => 'shop@example.com', 'smtp_host' => 'no-such-host.invalid', 'smtp_port' => '465', 'smtp_username' => 'shop', 'smtp_password' => 'a-test-value'])
            ->assertSessionHasErrors(['smtp_host' => 'No public mail server answers to this name. Check it at your email provider.'])->assertSessionDoesntHaveErrors('smtp_scheme');
        $this->assertSame(0, \App\Models\SiteEmailSetting::query()->where('tenant_id', $this->store->id)->where('mailer', 'custom')->count());
    }

    public function test_owner_sets_shipping_and_cod_and_ships_with_tracking(): void
    {
        $this->actingAs($this->owner);
        $admin = 'http://127.0.0.1/sites/'.$this->store->id;
        $this->get($admin.'/shipping')->assertOk();
        $this->from($admin.'/shipping')->put($admin.'/shipping', ['mode' => 'own', 'rates' => ['type' => 'weight', 'slabs' => [['up_to_grams' => '', 'price' => '']]], 'pincodes' => ['mode' => 'only', 'list' => 'abc']])
            ->assertSessionHasErrors(['rates.slabs', 'pincodes.list']);
        $this->put($admin.'/shipping', [
            'mode' => 'own', 'origin_state' => 'Rajasthan', 'origin_pincode' => '302001', 'eta' => '3–6 working days',
            'rates' => ['type' => 'weight', 'free_over' => '₹2,500', 'extra_per_500g' => '30',
                'slabs' => [['up_to_grams' => '500', 'price' => '60'], ['up_to_grams' => '', 'price' => '']],
                'state_extra' => [['state' => 'Assam', 'price' => '50']]],
            'pincodes' => ['mode' => 'except', 'list' => "110001\n1100*, junk"],
        ])->assertRedirect($admin.'/shipping')->assertSessionHasNoErrors();
        $saved = app(StoreSettingsRepository::class)->read($this->store, ShippingSettings::KEY);
        $this->assertSame([250000, [['up_to_grams' => 500, 'minor' => 6000]], ['110001', '1100*'], [['state' => 'Assam', 'minor' => 5000]]], [$saved['rates']['free_over_minor'], $saved['rates']['slabs'], $saved['pincodes']['list'], $saved['rates']['state_extra']]);

        $this->put($admin.'/payment-settings/cod', ['enabled' => '1', 'fee' => '49', 'max_order' => '10,000'])->assertRedirect($admin.'/payment-settings');
        $this->assertSame(['enabled' => true, 'fee_minor' => 4900, 'max_order_minor' => 1000000], app(StoreSettingsRepository::class)->read($this->store, ShippingSettings::COD_KEY));
        $this->get($admin.'/payment-settings')->assertOk()->assertSee('/webhooks/payments/razorpay', false);

        // Ship a cash order with Delhivery: the tracking address is filled in from the number.
        $product = $this->product('Silk stole', 90000, 2);
        $customer = $this->inTenant(fn () => Customer::create(['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'correct-horse-9']));
        $order = $this->inTenant(fn () => Order::create(['order_number' => 'ORD-SHIP1', 'customer_id' => $customer->id, 'status' => 'confirmed', 'payment_status' => 'unpaid', 'payment_method' => 'cod', 'subtotal_minor' => 90000, 'total_minor' => 90000]));
        $this->from($admin.'/orders/'.$order->id)->post($admin.'/orders/'.$order->id.'/ship', ['courier' => 'other'])->assertSessionHasErrors('courier_other');
        $this->post($admin.'/orders/'.$order->id.'/ship', ['courier' => 'delhivery', 'tracking_number' => 'DL12345'])->assertRedirect($admin.'/orders/'.$order->id);
        $shipped = $this->inTenant(fn () => $order->fresh());
        $this->assertSame(['shipped', 'Delhivery', 'DL12345', 'https://www.delhivery.com/track/package/DL12345'], [$shipped->status, $shipped->courier, $shipped->tracking_number, $shipped->tracking_url]);
        $this->assertNotNull($shipped->shipped_at);
        $this->get($admin.'/orders/'.$order->id)->assertOk()->assertSee('DL12345');
    }

    public function test_platform_owner_sets_the_studio_shipping_card(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
        $this->actingAs($this->owner)->get('http://127.0.0.1/platform/shipping')->assertForbidden();
        $this->actingAs($admin)->get('http://127.0.0.1/platform/shipping')->assertOk();
        $this->put('http://127.0.0.1/platform/shipping', ['within_state' => '55', 'rest_of_india' => '₹85', 'extra_per_500g' => '25', 'free_over' => '', 'cod_fee' => '35', 'eta' => '2–6 days'])
            ->assertRedirect('http://127.0.0.1/platform/shipping')->assertSessionHasNoErrors();
        $card = app(\App\Repositories\PlatformSettingsRepository::class)->read('shipping');
        $this->assertSame([5500, 8500, 2500, null, 3500], [$card['within_state_minor'], $card['rest_of_india_minor'], $card['extra_per_500g_minor'], $card['free_over_minor'], $card['cod_fee_minor']]);
    }

    private function line(int $priceMinor, int $quantity, ?int $grams): \App\Support\CartLine
    {
        $product = new SiteProduct(['name' => 'X', 'price_minor' => $priceMinor, 'status' => 'published']);
        $product->weight_grams = $grams;
        $item = new \App\Models\Tenant\CartItem(['quantity' => $quantity, 'unit_price_minor' => $priceMinor]);

        return new \App\Support\CartLine($item, $product, null, null);
    }

    private function settings(array $shipping, ?array $cod = null): void
    {
        app(StoreSettingsRepository::class)->write($this->store, ShippingSettings::KEY, ShippingSettings::normalise($shipping));
        if ($cod !== null) {
            app(StoreSettingsRepository::class)->write($this->store, ShippingSettings::COD_KEY, ShippingSettings::normaliseCod($cod));
        }
    }

    private function gateway(string $provider, array $keys): void
    {
        $this->inTenant(fn () => PaymentGatewaySetting::create(['provider' => $provider, 'is_active' => true, 'is_test_mode' => true] + $keys));
    }

    private function product(string $name, int $priceMinor, int $stock): SiteProduct
    {
        return $this->inTenant(function () use ($name, $priceMinor, $stock): SiteProduct {
            $product = SiteProduct::create(['slug' => Str::slug($name), 'name' => $name, 'description' => $name.'.', 'price_minor' => $priceMinor, 'currency' => 'INR', 'stock_quantity' => $stock, 'status' => 'published']);
            SiteProductVariant::create(['product_id' => $product->id, 'title' => 'Default', 'stock_quantity' => $stock, 'position' => 0]);

            return $product;
        });
    }

    private function stock(SiteProduct $product): int
    {
        return (int) $this->inTenant(fn () => SiteProductVariant::query()->where('product_id', $product->id)->value('stock_quantity'));
    }

    /** A signed-in shopper (new session) with $quantity of the product in the cart. */
    private function shopperWithCart(SiteProduct $product, int $quantity, string $email = 'priya@example.com'): void
    {
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->inTenant(fn () => Customer::query()->where('email', $email)->exists() ?: Customer::create(['name' => 'Priya Nair', 'email' => $email, 'password' => 'correct-horse-9']));
        $this->post($this->base.'/account/login', ['email' => $email, 'password' => 'correct-horse-9'])->assertRedirect($this->base.'/account');
        $this->post($this->base.'/cart/add', ['product_id' => $product->id, 'quantity' => $quantity])->assertSessionHasNoErrors();
    }

    private function address(array $overrides = []): array
    {
        return $overrides + [
            'shipping_name' => 'Priya Nair', 'shipping_phone' => '+91 98201 44617',
            'shipping_address' => 'Flat 3B, 14 Lane 6, Koregaon Park', 'shipping_city' => 'Pune',
            'shipping_state' => 'Maharashtra', 'shipping_postal_code' => '411001', 'payment_method' => 'cod',
        ];
    }

    private function inTenant(callable $callback): mixed
    {
        tenancy()->initialize($this->store);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
