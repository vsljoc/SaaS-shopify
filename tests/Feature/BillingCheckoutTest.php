<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\AddonBoughtMail;
use App\Models\User;
use App\Services\Ai\AiPlans;
use App\Services\Billing\PlanLimits;
use App\Services\Billing\WalletBilling;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\MakesBilling;
use Tests\TestCase;

/** The plans page: what an order costs, add-ons, and paying what the wallet does not have at Razorpay. */
final class BillingCheckoutTest extends TestCase
{
    use MakesBilling;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeBilling();
        $this->admin = $this->boss();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function razorpay(array $payment = []): void
    {
        config(['platform_billing.razorpay' => ['key_id' => 'rzp_test_key', 'key_secret' => 'secret', 'webhook_secret' => 'hook']]);
        Http::preventStrayRequests();
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::sequence()->push(['id' => 'order_1'])->push(['id' => 'order_2']),
            'api.razorpay.com/v1/payments/pay_1' => Http::response($payment + ['id' => 'pay_1', 'order_id' => 'order_1', 'currency' => 'INR', 'status' => 'captured', 'amount' => 30000]),
            'api.razorpay.com/v1/payments/pay_1/capture' => Http::response(['id' => 'pay_1', 'order_id' => 'order_1', 'currency' => 'INR', 'status' => 'captured', 'amount' => 30000]),
        ]);
    }

    private function signed(string $order = 'order_1', string $secret = 'secret'): array
    {
        return ['razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => $order, 'razorpay_signature' => hash_hmac('sha256', $order.'|pay_1', $secret)];
    }

    private function open(): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->get(route('billing.checkout', ['workspace' => $this->workspace->id]));
    }

    public function test_the_page_shows_what_is_on_sale_and_only_what_works(): void
    {
        $this->addon();
        $this->addon(['name' => 'Not for sale', 'active' => false]);
        DB::table('billing_plans')->where('id', $this->pro)->update(['highlighted' => true, 'summary' => 'For a busy team.']);
        $this->plan('old', 'Old plan', 1000, 10000, []);
        DB::table('billing_plans')->where('code', 'old')->update(['active' => false]);
        $page = $this->open()->assertOk()->assertSee('Choose your plan')->assertSee('₹500')->assertSee('₹15,000')->assertSee('2 months free')->assertSee('Recommended')->assertSee('For a busy team.')
            ->assertSee('1,000 AI credits a month')->assertSee('Extra assistant')->assertDontSee('Not for sale')->assertDontSee('Old plan')
            ->assertDontSee('AI content writing')->assertDontSee('app-side', false);
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        // The recommended one is chosen, or the one in the link.
        $page->assertSee('value="'.$this->pro.'" checked', false);
        $this->get(route('billing.checkout', ['workspace' => $this->workspace->id, 'plan' => $this->basic, 'interval' => 'annual']))->assertSee('value="'.$this->basic.'" checked', false)->assertSee('value="annual" checked', false);
        $this->actingAs($this->member)->get(route('billing.checkout', ['workspace' => $this->workspace->id]))->assertRedirect(route('billing.index', ['workspace' => $this->workspace->id]));
    }

    public function test_video_minutes_are_only_sold_while_a_video_server_is_connected(): void
    {
        DB::table('billing_plan_features')->insert(['plan_id' => $this->pro, 'feature_key' => 'calendar.video', 'enabled' => true, 'limit_quantity' => 3000]);
        $this->addon(['name' => '1,000 video meeting minutes', 'feature_key' => 'calendar.video', 'amount' => 1000]);
        config(['livekit.url' => null, 'livekit.key' => null, 'livekit.secret' => null]);
        $this->open()->assertOk()->assertDontSee('video meeting minutes');

        config(['livekit.url' => 'wss://live.example.test', 'livekit.key' => 'cal_test', 'livekit.secret' => 'a-test-secret-that-is-long-enough-0123456789']);
        $this->open()->assertOk()->assertSee('3,000 video meeting minutes a month')->assertSee('1,000 video meeting minutes');
    }

    public function test_add_ons_raise_a_limit_cost_their_part_and_renew_with_the_plan(): void
    {
        Mail::fake();
        config(['platform_billing.free' => $this->freeAllowance()]);
        $extra = $this->addon();
        $this->fund(50000 + 20000, hold: 0);
        $limit = fn (): ?int => app(AiPlans::class)->limit($this->workspace->id, 'ai.assistants');
        $this->buy($this->basic, addons: [$extra => 1])->assertOk();
        $this->assertSame([10000, 2], [$this->balance(), $limit()]);

        // Half of the 31 days later one more costs half of its price, and the plan is not paid again.
        Carbon::setTestNow(now()->addDays(15)->addHours(12));
        $this->buy($this->basic, addons: [$extra => 2])->assertOk();
        $this->assertSame([5000, 3], [$this->balance(), $limit()]);
        $invoice = DB::table('billing_invoices')->where('kind', 'addon')->sole();
        $this->assertSame([['name' => 'Extra assistant', 'quantity' => 1, 'amount' => 5000]], json_decode($invoice->lines, true));
        $this->assertSame(1, DB::table('billing_subscriptions')->count());
        $this->buy($this->basic, addons: [$extra => 1])->assertJsonValidationErrors('addons');
        $this->buy($this->basic, addons: [$extra => 6])->assertJsonValidationErrors('addons');

        // One is stopped: it stays until the period ends. A new price does not count for who has it.
        $held = DB::table('billing_workspace_addons')->orderByDesc('created_at')->value('id');
        $this->get(route('billing.index', ['workspace' => $this->workspace->id]))->assertOk()->assertSee('Extra assistant')->assertSee('for ₹700.00 from the owner');
        $this->patch(route('billing.addon', ['id' => $held, 'workspace' => $this->workspace->id]), ['auto_renew' => 0])->assertSessionHas('status');
        DB::table('billing_addons')->update(['monthly_minor' => 99900, 'active' => false]);
        $this->assertSame(3, $limit());
        $this->fund(55000, hold: 0);
        Carbon::setTestNow('2027-02-03 12:00:00');
        $this->assertSame(1, app(WalletBilling::class)->renewDue()['renewed']);
        $this->assertSame(0, $this->balance());
        Carbon::setTestNow('2027-02-05 12:00:00');
        $this->assertSame(2, $limit());
        // Without a plan an add-on gives nothing.
        Carbon::setTestNow('2027-04-05 12:00:00');
        $this->assertSame(0, $limit());
    }

    public function test_changing_plan_gives_the_unused_time_of_add_ons_back(): void
    {
        $extra = $this->addon();
        $this->fund(60000 + 150000, hold: 0);
        $this->buy($this->basic, addons: [$extra => 1])->assertOk();
        Carbon::setTestNow(now()->addDays(15)->addHours(12));
        $this->buy($this->pro)->assertOk();
        $this->assertSame(30000, (int) DB::table('billing_invoices')->where('kind', 'change')->value('credit_minor'));
        $this->assertSame(30000, $this->balance());
        $this->assertSame(5, app(AiPlans::class)->limit($this->workspace->id, 'ai.assistants'));
    }

    public function test_a_service_is_paid_once_and_lands_on_the_to_do_list(): void
    {
        Mail::fake();
        $setup = $this->addon(['name' => 'We set up your store', 'feature_key' => null, 'amount' => null, 'repeats' => false, 'monthly_minor' => null, 'annual_minor' => null, 'once_minor' => 499900, 'most' => 1]);
        $this->fund(600000, hold: 0);
        $done = $this->buy($this->basic, addons: [$setup => 1])->assertOk()->json('done');
        $this->get($done)->assertOk()->assertSee('We set up your store')->assertSee('₹5,499')->assertSee('We do the setup by hand');
        Mail::assertQueued(AddonBoughtMail::class, fn ($m) => $m->hasTo('boss@example.test') && $m->services === ['1 × We set up your store']);
        $this->assertSame(50000, app(WalletBilling::class)->nextPrice(app(WalletBilling::class)->current($this->workspace->id)));
        $this->actingAs($this->admin)->get(route('platform.plans.index'))->assertOk()->assertSee('To do for customers')->assertSee('owner@example.test');
        $this->patch(route('platform.plans.done', DB::table('billing_workspace_addons')->value('id')))->assertRedirect();
        $this->get(route('platform.plans.index'))->assertDontSee('To do for customers');
    }

    public function test_nobody_pays_another_amount_than_they_saw(): void
    {
        $this->fund(500000, hold: 0);
        DB::table('billing_plan_prices')->where('plan_id', $this->basic)->update(['amount_minor' => 70000]);
        $this->buy($this->basic, due: 50000)->assertJsonValidationErrors('changed')->assertJsonPath('state.plans.'.$this->basic.'.prices.monthly', 70000);
        $this->assertSame(500000, $this->balance());
        // Unused time is counted by the hour: what the page said a moment before the hour still counts.
        $this->buy($this->basic)->assertOk();
        Carbon::setTestNow(now()->addDays(3)->addMinutes(59));
        $due = app(WalletBilling::class)->quote($this->workspace->id, $this->pro, 'monthly')['due'];
        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertNotSame($due, app(WalletBilling::class)->quote($this->workspace->id, $this->pro, 'monthly')['due']);
        $this->buy($this->pro, due: $due)->assertOk();
    }

    public function test_what_the_wallet_does_not_have_is_paid_at_razorpay_and_starts_the_plan(): void
    {
        $this->razorpay(['status' => 'authorized']);
        $this->fund(20000, hold: 0);
        $ref = (string) Str::uuid();
        $answer = $this->buy($this->basic, ref: $ref)->assertOk()->assertJsonPath('pay.amount', 30000)->assertJsonPath('pay.order_id', 'order_1')->assertJsonPath('pay.key', 'rzp_test_key');
        $this->assertStringNotContainsString('"secret"', $answer->getContent());
        // The window was closed and opened again: the same payment, not a second one.
        $this->buy($this->basic, ref: $ref)->assertOk()->assertJsonPath('pay.order_id', 'order_1');
        $this->assertSame(1, DB::table('wallet_deposits')->count());
        $this->getJson($answer->json('status'))->assertOk()->assertExactJson(['wait' => true]);

        $this->postJson($answer->json('paid'), $this->signed(secret: 'wrong'))->assertUnprocessable();
        $this->actingAs($this->member)->postJson($answer->json('paid'), $this->signed())->assertNotFound();
        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        $done = $this->actingAs($this->owner)->postJson($answer->json('paid'), $this->signed())->assertOk()->json('done');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/capture') && $r['amount'] === 30000);
        $this->assertSame([0, $this->basic], [$this->balance(), DB::table('billing_subscriptions')->value('plan_id')]);
        $this->get($done)->assertOk()->assertSee('Basic is on')->assertSee('₹500');
        $this->actingAs($this->member)->get($done)->assertNotFound();

        // The webhook tells it again: nothing happens twice.
        $this->hook('evt_1')->assertOk();
        $this->assertSame([0, 1, 1], [$this->balance(), DB::table('billing_invoices')->count(), DB::table('wallet_ledger')->where('source_type', 'deposit')->count()]);
    }

    private function hook(string $event): \Illuminate\Testing\TestResponse
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('platform_webhook_events')) {
            foreach (glob(database_path('migrations/*platform_webhook*.php')) as $file) {
                (require $file)->up();
            }
        }
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => 'order_1', 'currency' => 'INR', 'status' => 'captured', 'amount' => 30000]]]]);

        return $this->call('POST', '/webhooks/platform/razorpay', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'hook'), 'HTTP_X_RAZORPAY_EVENT_ID' => $event], content: $body);
    }

    public function test_the_webhook_alone_finishes_an_order_when_the_page_was_closed(): void
    {
        $this->razorpay();
        $this->fund(20000, hold: 0);
        $answer = $this->buy($this->basic)->assertOk();
        $this->hook('evt_2')->assertOk();
        $this->assertSame($this->basic, DB::table('billing_subscriptions')->value('plan_id'));
        $this->getJson($answer->json('status'))->assertOk()->assertJsonStructure(['done']);
    }

    public function test_a_payment_whose_order_cannot_be_finished_stays_in_the_wallet(): void
    {
        $this->razorpay();
        $this->fund(20000, hold: 0);
        $answer = $this->buy($this->basic)->assertOk();
        // Meanwhile the wallet money went into something else.
        DB::table('wallet_accounts')->where('user_id', $this->owner->id)->update(['balance_minor' => 0]);
        $failed = $this->postJson($answer->json('paid'), $this->signed())->assertOk()->json('failed');
        $this->assertStringContainsString('is in your wallet', $failed);
        $this->assertSame([30000, 0], [$this->balance(), DB::table('billing_subscriptions')->count()]);
    }

    public function test_without_payment_keys_the_page_says_so_and_only_the_wallet_pays(): void
    {
        config(['platform_billing.razorpay' => ['key_id' => '', 'key_secret' => '', 'webhook_secret' => '']]);
        $this->open()->assertSee('Paying by UPI or card is not possible right now')->assertDontSee('RAZORPAY_KEY_ID');
        $this->buy($this->basic)->assertJsonValidationErrors('plan');
        $this->assertSame(0, DB::table('billing_checkouts')->count());
    }

    public function test_a_plan_the_platform_set_up_can_be_paid_from_then_on(): void
    {
        DB::table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $this->workspace->id, 'plan_id' => $this->basic, 'status' => 'active', 'interval' => 'monthly', 'period_starts_at' => now(), 'period_ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);
        $this->fund(50000, hold: 0);
        $this->buy($this->basic)->assertOk();
        $this->assertSame(50000, (int) app(WalletBilling::class)->current($this->workspace->id)->price_minor);
    }

    public function test_our_name_leaves_the_footer_only_with_a_plan_or_an_add_on_that_says_so(): void
    {
        $gone = fn (): bool => app(PlanLimits::class)->grants($this->workspace->id, 'branding.remove');
        $this->assertFalse($gone());
        $quiet = $this->addon(['name' => 'Footer without our name', 'feature_key' => 'branding.remove', 'amount' => null, 'most' => 1]);
        $this->fund(60000, hold: 0);
        $this->buy($this->basic)->assertOk();
        $this->assertFalse($gone());
        $this->buy($this->basic, addons: [$quiet => 1])->assertOk();
        $this->assertTrue($gone());
    }

    public function test_nobody_chooses_among_old_workspaces_and_their_names_are_not_shown(): void
    {
        DB::table('workspaces')->where('id', $this->workspace->id)->update(['name' => 'Old shop workspace']);
        $second = (string) \Illuminate\Support\Str::uuid();
        DB::table('workspaces')->insert(['id' => $second, 'owner_id' => $this->owner->id, 'name' => 'Second workspace', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('workspace_memberships')->insert(['workspace_id' => $second, 'user_id' => $this->owner->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$this->owner, \App\Models\User::query()->where('role', 'super_admin')->firstOrFail()] as $person) {
            foreach (['billing.index', 'billing.checkout', 'ai.usage', 'ai.assistants.index'] as $screen) {
                $this->actingAs($person)->get(route($screen))->assertOk()->assertDontSee('account-switch', false)->assertDontSee('data-site', false)->assertDontSee('Old shop')->assertDontSee('Second workspace');
            }
        }
    }
}
