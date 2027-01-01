<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Coupon codes; the GST inside prices, per product and per line of an order; and the invoice of an order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $t): void {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('kind', 10); // percent | amount | shipping
            $t->unsignedBigInteger('value')->default(0); // percent, or paise
            $t->unsignedBigInteger('max_minor')->nullable();
            $t->unsignedBigInteger('min_order_minor')->default(0);
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->unsignedInteger('max_uses')->nullable();
            $t->boolean('once_each')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('orders', function (Blueprint $t): void {
            $t->foreignId('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $t->string('coupon_code', 30)->nullable();
            $t->unsignedBigInteger('discount_minor')->default(0);
            $t->string('invoice_number', 30)->nullable()->unique();
            $t->timestamp('invoiced_at')->nullable();
            $t->jsonb('invoice_seller')->nullable();
        });
        Schema::table('order_items', function (Blueprint $t): void {
            $t->unsignedInteger('tax_rate')->default(0); // hundredths of a percent
            $t->unsignedBigInteger('tax_minor')->default(0);
            $t->unsignedBigInteger('discount_minor')->default(0);
            $t->string('hsn_code', 10)->nullable();
        });
        Schema::table('site_products', function (Blueprint $t): void {
            $t->unsignedInteger('tax_rate')->nullable(); // null: the rate of the store
            $t->string('hsn_code', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_products', fn (Blueprint $t) => $t->dropColumn(['tax_rate', 'hsn_code']));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn(['tax_rate', 'tax_minor', 'discount_minor', 'hsn_code']));
        Schema::table('orders', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('coupon_id');
            $t->dropColumn(['coupon_code', 'discount_minor', 'invoice_number', 'invoiced_at', 'invoice_seller']);
        });
        Schema::dropIfExists('coupons');
    }
};
