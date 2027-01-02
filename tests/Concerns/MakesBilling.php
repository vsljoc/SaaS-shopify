<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\User;
use App\Services\Ai\AiCredits;
use App\Services\Billing\WalletBilling;
use App\Services\WalletService;
use App\View\Composers\AdminShellComposer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

/** The tables of plans, add-ons and wallets in memory, an owner with a workspace, a member of it, and two plans. */
trait MakesBilling
{
    use MakesSites;

    private User $owner;

    private User $member;

    private object $workspace;

    private string $basic;

    private string $pro;

    private function makeBilling(): void
    {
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
        });
        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        $this->createSitesTable();
        foreach (['2026_11_30_000003_create_workspace_invitations', '2027_01_24_000002_invite_people_to_one_site', '2026_12_22_000001_create_ai_platform_tables', '2026_12_20_000002_create_wallet_tables', '2026_11_30_000005_create_billing_foundation',
            '2026_11_30_000006_create_subscription_events', '2026_12_23_000001_create_ai_assistants_and_grants', '2026_12_23_000003_add_ai_playground',
            '2026_12_23_000004_create_ai_deployments', '2026_12_23_000002_create_ai_knowledge', '2026_12_31_000001_add_wallet_subscription_billing', '2027_01_13_000001_create_billing_addons', '2027_01_13_000002_create_billing_checkouts', '2027_01_17_000001_create_platform_gateways', '2026_11_30_000007_create_platform_webhook_events', '2027_01_28_000001_create_trials_and_platform_mails'] as $m) {
            (require database_path('migrations/'.$m.'.php'))->up();
        }
        // The menu around the screens asks for tables of its own.
        $this->app->bind(AdminShellComposer::class, fn () => new class
        {
            public function compose($view): void
            {
                $view->with(['shellUser' => auth()->user(), 'shellSites' => collect()]);
            }
        });
        $this->owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->member = User::create(['name' => 'Member', 'email' => 'member@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->workspace = app(AiCredits::class)->workspace($this->owner);
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $this->member->id, 'role' => 'editor', 'created_at' => now(), 'updated_at' => now()]);
        $this->basic = $this->plan('basic', 'Basic', 50000, 500000, ['ai.assistants' => 1, 'ai.monthly_credits' => 100]);
        $this->pro = $this->plan('pro', 'Pro', 150000, 1500000, ['ai.assistants' => 5, 'ai.monthly_credits' => 1000, 'ai.content_generation' => null]);
    }

    /** The platform owner, whose email address is confirmed like everybody's here. */
    private function boss(): User
    {
        $boss = User::create(['name' => 'Boss', 'email' => 'boss@example.test', 'password' => 'password', 'role' => 'super_admin']);
        User::query()->update(['email_verified_at' => now()]);
        $this->owner->refresh();
        $this->member->refresh();

        return $boss->refresh();
    }

    private function plan(string $code, string $name, int $monthly, int $annual, array $features): string
    {
        $id = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $id, 'code' => $code, 'name' => $name, 'category' => 'ecommerce', 'version' => 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['INR', 'USD'] as $currency) {
            DB::table('billing_plan_prices')->insert([['plan_id' => $id, 'currency' => $currency, 'interval' => 'monthly', 'amount_minor' => $monthly], ['plan_id' => $id, 'currency' => $currency, 'interval' => 'annual', 'amount_minor' => $annual]]);
        }
        foreach ($features as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $id, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }

        return $id;
    }

    /** An add-on on sale. @param array<string, mixed> $with */
    private function addon(array $with = []): string
    {
        $id = (string) Str::uuid();
        DB::table('billing_addons')->insert($with + ['id' => $id, 'name' => 'Extra assistant', 'feature_key' => 'ai.assistants', 'amount' => 1, 'repeats' => true, 'monthly_minor' => 10000, 'annual_minor' => 100000, 'once_minor' => null, 'most' => 5, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** Puts money in a wallet of which the platform holds ₹2,000 back. */
    private function fund(int $minor, ?User $user = null, int $hold = 200000): void
    {
        $user ??= $this->owner;
        $w = app(WalletService::class)->account($user);
        DB::table('wallet_accounts')->where('user_id', $user->id)->update(['balance_minor' => (int) $w->balance_minor + $minor, 'security_fee_minor' => $hold]);
    }

    private function balance(): int
    {
        return (int) DB::table('wallet_accounts')->where('user_id', $this->owner->id)->value('balance_minor');
    }

    /** Presses "Pay" on the plans page, with the amount that stands there. @param array<string, int> $addons */
    private function buy(string $plan, string $interval = 'monthly', ?string $ref = null, array $addons = [], ?User $as = null, ?int $due = null): TestResponse
    {
        try {
            $due ??= app(WalletBilling::class)->quote($this->workspace->id, $plan, $interval, $addons)['due'];
        } catch (ValidationException) {
            $due = 0;
        }

        return $this->actingAs($as ?? $this->owner)->postJson('/billing/checkout?workspace='.$this->workspace->id, ['plan' => $plan, 'interval' => $interval, 'addons' => $addons, 'due' => $due, 'reference' => $ref ?? (string) Str::uuid()]);
    }
}
