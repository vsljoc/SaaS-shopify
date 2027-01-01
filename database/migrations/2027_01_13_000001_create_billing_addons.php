<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_plans', function (Blueprint $t) {
            $t->string('summary', 200)->nullable();
            $t->boolean('highlighted')->default(false);
            // A plan somebody once paid for stays for its receipts, out of sight.
            $t->timestamp('deleted_at')->nullable();
        });

        // What can be added to a plan: more of one feature, or a service done by hand (no feature).
        Schema::create('billing_addons', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 120);
            $t->string('summary', 200)->nullable();
            $t->string('feature_key', 100)->nullable();
            $t->unsignedBigInteger('amount')->nullable();
            $t->boolean('repeats')->default(true);
            $t->unsignedBigInteger('monthly_minor')->nullable();
            $t->unsignedBigInteger('annual_minor')->nullable();
            $t->unsignedBigInteger('once_minor')->nullable();
            $t->unsignedSmallInteger('most')->default(1);
            $t->string('category', 32)->nullable();
            $t->boolean('active')->default(false);
            $t->timestamps();
        });

        // What a workspace bought. It keeps its own price and size, so changing an add-on changes nothing for its buyers.
        Schema::create('billing_workspace_addons', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->foreignUuid('addon_id')->nullable()->constrained('billing_addons')->nullOnDelete();
            $t->string('name', 120);
            $t->string('feature_key', 100)->nullable();
            $t->unsignedBigInteger('amount')->nullable();
            $t->boolean('repeats');
            $t->unsignedSmallInteger('quantity');
            $t->unsignedBigInteger('monthly_minor')->nullable();
            $t->unsignedBigInteger('annual_minor')->nullable();
            $t->unsignedBigInteger('once_minor')->nullable();
            $t->boolean('auto_renew')->default(true);
            // Ends with the plan's period. Empty for what is paid once.
            $t->timestamp('period_ends_at')->nullable();
            // For a service: when the platform owner did it.
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'feature_key', 'period_ends_at']);
            $t->index('addon_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_workspace_addons');
        Schema::dropIfExists('billing_addons');
        Schema::table('billing_plans', fn (Blueprint $t) => $t->dropColumn(['summary', 'highlighted', 'deleted_at']));
    }
};
