<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\BillingRenewalMail;
use App\Models\User;
use App\Services\Ai\AiCredits;
use App\Services\Billing\WalletBilling;
use App\View\Composers\AdminShellComposer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

final class BillingWalletTest extends TestCase
{
    private User $owner;

    private User $member;

    private object $workspace;

    private string $basic;

    private string $pro;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-04 00:00:00');
        config(['database.default' => 'sqlite', 'tenancy.database.central_connection' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'queue.default' => 'sync']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role');
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('workspaces', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('owner_id');
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('workspace_memberships', function (Blueprint $t) {
            $t->id();
            $t->uuid('workspace_id');
            $t->foreignId('user_id');
            $t->string('role');
            $t->timestamps();
        });
        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        foreach (['2026_12_22_000001_create_ai_platform_tables', '2026_12_20_000002_create_wallet_tables', '2026_11_30_000005_create_billing_foundation',
            '2026_11_30_000006_create_subscription_events', '2026_12_23_000001_create_ai_assistants_and_grants', '2026_12_23_000003_add_ai_playground',
            '2026_12_23_000004_create_ai_deployments', '2026_12_23_000002_create_ai_knowledge', '2026_12_31_000001_add_wallet_subscription_billing'] as $m) {
            (require database_path('migrations/'.$m.'.php'))->up();
        }
        $this->owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->member = User::create(['name' => 'Member', 'email' => 'member@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->workspace = app(AiCredits::class)->workspace($this->owner);
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $this->member->id, 'role' => 'editor', 'created_at' => now(), 'updated_at' => now()]);
        $this->basic = $this->plan('basic', 'Basic', 50000, 500000, ['ai.assistants' => 1, 'ai.monthly_credits' => 100]);
        $this->pro = $this->plan('pro', 'Pro', 150000, 1500000, ['ai.assistants' => 5, 'ai.monthly_credits' => 1000, 'ai.content_generation' => null]);
        View::share('errors', new ViewErrorBag);
        $this->app->bind(AdminShellComposer::class, fn () => new class
        {
            public function compose($view): void
            {
                $view->with(['shellUser' => auth()->user(), 'shellSites' => collect()]);
            }
        });
        $this->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function plan(string $code, string $name, int $monthly, int $annual, array $features): string
    {
        $id = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $id, 'code' => $code, 'name' => $name, 'category' => 'ecommerce', 'version' => 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('billing_plan_prices')->insert([['plan_id' => $id, 'currency' => 'INR', 'interval' => 'monthly', 'amount_minor' => $monthly], ['plan_id' => $id, 'currency' => 'INR', 'interval' => 'annual', 'amount_minor' => $annual]]);
        foreach ($features as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $id, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }

        return $id;
    }

    private function fund(int $minor, ?User $user = null): void
    {
        $user ??= $this->owner;
        $w = app(\App\Services\WalletService::class)->account($user);
        DB::table('wallet_accounts')->where('user_id', $user->id)->update(['balance_minor' => (int) $w->balance_minor + $minor]);
    }

    private function balance(): int
    {
        return (int) DB::table('wallet_accounts')->where('user_id', $this->owner->id)->value('balance_minor');
    }

    private function buy(string $plan, string $interval = 'monthly', ?string $ref = null)
    {
        return $this->actingAs($this->owner)->post('/billing/plan?workspace='.$this->workspace->id, ['plan' => $plan, 'interval' => $interval, 'reference' => $ref ?? (string) Str::uuid()]);
    }

    public function test_paying_from_wallet_starts_the_plan_and_never_touches_the_security_hold(): void
    {
        $this->fund(200000 + 40000); // Hold plus ₹400: not enough for ₹500.
        $this->buy($this->basic)->assertSessionHasErrors('plan');
        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        $this->fund(10000);
        $ref = (string) Str::uuid();
        $this->buy($this->basic, 'monthly', $ref)->assertRedirect()->assertSessionHas('status');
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
        $this->buy($this->basic, 'monthly', $ref)->assertRedirect();
        $this->assertSame(1, DB::table('billing_invoices')->count());
        $this->assertSame(200000, $this->balance());
    }

    public function test_changing_plan_returns_unused_time_first(): void
    {
        $this->fund(200000 + 50000 + 150000);
        $this->buy($this->basic)->assertRedirect();
        Carbon::setTestNow(now()->addDays(15)->addHours(12)); // Half of the 31-day January period.
        $this->buy($this->pro)->assertRedirect()->assertSessionHas('status');
        $credit = (int) DB::table('billing_invoices')->where('kind', 'change')->value('credit_minor');
        $this->assertSame(25000, $credit);
        $this->assertSame(200000 + 150000 - 150000 + 25000, $this->balance());
        $this->assertSame(['active' => 1, 'cancelled' => 1], DB::table('billing_subscriptions')->pluck('status')->countBy()->sortKeys()->all());
        $this->assertSame($this->pro, app(WalletBilling::class)->current($this->workspace->id)->plan_id);
        $this->buy($this->pro)->assertSessionHasErrors('plan'); // Already on it.
    }

    public function test_only_the_owner_can_buy_and_members_see_no_wallet(): void
    {
        $this->fund(900000, $this->member);
        $this->actingAs($this->member)->post('/billing/plan?workspace='.$this->workspace->id, ['plan' => $this->basic, 'interval' => 'monthly', 'reference' => (string) Str::uuid()])->assertSessionHasErrors('plan');
        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        $this->fund(300000);
        $this->buy($this->basic)->assertRedirect();
        $page = $this->actingAs($this->member)->get('/billing?workspace='.$this->workspace->id)->assertOk();
        $page->assertSee('Basic')->assertSee('Active AI assistants')->assertDontSee('Wallet activity')->assertDontSee('Pay from wallet');
        $invoice = DB::table('billing_invoices')->value('id');
        $this->actingAs($this->member)->get('/billing/invoices/'.$invoice)->assertNotFound();
        $this->actingAs($this->owner)->get('/billing/invoices/'.$invoice)->assertOk()->assertSee('₹500.00');
    }

    public function test_dashboard_shows_usage_against_limits(): void
    {
        $this->fund(300000);
        $this->buy($this->basic)->assertRedirect();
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
        $this->buy($this->basic)->assertRedirect();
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
        $this->buy($this->basic)->assertRedirect();
        $this->actingAs($this->owner)->patch('/billing/renewal?workspace='.$this->workspace->id, ['auto_renew' => 0])->assertRedirect();
        Carbon::setTestNow('2027-02-03 12:00:00');
        $this->assertSame(['renewed' => 0, 'short' => 0, 'reminded' => 0], app(WalletBilling::class)->renewDue());
        $this->assertSame(250000, $this->balance());
        $this->actingAs($this->owner)->patch('/billing/renewal?workspace='.$this->workspace->id, ['auto_renew' => 1])->assertRedirect();
        $this->assertSame(1, app(WalletBilling::class)->renewDue()['renewed']);
    }

    public function test_withdrawn_plan_does_not_renew(): void
    {
        Mail::fake();
        $this->fund(200000 + 100000);
        $this->buy($this->basic)->assertRedirect();
        DB::table('billing_plans')->where('id', $this->basic)->update(['active' => false]);
        Carbon::setTestNow('2027-02-03 12:00:00');
        app(WalletBilling::class)->renewDue();
        $this->assertFalse((bool) DB::table('billing_subscriptions')->value('auto_renew'));
        $this->assertSame(250000, $this->balance());
        Mail::assertQueued(BillingRenewalMail::class, fn ($m) => $m->kind === 'stopped');
    }

    public function test_pending_closure_blocks_spending(): void
    {
        $this->fund(900000);
        DB::table('wallet_withdrawals')->insert(['id' => (string) Str::uuid(), 'user_id' => $this->owner->id, 'amount_minor' => 900000, 'kind' => 'closure', 'status' => 'pending', 'payout_details_encrypted' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $this->buy($this->basic)->assertSessionHasErrors('plan');
        $this->assertSame(0, DB::table('billing_subscriptions')->count());

        // The wallet says so at the top instead of letting anybody fill in a form that can't work.
        $this->get('/wallet')->assertOk()->assertSee('You asked to close this wallet. Nothing can be added, spent or withdrawn');
        DB::table('wallet_withdrawals')->update(['status' => 'rejected']);
        $this->get('/wallet')->assertOk()->assertDontSee('You asked to close this wallet');
    }
}
