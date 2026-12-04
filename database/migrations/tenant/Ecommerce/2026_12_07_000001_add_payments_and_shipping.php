<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Online payments, shipping charges and fulfilment (design/notes/PAYMENTS.md §1): what an order
 * paid for shipping and cash on delivery, how it was paid, where it went; one row per payment
 * attempt with a gateway; the shipping weight of products.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('cod_fee_minor')->default(0);
            $table->string('shipping_mode', 20)->nullable();
            $table->string('payment_provider', 30)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('courier', 60)->nullable();
            $table->string('tracking_number', 60)->nullable();
            $table->string('tracking_url', 500)->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->index(['payment_status', 'created_at']);
        });

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('mode', 10)->default('test');
            $table->string('gateway_order_id', 120)->nullable();
            $table->string('gateway_payment_id', 120)->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3)->default('INR');
            $table->string('status', 20)->default('created');
            $table->string('error', 300)->nullable();
            $table->jsonb('payload')->default('{}');
            $table->timestamps();
            $table->unique(['provider', 'gateway_order_id']);
            $table->index(['order_id', 'created_at']);
        });
        DB::statement("alter table order_payments add constraint order_payments_status_check check (status in ('created', 'paid', 'failed', 'cancelled'))");

        Schema::table('site_products', function (Blueprint $table) {
            $table->unsignedInteger('weight_grams')->nullable();
        });
        DB::statement('alter table site_products add constraint site_products_weight_check check (weight_grams is null or (weight_grams >= 1 and weight_grams <= 100000))');
    }

    public function down(): void
    {
        DB::statement('alter table site_products drop constraint if exists site_products_weight_check');
        Schema::table('site_products', fn (Blueprint $table) => $table->dropColumn('weight_grams'));
        Schema::dropIfExists('order_payments');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_status', 'created_at']);
            $table->dropColumn(['cod_fee_minor', 'shipping_mode', 'payment_provider', 'paid_at', 'courier', 'tracking_number', 'tracking_url', 'shipped_at', 'delivered_at']);
        });
    }
};
