<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlist_items', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('site_products')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['customer_id', 'product_id']);
            $t->index('product_id');
        });
        Schema::table('carts', function (Blueprint $t): void {
            $t->timestamp('reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('carts', fn (Blueprint $t) => $t->dropColumn('reminded_at'));
        Schema::dropIfExists('wishlist_items');
    }
};
