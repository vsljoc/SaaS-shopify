<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Prices from one place (design/notes/INVENTORY_PLAN.md, phase 8): a rule for each channel, and what each listing costs there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_channels', function (Blueprint $t) {
            // {"percent": 12, "fixed_minor": 0, "round": "nine", "rates": {"INR>USD": 84}, "below_cost": false}
            $t->json('price_rule')->nullable();
            // Since when prices are sent there. Empty: they are left alone.
            $t->timestamp('prices_on_at')->nullable();
            // Kept apart from the stock: a price that is refused never stops it.
            $t->string('price_error', 400)->nullable();
            $t->unsignedSmallInteger('price_failures')->default(0);
            $t->timestamp('price_next_try_at')->nullable();
        });

        Schema::table('inv_listings', function (Blueprint $t) {
            // What buyers pay there as far as we know.
            $t->unsignedBigInteger('price_minor')->nullable();
            $t->string('price_currency', 3)->nullable();
            // A price only for this listing, instead of the product's with the rule.
            $t->unsignedBigInteger('own_price_minor')->nullable();
            $t->boolean('price_kept')->default(false);
            // What it should be, and why it is not sent (PriceBook::HOLDS).
            $t->unsignedBigInteger('price_target_minor')->nullable();
            $t->string('price_hold', 12)->nullable();
            // The unusual price the seller said yes to.
            $t->unsignedBigInteger('price_ok_minor')->nullable();
            $t->timestamp('price_sent_at')->nullable();
            $t->string('price_error', 400)->nullable();
            $t->unsignedSmallInteger('price_failures')->default(0);
            $t->timestamp('price_retry_at')->nullable();
            $t->index(['channel_id', 'price_hold']);
        });

        // Every change of a price: here, sent to a channel, or seen at one. Only added to.
        Schema::create('inv_price_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $t->foreignId('channel_id')->nullable()->constrained('inv_channels')->cascadeOnDelete();
            $t->string('what', 10);
            $t->unsignedBigInteger('old_minor')->nullable();
            $t->unsignedBigInteger('new_minor')->nullable();
            $t->string('currency', 3);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('happened_at');
            $t->index(['item_id', 'id']);
            $t->index(['workspace_id', 'happened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_price_changes');
        Schema::table('inv_listings', function (Blueprint $t) {
            $t->dropIndex(['channel_id', 'price_hold']);
            $t->dropColumn(['price_minor', 'price_currency', 'own_price_minor', 'price_kept', 'price_target_minor', 'price_hold', 'price_ok_minor', 'price_sent_at', 'price_error', 'price_failures', 'price_retry_at']);
        });
        Schema::table('inv_channels', fn (Blueprint $t) => $t->dropColumn(['price_rule', 'prices_on_at', 'price_error', 'price_failures', 'price_next_try_at']));
    }
};
