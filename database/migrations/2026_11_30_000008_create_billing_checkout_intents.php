<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_checkout_intents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $table->foreignUuid('plan_id')->constrained('billing_plans')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->char('currency', 3);
            $table->string('interval', 12);
            $table->unsignedBigInteger('amount_minor');
            $table->string('provider', 20);
            $table->string('status', 24);
            $table->string('provider_session_id')->nullable()->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("alter table billing_checkout_intents add constraint checkout_provider_currency_check check ((currency = 'INR' and provider = 'razorpay') or (currency = 'USD' and provider = 'stripe'))");
            DB::statement("alter table billing_checkout_intents add constraint checkout_status_check check (status in ('pending', 'expired', 'session_created', 'paid', 'failed'))");
            DB::statement('alter table billing_checkout_intents add constraint checkout_positive_amount_check check (amount_minor > 0)');
            DB::statement("create unique index checkout_one_pending_per_workspace on billing_checkout_intents (workspace_id) where status in ('pending', 'session_created')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_checkout_intents');
    }
};
