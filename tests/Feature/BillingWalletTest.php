<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\BillingRenewalMail;
use App\Services\Billing\WalletBilling;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\MakesBilling;
use Tests\TestCase;

final class BillingWalletTest extends TestCase
{
    use MakesBilling;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeBilling();
        View::share('errors', new ViewErrorBag);
        $this->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_new_wallet_has_no_hold_so_its_first_money_can_pay_for_a_plan(): void
    {
        $wallet = app(\App\Services\WalletService::class)->account($this->owner);
        $this->assertSame(0, (int) $wallet->security_fee_minor);
        $this->actingAs($this->owner)->get('/wallet')->assertOk()->assertSee('You can spend')->assertDontSee('Security hold')->assertDontSee('the hold');
        config(['platform_billing.free' => $this->freeAllowance()]);
        DB::table('wallet_accounts')->where('user_id', $this->owner->id)->update(['balance_minor' => 50000]);
        $this->get('/billing?workspace='.$this->workspace->id)->assertOk()->assertDontSee('security hold')->assertSee('What is free')->assertSee('More than one needs a larger plan.', false);
        $this->buy($this->basic)->assertOk();
        $this->assertSame(0, $this->balance());
        $this->assertSame($this->basic, DB::table('billing_subscriptions')->value('plan_id'));
    }

    public function test_the_automatic_hold_is_released_and_one_set_by_hand_stays(): void
    {
        foreach ([[$this->owner, 200000], [$this->member, 75000]] as [$user, $hold]) {
            app(\App\Services\WalletService::class)->account($user);
            DB::table('wallet_accounts')->where('user_id', $user->id)->update(['security_fee_minor' => $hold]);
        }
        (require database_path('migrations/2027_01_11_000001_start_wallets_without_a_hold.php'))->up();
        (require database_path('migrations/2027_01_11_000002_release_the_automatic_wallet_holds.php'))->up();
        $this->assertSame([0, 75000], DB::table('wallet_accounts')->orderBy('user_id')->pluck('security_fee_minor')->map(fn ($v) => (int) $v)->all());
    }

    public function test_paying_from_wallet_starts_the_plan_and_never_touches_the_security_hold(): void
    {
        $this->fund(200000 + 40000); // Hold plus ₹400: not enough for ₹500.
        $this->buy($this->basic)->assertJsonValidationErrors('plan');
        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        $this->fund(10000);
        $ref = (string) Str::uuid();
        $this->buy($this->basic, 'monthly', $ref)->assertOk()->assertJsonStructure(['done']);
        $this->assertSame(200000, $this->balance());
        $sub = DB::table('billing_subscriptions')->sole();
        $this->assertSame(['active', 50000, 'monthly'], [$sub->status, (int) $sub->price_minor, $sub->interval]);
        $this->assertSame('2027-02-04', Carbon::parse($sub->period_ends_at)->toDateString());
        $this->assertTrue((bool) $sub->auto_renew);
        $invoice = DB::table('billing_invoices')->sole();
        $this->assertSame(['new', 50000], [$invoice->kind, (int) $invoice->amount_minor]);
        $this->assertSame(1, DB::table('wallet_ledger')->where(['source_type' => 'plan', 'source_id' => $invoice->id, 'delta_minor' => -50000])->count());
        // The new plan's AI allowance is issued straight away.
        $this->assertSame(1, DB::table('ai_credit_grants')->where('kind', 'included')->count());

        // A double click with the same reference does not charge again.
        $this->buy($this->basic, 'monthly', $ref)->assertOk();
        $this->assertSame(1, DB::table('billing_invoices')->count());
        $this->assertSame(200000, $this->balance());
    }

    public function test_changing_plan_returns_unused_time_first(): void
    {
        $this->fund(200000 + 50000 + 150000);
        $this->buy($this->basic)->assertOk();
        Carbon::setTestNow(now()->addDays(15)->addHours(12)); // Half of the 31-day January period.
        $this->buy($this->pro)->assertOk()->assertJsonStructure(['done']);
        $credit = (int) DB::table('billing_invoices')->where('kind', 'change')->value('credit_minor');
        $this->assertSame(25000, $credit);
        $this->assertSame(200000 + 150000 - 150000 + 25000, $this->balance());
        $this->assertSame(['active' => 1, 'cancelled' => 1], DB::table('billing_subscriptions')->pluck('status')->countBy()->sortKeys()->all());
        $this->assertSame($this->pro, app(WalletBilling::class)->current($this->workspace->id)->plan_id);
        $this->buy($this->pro)->assertJsonValidationErrors('plan'); // Already on it.
    }

    public function test_only_the_owner_can_buy_and_members_see_no_wallet(): void
    {
        $this->fund(900000, $this->member);
        $this->buy($this->basic, as: $this->member)->assertJsonValidationErrors('plan');
        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        $this->fund(300000);
        $this->buy($this->basic)->assertOk();
        $page = $this->actingAs($this->member)->get('/billing?workspace='.$this->workspace->id)->assertOk();
        $page->assertSee('Basic')->assertSee('Active AI assistants')->assertDontSee('Wallet activity')->assertDontSee('Change plan');
        $invoice = DB::table('billing_invoices')->value('id');
        $this->actingAs($this->member)->get('/billing/invoices/'.$invoice)->assertNotFound();
        $this->actingAs($this->owner)->get('/billing/invoices/'.$invoice)->assertOk()->assertSee('₹500.00');
    }

    public function test_dashboard_shows_usage_against_limits(): void
    {
        $this->fund(300000);
        $this->buy($this->basic)->assertOk();
        DB::table('ai_assistants')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $this->workspace->id, 'name' => 'Desk', 'purpose' => 'Help', 'active' => true, 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $page = $this->actingAs($this->owner)->get('/billing?workspace='.$this->workspace->id)->assertOk();
        $page->assertHeader('Cache-Control')->assertSee('1 of 1')->assertSee('Limit reached', false)->assertSee('0 of 100 a month')
            ->assertSee('₹500.00')->assertSee('Plan payment')->assertSee('Stop renewing');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
    }

    public function test_renewal_charges_the_wallet_and_short_wallets_get_warned_once(): void
    {
        Mail::fake();
        $this->fund(200000 + 50000);
        $this->buy($this->basic)->assertOk();
        $billing = app(WalletBilling::class);

        Carbon::setTestNow('2027-02-01 12:00:00'); // Three days before the end, wallet is empty above the hold.
        $this->assertSame(1, $billing->renewDue()['reminded']);
        $this->assertSame(0, $billing->renewDue()['reminded']);
        Mail::assertQueued(BillingRenewalMail::class, fn ($m) => $m->kind === 'reminder');

        Carbon::setTestNow('2027-02-03 06:00:00'); // Inside the renewal window, still short.
        $this->assertSame(1, $billing->renewDue()['short']);
        $billing->renewDue();
        Mail::assertQueued(BillingRenewalMail::class, fn ($m) => $m->kind === 'failed');
        $this->assertSame(1, Mail::queued(BillingRenewalMail::class, fn ($m) => $m->kind === 'failed')->count());
        $this->assertNotNull(DB::table('billing_subscriptions')->value('renewal_failed_at'));

        $this->fund(50000);
        $this->assertSame(1, $billing->renewDue()['renewed']);
        $this->assertSame(0, $billing->renewDue()['renewed']);
        $sub = DB::table('billing_subscriptions')->sole();
        $this->assertSame('2027-03-04', Carbon::parse($sub->period_ends_at)->toDateString());
        $this->assertNull($sub->renewal_failed_at);
        $this->assertSame(200000, $this->balance());
        $this->assertSame(1, DB::table('billing_invoices')->where('kind', 'renewal')->count());
        Mail::assertQueued(BillingRenewalMail::class, fn ($m) => $m->kind === 'renewed');
    }

    public function test_stopping_renewal_lets_the_plan_end(): void
    {
        $this->fund(200000 + 100000);
        $this->buy($this->basic)->assertOk();
        $this->actingAs($this->owner)->patch('/billing/renewal?workspace='.$this->workspace->id, ['auto_renew' => 0])->assertRedirect();
        Carbon::setTestNow('2027-02-03 12:00:00');
        $this->assertSame(['renewed' => 0, 'short' => 0, 'reminded' => 0], app(WalletBilling::class)->renewDue());
        $this->assertSame(250000, $this->balance());
        $this->actingAs($this->owner)->patch('/billing/renewal?workspace='.$this->workspace->id, ['auto_renew' => 1])->assertRedirect();
        $this->assertSame(1, app(WalletBilling::class)->renewDue()['renewed']);
    }

    public function test_a_plan_that_is_switched_off_still_renews_at_its_price(): void
    {
        Mail::fake();
        $this->fund(200000 + 100000);
        $this->buy($this->basic)->assertOk();
        DB::table('billing_plans')->where('id', $this->basic)->update(['active' => false]);
        Carbon::setTestNow('2027-02-03 12:00:00');
        app(WalletBilling::class)->renewDue();
        $this->assertTrue((bool) DB::table('billing_subscriptions')->value('auto_renew'));
        $this->assertSame(200000, $this->balance());
        Mail::assertQueued(BillingRenewalMail::class, fn ($m) => $m->kind === 'renewed');
    }

    public function test_pending_closure_blocks_spending(): void
    {
        $this->fund(900000);
        DB::table('wallet_withdrawals')->insert(['id' => (string) Str::uuid(), 'user_id' => $this->owner->id, 'amount_minor' => 900000, 'kind' => 'closure', 'status' => 'pending', 'payout_details_encrypted' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $this->buy($this->basic)->assertJsonValidationErrors('plan');
        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        // The wallet says so at the top instead of letting anybody fill in a form that can't work.
        $this->get('/wallet')->assertOk()->assertSee('You asked to close this wallet. Nothing can be added, spent or withdrawn');
        DB::table('wallet_withdrawals')->update(['status' => 'rejected']);
        $this->get('/wallet')->assertOk()->assertDontSee('You asked to close this wallet');
    }
}
