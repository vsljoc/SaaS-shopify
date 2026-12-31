<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One stock for every store and marketplace of a seller (design/notes/INVENTORY_PLAN.md).
 * Everything carries workspace_id. Movements, orders and order lines are kept for analytics.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_items', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->string('sku', 100);
            $t->string('name', 255);
            // What the seller owns. Below zero = sold more than there was.
            $t->integer('on_hand')->default(0);
            // Pieces kept back: channels are offered on_hand - buffer.
            $t->unsignedInteger('buffer')->default(0);
            $t->unsignedInteger('low_at')->default(5);
            $t->unsignedBigInteger('cost_minor')->nullable();
            $t->unsignedBigInteger('price_minor')->nullable();
            $t->string('currency', 3)->default('INR');
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'sku']);
            $t->index(['workspace_id', 'archived_at', 'name']);
        });

        Schema::create('inv_channels', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            // "site" for an own store, otherwise a marketplace of MarketplaceCatalog.
            $t->string('kind', 20);
            $t->string('name', 120);
            // An own store. Always read through the sites table, so a removed site is never used.
            $t->string('tenant_id')->nullable();
            // Encrypted by the model; never shown, logged or returned in JSON.
            $t->text('credentials')->nullable();
            $t->text('access_token')->nullable();
            $t->timestamp('token_expires_at')->nullable();
            $t->json('settings')->nullable();
            $t->string('status', 12)->default('review');
            $t->string('last_error', 400)->nullable();
            $t->unsignedSmallInteger('failures')->default(0);
            $t->timestamp('next_try_at')->nullable();
            // Orders placed before this moment never change the stock.
            $t->timestamp('counting_from')->nullable();
            $t->timestamp('orders_checked_at')->nullable();
            $t->timestamp('listings_read_at')->nullable();
            $t->timestamp('synced_at')->nullable();
            // One run at a time, and one waiting job at a time.
            $t->timestamp('busy_until')->nullable();
            $t->timestamp('queued_at')->nullable();
            $t->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            // Disconnected channels stay, without keys, so old sales keep their channel.
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'removed_at']);
            $t->index(['status', 'next_try_at']);
        });
        // A store belongs to one inventory at a time.
        DB::statement('create unique index inv_channels_site_unique on inv_channels (tenant_id) where removed_at is null and tenant_id is not null');

        // One thing for sale on a channel, and the shared product it takes its stock from.
        Schema::create('inv_listings', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('channel_id')->constrained('inv_channels')->cascadeOnDelete();
            $t->foreignId('item_id')->nullable()->constrained('inv_items')->nullOnDelete();
            $t->string('external_id', 191);
            $t->string('sku', 191)->default('');
            $t->string('title', 255)->default('');
            // The stock the channel shows, as far as we know. Null = unknown or not tracked there.
            $t->integer('quantity')->nullable();
            $t->integer('shown')->nullable(); // the last number we know it showed, kept while quantity is empty
            // The channel ships this from its own warehouse: we read it but never set its stock.
            $t->boolean('fulfilled_by_channel')->default(false);
            $t->json('meta')->nullable();
            // Own stores: the last correction of ours that is part of quantity.
            $t->unsignedBigInteger('last_sync_id')->default(0);
            $t->timestamp('sent_at')->nullable();
            $t->string('error', 400)->nullable();
            $t->unsignedSmallInteger('failures')->default(0);
            $t->timestamp('retry_at')->nullable();
            $t->timestamp('gone_at')->nullable();
            $t->timestamps();
            $t->unique(['channel_id', 'external_id']);
            $t->index(['channel_id', 'sku']);
            $t->index(['item_id', 'channel_id']);
        });

        // Only ever added to.
        Schema::create('inv_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $t->foreignId('channel_id')->nullable()->constrained('inv_channels')->nullOnDelete();
            $t->string('kind', 16);
            $t->integer('quantity');
            $t->integer('balance');
            $t->unsignedBigInteger('unit_price_minor')->nullable();
            $t->unsignedBigInteger('unit_cost_minor')->nullable();
            $t->string('currency', 3)->nullable();
            $t->foreignId('order_id')->nullable();
            $t->string('note', 300)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('happened_at');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['workspace_id', 'happened_at']);
            $t->index(['item_id', 'id']);
            $t->index(['channel_id', 'happened_at']);
        });

        // Orders of every channel, own stores included. No names, addresses or phone numbers.
        Schema::create('inv_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('channel_id')->constrained('inv_channels')->cascadeOnDelete();
            $t->string('external_id', 191);
            $t->string('number', 100);
            $t->string('status', 12);
            $t->string('currency', 3)->default('INR');
            $t->unsignedBigInteger('total_minor')->default(0);
            // False = placed before the channel was started, so it never touched the stock.
            $t->boolean('counted')->default(true);
            $t->timestamp('ordered_at');
            $t->timestamps();
            $t->unique(['channel_id', 'external_id']);
            $t->index(['workspace_id', 'ordered_at']);
        });

        Schema::create('inv_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('inv_orders')->cascadeOnDelete();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('item_id')->nullable()->constrained('inv_items')->nullOnDelete();
            $t->foreignId('listing_id')->nullable()->constrained('inv_listings')->nullOnDelete();
            $t->string('external_id', 191);
            $t->string('sku', 191)->default('');
            $t->string('title', 255)->default('');
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('cancelled')->default(0);
            $t->unsignedBigInteger('unit_price_minor')->default(0);
            // Pieces this line has taken off the shared stock so far.
            $t->unsignedInteger('taken')->default(0);
            $t->timestamps();
            $t->unique(['order_id', 'external_id']);
            $t->index(['item_id', 'created_at']);
        });

        // Changes of a store already taken over but not yet ticked off there (a crash in between is harmless).
        Schema::create('inv_absorbed', function (Blueprint $t) {
            $t->foreignId('channel_id')->constrained('inv_channels')->cascadeOnDelete();
            $t->unsignedBigInteger('change_id');
            $t->primary(['channel_id', 'change_id']);
        });
    }

    public function down(): void
    {
        foreach (['inv_absorbed', 'inv_order_lines', 'inv_orders', 'inv_movements', 'inv_listings', 'inv_channels', 'inv_items'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
