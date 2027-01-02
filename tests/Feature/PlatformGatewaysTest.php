<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PlatformGateway;
use App\Models\User;
use App\Payments\PaytmChecksum;
use App\Services\WalletService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesBilling;
use Tests\TestCase;

/** The platform's own payment accounts: keys entered in the console, paying with each of them, and the legal pages. */
final class PlatformGatewaysTest extends TestCase
{
    use MakesBilling;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeBilling();
        $this->admin = $this->boss();
        config(['platform_billing.razorpay' => []]);
        Http::preventStrayRequests();
    }

    private function gateway(string $provider, array $more = []): void
    {
        PlatformGateway::create($more + ['provider' => $provider, 'is_active' => true, 'is_test_mode' => true, 'api_key' => 'KEY1', 'api_secret' => 'abcdefgh12345678']);
    }

    private function balance(): int
    {
        return (int) app(WalletService::class)->account($this->owner)->balance_minor;
    }

    private function deposit(): object
    {
        return DB::table('wallet_deposits')->latest('created_at')->first();
    }

    public function test_only_the_platform_owner_enters_keys_and_nobody_reads_them_again(): void
    {
        $this->actingAs($this->owner)->get('/platform/gateways')->assertForbidden();
        $this->actingAs($this->owner)->put('/platform/gateways/paytm', [])->assertForbidden();

        $this->actingAs($this->admin)->get('/platform/gateways')->assertOk()->assertSee('Ready for approval')->assertSee('Paytm')->assertSee('PhonePe');
        $this->put('/platform/gateways/paytm', ['is_active' => '1', 'is_test_mode' => '1'])->assertSessionHasErrors(['api_key', 'api_secret'], null, 'paytm');
        $this->put('/platform/gateways/razorpay', ['is_active' => '1', 'is_test_mode' => '0', 'api_key' => 'rzp_test_1', 'api_secret' => 's'])->assertSessionHasErrors('api_key', null, 'razorpay');
        $this->put('/platform/gateways/paytm', ['is_active' => '1', 'is_test_mode' => '1', 'api_key' => 'MID12345', 'api_secret' => 'very-secret-key1'])->assertSessionHasNoErrors();
        $this->get('/platform/gateways')->assertOk()->assertDontSee('very-secret-key1')->assertDontSee('MID12345');
        $this->assertStringNotContainsString('very-secret-key1', (string) DB::table('platform_gateways')->value('api_secret'));
        // An empty field keeps the saved key.
        $this->put('/platform/gateways/paytm', ['is_active' => '0', 'is_test_mode' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('very-secret-key1', PlatformGateway::query()->sole()->api_secret);
    }

    public function test_the_saved_keys_can_be_tried(): void
    {
        $this->gateway('stripe');
        Http::fake(['api.stripe.com/v1/balance' => Http::sequence()->push(['object' => 'balance'])->push(['error' => ['message' => 'Invalid API Key provided']], 401)]);
        $this->actingAs($this->admin)->post('/platform/gateways/stripe/check')->assertSessionHas('status', 'Stripe accepts your keys.');
        $this->post('/platform/gateways/stripe/check')->assertSessionHasErrors('api_key', null, 'stripe');
    }

    public function test_stripe_fills_the_wallet_once(): void
    {
        $this->gateway('stripe', ['webhook_secret' => 'whsec_1']);
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/cs_1']),
            'api.stripe.com/v1/checkout/sessions/cs_1' => Http::response($session = ['id' => 'cs_1', 'payment_status' => 'paid', 'amount_total' => 50000, 'currency' => 'inr', 'payment_intent' => 'pi_1']),
        ]);
        $before = $this->balance();
        $go = $this->actingAs($this->owner)->post('/wallet/deposits', ['amount' => '500', 'provider' => 'stripe'])->headers->get('Location');
        $this->get($go)->assertRedirect('https://checkout.stripe.com/c/cs_1');
        $id = $this->deposit()->id;
        // Somebody else can't look at it, and a made-up session pays nothing.
        $this->actingAs($this->member)->get(route('payments.back', $id))->assertNotFound();
        $this->actingAs($this->owner)->get(route('payments.back', ['deposit' => $id, 'session_id' => 'cs_other']))->assertRedirect();
        $this->assertSame($before, $this->balance());
        $this->get(route('payments.back', ['deposit' => $id, 'session_id' => 'cs_1']))->assertRedirect(route('wallet.index'))->assertSessionHas('status', 'Payment received. It is in your wallet.');
        $this->assertSame($before + 50000, $this->balance());

        $body = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => $session]]);
        $this->call('POST', '/webhooks/platform/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.($t = time()).',v1='.hash_hmac('sha256', $t.'.'.$body, 'whsec_1')], $body)->assertOk();
        $this->assertSame($before + 50000, $this->balance());
    }

    public function test_paytm_sends_the_buyer_with_a_form_and_is_asked_what_was_paid(): void
    {
        $this->gateway('paytm', ['api_key' => 'MID1']);
        Http::fake([
            'securestage.paytmpayments.com/theia/api/v1/initiateTransaction*' => Http::response(['body' => ['resultInfo' => ['resultStatus' => 'S'], 'txnToken' => 'tok1']]),
            'securestage.paytmpayments.com/v3/order/status' => fn (HttpRequest $r) => Http::response(['body' => ['resultInfo' => ['resultStatus' => 'TXN_SUCCESS', 'resultCode' => '01'], 'orderId' => $r['body']['orderId'], 'txnId' => 'PTM1', 'txnAmount' => '500.00']]),
        ]);
        $before = $this->balance();
        $go = $this->actingAs($this->owner)->post('/wallet/deposits', ['amount' => '500', 'provider' => 'paytm'])->headers->get('Location');
        $this->get($go)->assertOk()->assertSee('https://securestage.paytmpayments.com/theia/api/v1/showPaymentPage', false)->assertSee('tok1');
        Http::assertSent(function (HttpRequest $r): bool {
            preg_match('/^\{"body":(.*),"head":/s', $r->body(), $m);

            return ! str_contains($r->url(), 'initiate') || ($r['body']['txnAmount']['value'] === '500.00' && PaytmChecksum::verify($m[1], 'abcdefgh12345678', $r['head']['signature']));
        });
        $row = $this->deposit();
        app('auth')->forgetGuards();
        $this->flushSession();
        $answer = ['MID' => 'MID1', 'ORDERID' => $row->provider_order_id, 'STATUS' => 'TXN_SUCCESS', 'TXNAMOUNT' => '500.00'];
        $back = '/billing/payments/'.$row->id.'/paytm';
        $post = fn (array $fields) => $this->call('POST', $back, $fields, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], http_build_query($fields));
        $post($answer + ['CHECKSUMHASH' => 'made-up'])->assertRedirect(route('payments.back', $row->id));
        $this->assertSame($before, $this->balance());
        $post($answer + ['CHECKSUMHASH' => PaytmChecksum::sign($answer, 'abcdefgh12345678')])->assertRedirect(route('payments.back', $row->id));
        $this->assertSame($before + 50000, $this->balance());
        $this->actingAs($this->owner)->get(route('payments.back', $row->id))->assertRedirect(route('wallet.index'));
        $this->assertSame($before + 50000, $this->balance());
    }

    public function test_a_phonepe_notice_needs_its_password_and_the_right_amount(): void
    {
        $this->gateway('phonepe', ['webhook_secret' => 'pass', 'extra' => ['client_version' => '1', 'webhook_username' => 'user']]);
        Http::fake(['*/v1/oauth/token' => Http::response(['access_token' => 't', 'expires_at' => time() + 3600]), '*/checkout/v2/pay' => Http::response(['orderId' => 'O1', 'redirectUrl' => 'https://phonepe.test/pay'])]);
        $before = $this->balance();
        $this->actingAs($this->owner)->post('/wallet/deposits', ['amount' => '500', 'provider' => 'phonepe'])->assertRedirect();
        $send = function (int $amount, string $password) {
            $body = json_encode(['event' => 'checkout.order.completed', 'payload' => ['merchantOrderId' => $this->deposit()->provider_order_id, 'state' => 'COMPLETED', 'amount' => $amount, 'paymentDetails' => [['transactionId' => 'T1']]]]);

            return $this->call('POST', '/webhooks/platform/phonepe', [], [], [], ['HTTP_AUTHORIZATION' => hash('sha256', 'user:'.$password)], $body);
        };
        $send(50000, 'wrong')->assertStatus(400);
        $send(100, 'pass')->assertOk();
        $this->assertSame($before, $this->balance());
        $send(50000, 'pass')->assertOk();
        $send(50000, 'pass')->assertOk();
        $this->assertSame($before + 50000, $this->balance());
    }

    public function test_test_money_reaches_no_customer_on_the_live_site(): void
    {
        $this->gateway('stripe');
        $wallet = app(WalletService::class);
        $this->assertSame(['stripe' => 'Stripe'], $wallet->waysToPay($this->owner));
        $this->app['env'] = 'production';
        $this->assertSame([], $wallet->waysToPay($this->owner));
        $this->assertFalse($wallet->takesDeposits($this->owner));
        $this->assertSame(['stripe' => 'Stripe'], $wallet->waysToPay($this->admin));
        $this->app['env'] = 'testing';
    }

    public function test_the_legal_pages_appear_once_the_business_is_named(): void
    {
        $this->get('/terms')->assertNotFound();
        $who = ['legal_name' => 'Kora Labs Private Limited', 'address' => '12 MG Road, Pune 411001', 'email' => 'help@kora.test', 'phone' => '+91 98765 43210', 'refund_days' => '10', 'city' => 'Pune'];
        $this->actingAs($this->admin)->put('/platform/gateways/company', ['phone' => 'x'] + $who)->assertSessionHasErrors('phone', null, 'company');
        $this->put('/platform/gateways/company', $who)->assertSessionHasNoErrors();
        app('auth')->forgetGuards();
        foreach (['terms' => 'courts of Pune', 'privacy-policy' => 'Digital Personal Data Protection Act', 'refund-policy' => 'within 10 days', 'shipping-policy' => 'No goods are shipped', 'contact-us' => '+91 98765 43210'] as $page => $says) {
            $this->get('/'.$page)->assertOk()->assertSee($says)->assertSee('Kora Labs Private Limited');
        }
        // What Google reads before it lets everybody use "Continue with Google" and the calendar.
        $this->get('/privacy-policy')->assertSee('Limited Use requirements')->assertSee('<a href="https://developers.google.com/terms/api-services-user-data-policy"', false)
            ->assertSee('We do not store titles, guests, places or notes')->assertSee('Chats are deleted 180 days after the last message');
        $this->get('/terms')->assertSee('Services you connect')->assertSee('Answers written by AI');
        $this->get('/')->assertOk()->assertSee('/privacy-policy', false)->assertSee('/refund-policy', false);
        $this->get('/sitemap.xml')->assertSee('/privacy-policy', false);
    }
}
