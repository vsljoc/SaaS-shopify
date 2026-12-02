<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 80);
            $table->string('category', 32);
            $table->unsignedInteger('version');
            $table->string('name', 120);
            $table->boolean('active')->default(false);
            $table->timestamp('effective_at')->nullable();
            $table->timestamps();
            $table->unique(['code', 'category', 'version']);
        });

        Schema::create('billing_plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('plan_id')->constrained('billing_plans')->restrictOnDelete();
            $table->char('currency', 3);
            $table->string('interval', 12);
            $table->unsignedBigInteger('amount_minor');
            $table->unique(['plan_id', 'currency', 'interval']);
        });

        Schema::create('billing_plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('plan_id')->constrained('billing_plans')->restrictOnDelete();
            $table->string('feature_key', 100);
            $table->boolean('enabled')->default(false);
            $table->unsignedBigInteger('limit_quantity')->nullable();
            $table->unique(['plan_id', 'feature_key']);
        });

        Schema::create('billing_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $table->foreignUuid('plan_id')->constrained('billing_plans')->restrictOnDelete();
            $table->string('status', 32);
            $table->timestamp('period_starts_at');
            $table->timestamp('period_ends_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status', 'period_ends_at']);
        });

        Schema::create('billing_usage_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $table->string('feature_key', 100);
            $table->date('period_start');
            $table->unsignedBigInteger('used')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'feature_key', 'period_start']);
        });

        Schema::create('billing_usage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $table->string('feature_key', 100);
            $table->date('period_start');
            $table->unsignedBigInteger('quantity');
            $table->string('reference', 120);
            $table->timestamps();
            $table->unique(['workspace_id', 'reference']);
        });

        Schema::create('billing_admin_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('feature_key', 100);
            $table->boolean('enabled');
            $table->unsignedBigInteger('limit_quantity')->nullable();
            $table->text('reason');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['workspace_id', 'feature_key', 'expires_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("alter table billing_plans add constraint billing_plan_category_check check (category in ('ecommerce', 'dynamic_website'))");
            DB::statement("alter table billing_plan_prices add constraint billing_price_currency_check check (currency in ('INR', 'USD'))");
            DB::statement("alter table billing_plan_prices add constraint billing_price_interval_check check (interval in ('monthly', 'annual'))");
            DB::statement("alter table billing_subscriptions add constraint billing_subscription_status_check check (status in ('pending', 'trialing', 'active', 'past_due', 'cancelled', 'expired', 'suspended'))");
            DB::statement('alter table billing_subscriptions add constraint billing_subscription_period_check check (period_ends_at > period_starts_at)');
            DB::statement("create unique index billing_one_current_subscription on billing_subscriptions (workspace_id) where status in ('trialing', 'active', 'past_due')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_admin_overrides');
        Schema::dropIfExists('billing_usage_events');
        Schema::dropIfExists('billing_usage_counters');
        Schema::dropIfExists('billing_subscriptions');
        Schema::dropIfExists('billing_plan_features');
        Schema::dropIfExists('billing_plan_prices');
        Schema::dropIfExists('billing_plans');
    }
};
