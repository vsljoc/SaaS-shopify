<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_subscriptions', function (Blueprint $t) {
            // What the current period cost, so a plan change can credit unused time fairly.
            $t->char('currency', 3)->nullable();
            $t->string('interval', 12)->nullable();
            $t->unsignedBigInteger('price_minor')->nullable();
            $t->boolean('auto_renew')->default(false);
            $t->unsignedBigInteger('payer_user_id')->nullable();
            $t->timestamp('renewal_failed_at')->nullable();
            $t->timestamp('reminded_for_period_end')->nullable();
        });

        // One row per payment for a plan, paid from the owner's wallet.
        Schema::create('billing_invoices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('number', 24)->unique();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->foreignUuid('subscription_id')->constrained('billing_subscriptions')->restrictOnDelete();
            $t->foreignUuid('plan_id')->constrained('billing_plans')->restrictOnDelete();
            $t->unsignedBigInteger('payer_user_id');
            $t->string('kind', 12);
            $t->char('currency', 3);
            $t->string('interval', 12);
            $t->unsignedBigInteger('amount_minor');
            $t->unsignedBigInteger('credit_minor')->default(0);
            $t->timestamp('period_starts_at');
            $t->timestamp('period_ends_at');
            $t->string('reference', 80)->unique();
            $t->timestamp('created_at');
            $t->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoices');
        Schema::table('billing_subscriptions', fn (Blueprint $t) => $t->dropColumn(['currency', 'interval', 'price_minor', 'auto_renew', 'payer_user_id', 'renewal_failed_at', 'reminded_for_period_end']));
    }
};
