<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cart lines and order lines point at the exact variant bought; orders keep a snapshot of it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->foreignId('variant_id')->nullable()->constrained('site_product_variants')->cascadeOnDelete();
        });
        DB::statement('update cart_items set variant_id = (select v.id from site_product_variants v where v.product_id = cart_items.product_id order by v.position, v.id limit 1)');
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique(['cart_id', 'product_id']);
            $table->unique(['cart_id', 'variant_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('variant_id')->nullable()->constrained('site_product_variants')->nullOnDelete();
            $table->string('variant_title', 160)->default('');
            $table->string('sku', 64)->default('');
        });
        DB::statement('update order_items set variant_id = (select v.id from site_product_variants v where v.product_id = order_items.product_id order by v.position, v.id limit 1) where product_id is not null');
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('variant_id');
            $table->dropColumn(['variant_title', 'sku']);
        });
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique(['cart_id', 'variant_id']);
            $table->unique(['cart_id', 'product_id']);
            $table->dropConstrainedForeignId('variant_id');
        });
    }
};
