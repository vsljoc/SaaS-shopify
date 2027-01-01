<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiPlans;
use App\Services\WalletService;
use App\View\Composers\AdminShellComposer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AiPlatformTest extends TestCase
{
    private User $owner;

    private object $workspace;

    private AiCredits $credits;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'tenancy.database.central_connection' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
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
            $t->unsignedBigInteger('account_user_id')->nullable()->unique(); $t->uuid('merged_into')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('workspace_memberships', function (Blueprint $t) {
            $t->id();
            $t->uuid('workspace_id');
            $t->foreignId('user_id');
            $t->string('role');
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id']);
        });
        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations/2026_12_22_000001_create_ai_platform_tables.php'))->up();
        (require database_path('migrations/2026_12_20_000002_create_wallet_tables.php'))->up();
        (require database_path('migrations/2026_11_30_000005_create_billing_foundation.php'))->up();
        (require database_path('migrations/2027_01_13_000001_create_billing_addons.php'))->up();
        (require database_path('migrations/2026_12_23_000001_create_ai_assistants_and_grants.php'))->up();
        (require database_path('migrations/2026_12_23_000003_add_ai_playground.php'))->up();
        (require database_path('migrations/2026_12_23_000004_create_ai_deployments.php'))->up();
        (require database_path('migrations/2026_12_23_000002_create_ai_knowledge.php'))->up();
        (require database_path('migrations/2026_12_28_000001_create_ai_web_chats.php'))->up();
        (require database_path('migrations/2027_01_05_000001_add_chatbot_settings.php'))->up();
        $this->owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'role' => 'super_admin']);
        $this->owner->forceFill(['email_verified_at' => now()])->save();
        $this->credits = app(AiCredits::class);
        $this->workspace = $this->credits->workspace($this->owner);
        Http::preventStrayRequests();
    }

    /** The menu reads sites, which these tables don't hold. */
    private function plainMenu(): void
    {
        View::share('errors', new ViewErrorBag);
        $this->app->bind(AdminShellComposer::class, fn () => new class
        {
            public function compose($view): void
            {
                $view->with(['shellUser' => auth()->user(), 'shellSites' => collect()]);
            }
        });
    }

    private function model(string $provider = 'openai', int $priority = 1): int
    {
        $id = DB::table('ai_credentials')->insertGetId(['label' => 'Test', 'provider' => $provider, 'secret' => Crypt::encryptString('test-secret-never-print'), 'enabled' => true, 'consent' => true, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('ai_models')->insertGetId(['credential_id' => $id, 'label' => 'Model', 'model' => 'test-model', 'priority' => $priority, 'enabled' => true, 'input_rate' => 100000000, 'cached_rate' => 50000000, 'output_rate' => 400000000, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function site(): Tenant
    {
        $site = new Tenant;
        $site->id = (string) Str::uuid();
        $site->workspace_id = $this->workspace->id;

        return $site;
    }

    private function funded(): object
    {
        $this->credits->grant($this->workspace->id, AiCredits::units('100'), (int) $this->owner->id, (string) Str::uuid(), 'Test grant');

        return $this->credits->account($this->workspace->id);
    }

    private function response(): array
    {
        return ['status' => 'completed', 'usage' => ['input_tokens' => 2000, 'input_tokens_details' => ['cached_tokens' => 0], 'output_tokens' => 500], 'output' => [['content' => [['type' => 'output_text', 'text' => json_encode(['action' => 'answer', 'label' => null, 'target_page' => null, 'reply' => 'I can help add a header link.'])]]]]];
    }

    public function test_success_is_charged_once_and_idempotent_retry_reuses_result(): void
    {
        $this->model();
        $this->funded();
        $site = $this->site();
        $key = (string) Str::uuid();
        Http::fake(['api.openai.com/*' => Http::response($this->response())]);
        $gateway = app(AiGateway::class);
        $first = $gateway->plan($this->owner, $site, 'Help me', $key);
        $this->assertSame($first, $gateway->plan($this->owner, $site, 'Help me', $key));
        Http::assertSentCount(1);
        $this->assertSame('99.6', AiCredits::display((int) $this->credits->account($this->workspace->id)->balance));
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
        $this->assertEquals(1, DB::table('ai_ledger')->where('kind', 'usage')->count());
    }

    public function test_fallback_to_second_provider_charges_only_one_result(): void
    {
        $this->model();
        $this->model('anthropic', 2);
        $this->funded();
        Http::fake(['api.openai.com/*' => Http::response([], 503), 'api.anthropic.com/*' => Http::response([
            'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 2000, 'output_tokens' => 500],
            'content' => [['type' => 'tool_use', 'name' => 'editor_plan', 'input' => ['action' => 'answer', 'label' => null, 'target_page' => null, 'reply' => 'Supported action.']]],
        ])]);
        app(AiGateway::class)->plan($this->owner, $this->site(), 'Help me', (string) Str::uuid());
        Http::assertSentCount(2);
        $this->assertEquals(2, DB::table('ai_attempts')->count());
        $this->assertSame('99.6', AiCredits::display((int) $this->credits->account($this->workspace->id)->balance));
    }

    public function test_failure_and_missing_usage_release_credits(): void
    {
        $this->model();
        $this->funded();
        $data = $this->response();
        unset($data['usage']);
        Http::fake(['api.openai.com/*' => Http::response($data)]);
        try {
            app(AiGateway::class)->plan($this->owner, $this->site(), 'Help me', (string) Str::uuid());
            $this->fail('Expected failure');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('released', $e->getMessage());
        }
        $account = $this->credits->account($this->workspace->id);
        $this->assertEquals(AiCredits::units('100'), $account->balance);
        $this->assertEquals(0, $account->reserved);
    }

    public function test_reservations_prevent_overspending_and_recovery_is_idempotent(): void
    {
        $account = $this->funded();
        $this->credits->reserve($account, $this->owner->id, 'site', (string) Str::uuid(), 'hash', AiCredits::units('80'));
        try {
            $this->credits->reserve($account, $this->owner->id, 'site', (string) Str::uuid(), 'other', AiCredits::units('80'));
            $this->fail('Overspend permitted');
        } catch (ValidationException) {
            $this->assertEquals(AiCredits::units('80'), $this->credits->account($this->workspace->id)->reserved);
        }
        DB::table('ai_requests')->update(['created_at' => now()->subMinutes(6)]);
        $this->assertSame(1, $this->credits->recover());
        $this->assertSame(0, $this->credits->recover());
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
    }

    public function test_grant_replay_and_user_price_override(): void
    {
        $reference = (string) Str::uuid();
        for ($i = 0; $i < 2; $i++) {
            $this->credits->grant($this->workspace->id, AiCredits::units('100'), $this->owner->id, $reference, 'One grant');
        }
        $model = $this->model();
        DB::table('ai_price_overrides')->insert(['user_id' => $this->owner->id, 'model_id' => $model, 'input_rate' => 0, 'cached_rate' => 0, 'output_rate' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['api.openai.com/*' => Http::response($this->response())]);
        app(AiGateway::class)->plan($this->owner, $this->site(), 'Help me', (string) Str::uuid());
        $this->assertEquals(AiCredits::units('100'), $this->credits->account($this->workspace->id)->balance);
        $this->assertEquals(1, DB::table('ai_ledger')->where('kind', 'grant')->count());
    }

    public function test_private_balance_is_not_accessible_to_another_user(): void
    {
        $other = User::create(['name' => 'Other', 'email' => 'other@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $other->forceFill(['email_verified_at' => now()])->save();
        $this->withoutMiddleware()->actingAs($other)->getJson('/ai/balance?workspace='.$this->workspace->id)->assertNotFound();
        $this->actingAs($other)->post('/platform/ai/credentials', [])->assertForbidden();
    }

    public function test_credentials_are_encrypted_and_never_flashed_on_validation_error(): void
    {
        $this->withoutMiddleware()->actingAs($this->owner)->post('/platform/ai/credentials', ['label' => 'Primary', 'provider' => 'openai', 'api_key' => 'private-test-api-key-value', 'timeout_seconds' => 15])->assertRedirect();
        $secret = DB::table('ai_credentials')->value('secret');
        $this->assertNotSame('private-test-api-key-value', $secret);
        $this->assertSame('private-test-api-key-value', Crypt::decryptString($secret));
        $this->post('/platform/ai/credentials', ['api_key' => 'private-test-api-key-value'])->assertRedirect();
        $this->assertNull(session()->getOldInput('api_key'));
    }

    public function test_wallet_purchase_preserves_hold_and_is_atomic_on_replay(): void
    {
        DB::table('platform_settings')->insert(['key' => 'ai_purchase', 'value' => '{"enabled":true,"credits_per_rupee":10}', 'created_at' => now(), 'updated_at' => now()]);
        app(WalletService::class)->account($this->owner);
        DB::table('wallet_accounts')->where('user_id', $this->owner->id)->update(['balance_minor' => 210000, 'security_fee_minor' => 200000]);
        $payload = ['workspace' => $this->workspace->id, 'rupees' => 100, 'expected_rate' => 10, 'confirm' => 1, 'reference' => (string) Str::uuid()];
        $this->withoutMiddleware()->actingAs($this->owner)->post('/ai/purchase', $payload)->assertRedirect();
        $this->post('/ai/purchase', $payload)->assertRedirect();
        $this->assertEquals(200000, DB::table('wallet_accounts')->value('balance_minor'));
        $this->assertEquals(AiCredits::units('1000'), $this->credits->account($this->workspace->id)->balance);
        $payload['reference'] = (string) Str::uuid();
        $this->postJson('/ai/purchase', $payload)->assertUnprocessable();
        $this->assertEquals(1, DB::table('wallet_ledger')->where('source_type', 'ai_purchase')->count());
        $this->getJson('/wallet/balance')->assertJsonPath('available_minor', 0);
    }

    public function test_the_owner_of_the_platform_is_told_what_is_wrong_next_to_the_field(): void
    {
        $this->plainMenu();
        $this->actingAs($this->owner);
        $key = ['label' => 'Primary', 'provider' => 'openai', 'api_key' => 'private-test-api-key-value', 'timeout_seconds' => 15];
        $this->post('/platform/ai/credentials', $key + ['enabled' => 1])->assertSessionHasErrors('consent');
        $this->assertSame(0, DB::table('ai_credentials')->count());
        $this->post('/platform/ai/credentials', $key + ['enabled' => 1, 'consent' => 1])->assertSessionHasNoErrors();
        $id = DB::table('ai_credentials')->value('id');
        $this->put('/platform/ai/credentials/'.$id, ['provider' => 'anthropic', 'api_key' => ''] + $key)->assertSessionHasErrors('provider');

        $rates = ['input_rate' => '2', 'cached_rate' => '0.5', 'output_rate' => '8'];
        $model = $rates + ['credential_id' => $id, 'label' => 'Everyday', 'model' => 'example-small', 'priority' => 10, 'max_output_tokens' => 800];
        $this->post('/platform/ai/models', ['credential_id' => 999] + $model)->assertSessionHasErrors('credential_id');
        $this->post('/platform/ai/models', $model)->assertSessionHasNoErrors();
        $price = $rates + ['model_id' => DB::table('ai_models')->value('id')];
        $this->post('/platform/ai/overrides', $price + ['email' => 'nobody@example.test'])->assertSessionHasErrors(['email' => 'Nobody has an account with this email address.']);
        $this->post('/platform/ai/overrides', $price + ['email' => strtoupper($this->owner->email)])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ai_price_overrides')->where('user_id', $this->owner->id)->count());

        $grant = ['workspace_id' => $this->workspace->id, 'reference' => (string) Str::uuid(), 'reason' => 'Welcome'];
        $this->post('/platform/ai/grants', $grant + ['credits' => '0'])->assertSessionHasErrors('credits');
        $this->post('/platform/ai/grants', ['workspace_id' => (string) Str::uuid(), 'credits' => '5'] + $grant)->assertSessionHasErrors('workspace_id');
        $this->get('/platform/ai')->assertOk()->assertSee('Everyday')->assertSee('Not tested yet')->assertDontSee('private-test-api-key-value');
    }

    public function test_holds_are_typed_in_rupees_and_a_payout_is_decided_once(): void
    {
        $this->plainMenu();
        $this->actingAs($this->owner);
        app(WalletService::class)->account($this->owner);
        $hold = '/platform/wallet/users/'.$this->owner->id.'/fee';
        $this->put($hold, ['fee' => '₹1,499.50'])->assertSessionHasNoErrors();
        $this->assertEquals(149950, DB::table('wallet_accounts')->value('security_fee_minor'));
        foreach (['', '-5', '100000.01', '1,49', 'lots'] as $wrong) {
            $this->put($hold, ['fee' => $wrong])->assertSessionHasErrors('fee');
        }
        $this->assertEquals(149950, DB::table('wallet_accounts')->value('security_fee_minor'));

        DB::table('wallet_accounts')->update(['balance_minor' => 500000, 'security_fee_minor' => 0]);
        app(WalletService::class)->requestWithdrawal($this->owner, 125000, 'ordinary', 'UPI owner@example');
        $review = '/platform/wallet/withdrawals/'.DB::table('wallet_withdrawals')->value('id');
        $this->get('/platform/wallet')->assertOk()->assertSee('₹1,250.00 to '.$this->owner->email)->assertSee('UPI owner@example');
        $this->post($review, ['action' => 'paid'])->assertSessionHasErrors('action');
        $this->post($review, ['action' => 'reject'])->assertSessionHasNoErrors();
        $this->post($review, ['action' => 'reject'])->assertSessionHasErrors('action');
        $this->assertEquals(500000, DB::table('wallet_accounts')->value('balance_minor'), 'given back once');
    }

    private function plan(int $slots = 1, int $monthly = 10): string
    {
        $id = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $id, 'code' => 'test', 'category' => 'ecommerce', 'version' => 1, 'name' => 'Test', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['ai.assistants' => $slots, 'ai.monthly_credits' => $monthly] as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $id, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }
        DB::table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $this->workspace->id, 'plan_id' => $id, 'status' => 'active', 'period_starts_at' => now()->startOfMonth(), 'period_ends_at' => now()->addYear(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_monthly_allowance_runs_once_and_expired_reservations_do_not_restore_credits(): void
    {
        $this->plan();
        $plans = app(AiPlans::class);
        $plans->sync($this->workspace->id);
        $plans->sync($this->workspace->id);
        $this->assertEquals(1, DB::table('ai_credit_grants')->count());
        $a = $this->credits->account($this->workspace->id);
        $request = $this->credits->reserve($a, $this->owner->id, 'site', (string) Str::uuid(), 'hash', AiCredits::units('4'));
        DB::table('ai_credit_grants')->update(['expires_at' => now()->subSecond()]);
        $this->credits->expire($a->id);
        $this->assertEquals(AiCredits::units('4'), $this->credits->account($this->workspace->id)->balance);
        $this->credits->finish($request->id);
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->balance);
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
        $this->travelTo(now()->addMonthNoOverflow()->startOfMonth());
        $plans->sync($this->workspace->id);
        $plans->sync($this->workspace->id);
        $this->assertEquals(2, DB::table('ai_credit_grants')->count());
        $this->assertEquals(AiCredits::units('10'), $this->credits->account($this->workspace->id)->balance);
        $this->travelBack();
    }

    public function test_assistant_limit_reactivation_and_downgrade_preserve_data(): void
    {
        $plan = $this->plan(1);
        $payload = ['workspace' => $this->workspace->id, 'name' => 'Hotel', 'language' => 'English', 'tone' => 'friendly', 'purpose' => 'Help hotel guests', 'active' => 1];
        $this->withoutMiddleware()->actingAs($this->owner)->post('/ai/assistants', $payload)->assertRedirect();
        $id = DB::table('ai_assistants')->value('id');
        $this->postJson('/ai/assistants', $payload)->assertUnprocessable();
        $payload['active'] = 0;
        $this->put('/ai/assistants/'.$id, $payload)->assertRedirect();
        $payload['active'] = 1;
        $this->post('/ai/assistants', $payload)->assertRedirect();
        $this->putJson('/ai/assistants/'.$id, $payload)->assertUnprocessable();
        DB::table('billing_plan_features')->where('plan_id', $plan)->where('feature_key', 'ai.assistants')->update(['limit_quantity' => 0]);
        app(AiPlans::class)->sync($this->workspace->id);
        $this->assertEquals(2, DB::table('ai_assistants')->count());
        $this->assertEquals(1, DB::table('ai_assistants')->where('active', true)->where('suspended', true)->count());
    }

    public function test_all_new_screens_render_and_balance_is_in_the_shell(): void
    {
        $this->plainMenu();
        $this->withoutMiddleware()->actingAs($this->owner);
        $this->model();
        $this->get('/platform/ai')->assertOk()->assertSee('AI providers')->assertDontSee('test-secret-never-print')->assertSee('data-wallet-available', false);
        $this->get('/ai/usage?workspace='.$this->workspace->id)->assertOk()->assertSee('data-ai-balance', false)->assertSee('Available credits');
        $this->get('/ai/assistants?workspace='.$this->workspace->id)->assertOk()->assertSee('assistant slots');
    }

    public function test_insufficient_credits_does_not_contact_provider(): void
    {
        $this->model();
        Http::fake();
        try {
            app(AiGateway::class)->plan($this->owner, $this->site(), 'Help me', (string) Str::uuid());
            $this->fail('Expected insufficient credit');
        } catch (ValidationException) {
            Http::assertNothingSent();
        }
    }
}
