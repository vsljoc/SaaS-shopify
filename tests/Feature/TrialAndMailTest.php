<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\DripMail;
use App\Models\BillingPlan;
use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Ai\AiPlans;
use App\Services\Billing\PlanCosts;
use App\Services\Billing\PlanLimits;
use App\Services\Billing\SuggestedPlans;
use App\Services\Billing\Trials;
use App\Services\Billing\WalletBilling;
use App\Services\Platform\DripMails;
use App\Services\Platform\MailServer;
use App\Services\SubscriptionService;
use App\Support\Rupees;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesBilling;
use Tests\TestCase;

/** Plans that never lose money, the free trial, the reminders around it, and the mail server of the platform. */
final class TrialAndMailTest extends TestCase
{
    use MakesBilling;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeBilling();
        $this->admin = $this->boss();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tryIt(?string $plan = null): TestResponse
    {
        return $this->actingAs($this->owner)->post(route('billing.checkout.trial', ['workspace' => $this->workspace->id]), ['plan' => $plan ?? $this->pro]);
    }

    /** @return list<string> */
    private function rules(): array
    {
        return DB::table('platform_mails')->orderBy('id')->pluck('rule')->all();
    }

    public function test_every_suggested_plan_and_add_on_earns_money_when_all_of_it_is_used(): void
    {
        app(SuggestedPlans::class)->add();
        BillingPlan::query()->update(['active' => true]);
        DB::table('billing_addons')->update(['active' => true]);
        $this->assertSame([], app(PlanCosts::class)->losses());
    }

    public function test_what_loses_money_cannot_go_on_sale(): void
    {
        $plan = BillingPlan::query()->findOrFail($this->basic);
        DB::table('billing_plan_features')->insert(['plan_id' => $plan->id, 'feature_key' => 'storage.media_bytes', 'enabled' => true, 'limit_quantity' => 50 * 1024 ** 3]);
        DB::table('billing_plans')->where('id', $plan->id)->update(['active' => false]);
        $this->actingAs($this->admin)->patch(route('platform.plans.active', $plan->id), ['active' => 1])->assertSessionHasErrors('plan');
        $this->assertFalse($plan->refresh()->active);
        // The price it names is enough.
        preg_match('/Charge at least ₹([\d,]+)/u', (string) app(PlanCosts::class)->plan($plan), $m);
        DB::table('billing_plan_prices')->where('plan_id', $plan->id)->where('currency', 'INR')->update(['amount_minor' => DB::raw('case when "interval" = \'annual\' then '.((int) str_replace(',', '', $m[1]) * 1200).' else '.((int) str_replace(',', '', $m[1]) * 100).' end')]);
        $this->patch(route('platform.plans.active', $plan->id), ['active' => 1])->assertSessionHasNoErrors();
        DB::table('billing_plan_features')->where(['plan_id' => $plan->id, 'feature_key' => 'storage.media_bytes'])->update(['limit_quantity' => null]);
        $this->assertStringContainsString('Write a limit for', (string) app(PlanCosts::class)->plan($plan->refresh()));
        $this->get(route('platform.plans.index'))->assertOk()->assertSee('can lose money');
    }

    public function test_a_trial_runs_15_days_once_for_a_person_with_smaller_limits(): void
    {
        config(['platform_billing.free' => ['storage.media_bytes' => 250 * 1024 ** 2] + config('platform_billing.free')]); // Tests\TestCase takes the free limits away.
        DB::table('billing_plan_features')->insert(['plan_id' => $this->pro, 'feature_key' => 'storage.media_bytes', 'enabled' => true, 'limit_quantity' => 30 * 1024 ** 3]);
        $this->actingAs($this->owner)->get(route('billing.checkout'))->assertOk()->assertSee('Try it free for 15 days');
        $this->actingAs($this->member)->post(route('billing.checkout.trial', ['workspace' => $this->workspace->id]), ['plan' => $this->pro])->assertSessionHasErrors('plan');
        $this->tryIt()->assertSessionHasNoErrors()->assertRedirect();
        $sub = app(WalletBilling::class)->current($this->workspace->id);
        $this->assertSame(['trialing', '2027-01-19', null], [$sub->status, substr((string) $sub->period_ends_at, 0, 10), $sub->price_minor]);
        $this->assertSame([50, 5], [app(AiPlans::class)->limit($this->workspace->id, 'ai.monthly_credits'), app(AiPlans::class)->limit($this->workspace->id, 'ai.assistants')]);
        $this->assertSame(1024 ** 3, app(PlanLimits::class)->limit($this->workspace->id, 'storage.media_bytes'));
        $this->assertSame(50000000, (int) DB::table('ai_credit_grants')->where('source', 'like', 'trial:%')->value('remaining'));
        $this->get(route('billing.index'))->assertOk()->assertSee('This is your free trial');
        // Going on to pay starts from the plan they are trying, not from the recommended one.
        DB::table('billing_plans')->where('id', $this->basic)->update(['highlighted' => true]);
        $this->get(route('billing.checkout'))->assertOk()->assertViewHas('chosen', $this->pro);
        $this->tryIt()->assertSessionHasErrors('plan');

        // Nothing renews and nothing is taken. Afterwards there is no second one, also not with a new account for the same address.
        Carbon::setTestNow('2027-01-20 00:00:00');
        app(WalletBilling::class)->renewDue();
        app(SubscriptionService::class)->expireDue();
        $this->assertNull(app(WalletBilling::class)->current($this->workspace->id));
        $this->assertSame(0, DB::table('wallet_ledger')->count());
        $this->tryIt()->assertSessionHasErrors('plan');
        DB::table('billing_trials')->update(['user_id' => 999]);
        $this->tryIt()->assertSessionHasErrors('plan');
    }

    public function test_paying_during_a_trial_starts_a_full_period_with_its_credits(): void
    {
        $this->tryIt()->assertSessionHasNoErrors();
        $this->fund(150000, hold: 0);
        Carbon::setTestNow('2027-01-10 00:00:00');
        $this->buy($this->pro)->assertOk();
        $sub = app(WalletBilling::class)->current($this->workspace->id);
        $this->assertSame(['active', '2027-02-10', 150000], [$sub->status, substr((string) $sub->period_ends_at, 0, 10), (int) $sub->price_minor]);
        $this->assertSame(0, $this->balance());
        $this->assertSame(1000000000, (int) DB::table('ai_credit_grants')->where('source', 'like', 'cycle:%')->sum('remaining'));
        Carbon::setTestNow('2027-01-20 00:00:00');
        $this->assertArrayNotHasKey('trial_ended', app(DripMails::class)->run());
        $this->assertContains('You had your free trial already.', [app(Trials::class)->refusal($this->owner, $this->workspace->id)]);
    }

    public function test_used_credits_are_not_paid_back(): void
    {
        $this->fund(150000, hold: 0);
        $this->buy($this->pro)->assertOk();
        $billing = app(WalletBilling::class);
        $this->assertSame(150000, $billing->credit($billing->current($this->workspace->id)));
        $grant = DB::table('ai_credit_grants')->where('source', 'like', 'cycle:%')->first();
        $request = ['id' => (string) Str::uuid(), 'account_id' => $grant->account_id, 'user_id' => $this->owner->id, 'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64), 'action' => 'chat.visitor', 'status' => 'completed', 'reserved' => 900000000, 'charged' => 800000000, 'created_at' => now(), 'updated_at' => now()];
        DB::table('ai_requests')->insert($request);
        DB::table('ai_credit_allocations')->insert(['request_id' => $request['id'], 'grant_id' => $grant->id, 'amount' => 900000000]);
        // 800 credits at 25 paise each.
        $this->assertSame(130000, $billing->credit($billing->current($this->workspace->id)));
    }

    public function test_trial_reminders_go_out_on_their_days_and_only_once(): void
    {
        $this->tryIt();
        $this->assertSame(['trial_started'], $this->rules());
        Mail::assertQueued(DripMail::class, fn (DripMail $m) => $m->title === 'Your free trial of Pro has started' && str_contains($m->text, 'Hello Owner') && str_contains($m->text, '19 Jan 2027'));
        $mails = app(DripMails::class);
        foreach (['2027-01-10', '2027-01-12 01:00', '2027-01-12 05:00', '2027-01-16 01:00', '2027-01-17 05:00', '2027-01-18 02:00', '2027-01-18 20:00'] as $at) {
            Carbon::setTestNow($at);
            $mails->run();
        }
        $this->assertSame(['trial_started', 'trial_ending', 'trial_ending', 'trial_ending'], $this->rules());
        $this->assertSame('1 day left in your free trial', DB::table('platform_mails')->orderByDesc('id')->value('subject'));
        Carbon::setTestNow('2027-01-19 04:00');
        $mails->run(); // Too soon after the last one.
        Carbon::setTestNow('2027-01-19 23:00');
        app(SubscriptionService::class)->expireDue();
        $mails->run();
        Carbon::setTestNow('2027-01-22 23:00');
        $mails->run();
        $mails->run();
        $this->assertSame(['trial_ended', 'trial_ended'], array_slice($this->rules(), 4));
        Carbon::setTestNow('2027-02-22');
        $this->assertSame([], $mails->run());
    }

    public function test_a_low_wallet_is_told_before_the_renewal_and_again_only_after_it_was_filled(): void
    {
        $this->fund(50000, hold: 0);
        $this->buy($this->basic)->assertOk();
        $mails = app(DripMails::class);
        $this->assertSame([], $mails->run()); // Just paid: an empty wallet is fine.
        Carbon::setTestNow('2027-01-09');
        $this->assertSame(['low_balance' => 1], $mails->run());
        Carbon::setTestNow('2027-01-12');
        $this->assertSame([], $mails->run());
        $this->fund(20000, hold: 0);
        $mails->run();
        DB::table('wallet_accounts')->update(['balance_minor' => 100]);
        $this->assertSame(['low_balance' => 1], $mails->run());
        Carbon::setTestNow('2027-01-29');
        $this->assertSame(['renewal_short' => 1], $mails->run());
        $this->assertStringContainsString('₹500.00', Mail::queued(DripMail::class)->last()->text);
        $this->fund(60000, hold: 0);
        Carbon::setTestNow('2027-02-02');
        $this->assertSame([], $mails->run());
    }

    public function test_the_owner_writes_the_reminders(): void
    {
        $this->actingAs($this->owner)->get(route('platform.mail'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('platform.mail'))->assertOk()->assertSee('Free trial ends soon');
        $save = ['on' => '1', 'days' => '2, 5', 'subject' => 'Only {left}', 'body' => 'Hi {name}'];
        $put = fn (array $with) => $this->put(route('platform.mail.rule', 'trial_ending'), $with + $save);
        $put(['body' => 'Hi {nobody}'])->assertSessionHasErrorsIn('trial_ending', 'body');
        $put(['days' => 'soon'])->assertSessionHasErrorsIn('trial_ending', 'days');
        $put(['days' => '0, 2'])->assertSessionHasErrorsIn('trial_ending', 'days');
        $put([])->assertSessionHasNoErrors();
        $this->assertSame([5, 2], app(DripMails::class)->rules()['rules']['trial_ending']['days']);
        $this->put(route('platform.mail.rule', 'low_balance'), ['on' => '0', 'minimum' => '350', 'subject' => 'Low', 'body' => 'Low'])->assertSessionHasNoErrors();
        $this->assertSame([35000, false], [app(DripMails::class)->rules()['minimum'], app(DripMails::class)->rules()['rules']['low_balance']['on']]);
        $this->post(route('platform.mail.example', 'trial_ending'))->assertSessionHas('status');
        Mail::assertSent(DripMail::class, fn (DripMail $m) => $m->title === 'Example: Only 3 days' && $m->hasTo('boss@example.test'));
        $this->assertSame('<p>&lt;b&gt;<br />'."\n".'x</p>', trim(explode("\n<p>", (new DripMail('t', "<b>\nx", null, ''))->render())[0]));
    }

    public function test_the_mail_server_is_checked_before_it_is_saved_and_its_password_stays_secret(): void
    {
        $server = new class(app(PlatformSettingsRepository::class)) extends MailServer
        {
            public ?string $answer = 'No entry.';

            protected function trouble(array $transport): ?string
            {
                return $transport['password'] === 'right-one' ? null : $this->answer;
            }
        };
        $this->app->instance(MailServer::class, $server);
        $form = ['on' => '1', 'host' => 'smtp.mail.test', 'port' => '587', 'security' => 'tls', 'username' => 'me', 'password' => 'wrong', 'from_address' => 'hello@mail.test', 'from_name' => 'Studio'];
        $put = fn (array $with = []) => $this->actingAs($this->admin)->put(route('platform.mail.server'), $with + $form);
        $put()->assertSessionHasErrorsIn('server', 'host');
        $this->assertSame([], app(PlatformSettingsRepository::class)->read(MailServer::SETTING));
        $put(['password' => 'right-one'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('right-one', (string) DB::table('platform_settings')->where('key', MailServer::SETTING)->value('value'));
        $this->assertSame(['smtp', 'smtp.mail.test', 'right-one', 'hello@mail.test'], [config('mail.default'), config('mail.mailers.smtp.host'), config('mail.mailers.smtp.password'), config('mail.from.address')]);
        $this->get(route('platform.mail'))->assertOk()->assertDontSee('right-one')->assertSee('hello@mail.test');
        $put(['password' => '', 'from_name' => 'Team'])->assertSessionHasNoErrors();
        // The saved password is never sent to another server.
        $put(['password' => '', 'host' => 'smtp.other.test'])->assertSessionHasErrorsIn('server', 'host');
        $put(['on' => '0', 'password' => ''])->assertSessionHasNoErrors();
        $this->assertSame('array', config('mail.default'));
    }

    public function test_costs_and_trial_are_set_by_the_owner(): void
    {
        $this->actingAs($this->owner)->get(route('platform.plans.costs'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('platform.plans.costs'))->assertOk()->assertSee('400 credits');
        $costs = array_map(Rupees::forInput(...), PlanCosts::DEFAULTS);
        $this->put(route('platform.plans.costs.update'), ['gst' => '80'] + $costs)->assertSessionHasErrorsIn('costs', 'gst');
        $this->put(route('platform.plans.costs.update'), ['credit' => '0.5', 'gst' => '0'] + $costs)->assertSessionHasNoErrors();
        $this->assertSame([50, 0], [app(PlanCosts::class)->costs()['credit'], app(PlanCosts::class)->costs()['gst']]);
        $caps = ['storage.media_bytes' => '500 MB'] + Trials::CAPS;
        $this->put(route('platform.plans.trial.update'), ['on' => '1', 'days' => '15', 'caps' => ['staff.seats' => '0'] + $caps])->assertSessionHasErrorsIn('trial', 'caps');
        $this->put(route('platform.plans.trial.update'), ['on' => '0', 'days' => '10', 'caps' => $caps])->assertSessionHasNoErrors();
        $this->assertSame([false, 10, 500 * 1024 ** 2], [app(Trials::class)->terms()['on'], app(Trials::class)->terms()['days'], app(Trials::class)->terms()['caps']['storage.media_bytes']]);
        $this->actingAs($this->owner)->get(route('billing.checkout'))->assertOk()->assertDontSee('Try it free');
        $this->assertSame('At 9 credits for ₹1 you would lose money on each one. Give at most 1.', app(PlanCosts::class)->creditSale(9));
    }
}
