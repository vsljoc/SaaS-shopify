<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Several places for one stock, bundles, purchase orders and low-stock emails (design/notes/INVENTORY_PLAN.md, phase 6). */
return new class extends Migration
{
    public function up(): void
    {
        // Warehouses, shops, shelves. Without a row here all stock is in one place, and nobody has to name it.
        Schema::create('inv_places', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('note', 300)->nullable();
            // Whatever is not said to be somewhere else is here.
            $t->boolean('is_main')->default(false);
            // Removed places stay for the history.
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'removed_at']);
        });
        DB::statement('create unique index inv_places_main_unique on inv_places (workspace_id) where is_main and removed_at is null');

        // Pieces at every place but the main one, which has the rest: inv_items.on_hand less these.
        Schema::create('inv_place_stock', function (Blueprint $t) {
            $t->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $t->foreignId('place_id')->constrained('inv_places')->cascadeOnDelete();
            $t->integer('on_hand')->default(0);
            $t->primary(['item_id', 'place_id']);
            $t->index('place_id');
        });

        // What one bundle or pack is made of.
        Schema::create('inv_item_parts', function (Blueprint $t) {
            $t->foreignId('bundle_id')->constrained('inv_items')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $t->unsignedInteger('pieces');
            $t->primary(['bundle_id', 'item_id']);
            $t->index('item_id');
        });

        // What the bundle was made of when this line was sold: a cancelled one gives back exactly that.
        Schema::create('inv_line_parts', function (Blueprint $t) {
            $t->foreignId('order_line_id')->constrained('inv_order_lines')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $t->unsignedInteger('pieces');
            $t->unsignedBigInteger('unit_cost_minor')->nullable();
            $t->primary(['order_line_id', 'item_id']);
            $t->index('item_id');
        });

        Schema::create('inv_suppliers', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('email', 190)->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'archived_at', 'name']);
        });

        Schema::create('inv_purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->unsignedInteger('seq');
            $t->foreignId('supplier_id')->constrained('inv_suppliers')->cascadeOnDelete();
            // Where the pieces go; empty = the main place.
            $t->foreignId('place_id')->nullable()->constrained('inv_places')->nullOnDelete();
            $t->string('status', 12)->default('draft');
            $t->string('currency', 3)->default('INR');
            $t->date('ordered_on')->nullable();
            $t->date('expected_on')->nullable();
            $t->string('note', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'seq']);
            $t->index(['workspace_id', 'status', 'expected_on']);
        });

        Schema::create('inv_purchase_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('inv_purchases')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $t->unsignedInteger('pieces');
            $t->unsignedInteger('received')->default(0);
            $t->unsignedBigInteger('unit_cost_minor')->nullable();
            $t->timestamps();
            $t->unique(['purchase_id', 'item_id']);
            $t->index('item_id');
        });

        Schema::table('inv_items', function (Blueprint $t) {
            $t->boolean('is_bundle')->default(false);
            // What the last low-stock email said about it: "low" or "out". Empty again once there is enough.
            $t->string('low_told', 4)->nullable();
        });
        Schema::table('inv_movements', function (Blueprint $t) {
            $t->foreignId('place_id')->nullable();
            // Carried from place_id to to_place_id: quantity is 0, because the stock as a whole stays the same.
            $t->foreignId('to_place_id')->nullable();
            $t->unsignedInteger('moved')->nullable();
            $t->foreignId('purchase_id')->nullable();
        });
        // Which place its sales are taken from first; empty = the main place.
        Schema::table('inv_channels', function (Blueprint $t) {
            $t->foreignId('place_id')->nullable();
        });
        Schema::table('inv_settings', function (Blueprint $t) {
            $t->boolean('low_mail')->default(false);
            $t->json('low_mail_to')->nullable();
            $t->timestamp('low_mailed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inv_settings', fn (Blueprint $t) => $t->dropColumn(['low_mail', 'low_mail_to', 'low_mailed_at']));
        Schema::table('inv_channels', fn (Blueprint $t) => $t->dropColumn('place_id'));
        Schema::table('inv_movements', fn (Blueprint $t) => $t->dropColumn(['place_id', 'to_place_id', 'moved', 'purchase_id']));
        Schema::table('inv_items', fn (Blueprint $t) => $t->dropColumn(['is_bundle', 'low_told']));
        foreach (['inv_purchase_lines', 'inv_purchases', 'inv_suppliers', 'inv_line_parts', 'inv_item_parts', 'inv_place_stock', 'inv_places'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
