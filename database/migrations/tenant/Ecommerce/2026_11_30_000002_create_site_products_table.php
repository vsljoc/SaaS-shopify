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
        Schema::create('site_products', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 160);
            $table->text('description');
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3)->default('INR');
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->string('status', 16)->default('draft');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("alter table site_products add constraint site_product_status_check check (status in ('draft','published'))");
            DB::statement("alter table site_products add constraint site_product_currency_check check (currency = 'INR')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_products');
    }
};
