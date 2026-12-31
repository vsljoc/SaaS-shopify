<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every change of a variant's stock, written in the same transaction as the stock itself
 * (App\Repositories\StockChangeRepository). The shared inventory reads the rows it has not taken yet;
 * in stores without it they are the stock history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_changes', function (Blueprint $table) {
            $table->id();
            // No foreign keys: the history outlives products and orders.
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->integer('quantity');
            $table->string('reason', 12);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('order_number', 20)->nullable();
            $table->unsignedBigInteger('unit_price_minor')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('taken_at')->nullable();
            $table->index(['variant_id', 'id']);
        });
        DB::statement('create index stock_changes_waiting on stock_changes (id) where taken_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_changes');
    }
};
