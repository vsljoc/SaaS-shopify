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
        Schema::create('billing_provider_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('plan_id')->constrained('billing_plans')->restrictOnDelete();
            $table->char('currency', 3);
            $table->string('interval', 12);
            $table->string('provider', 20);
            $table->string('provider_price_id', 120);
            $table->timestamps();
            $table->unique(['plan_id', 'currency', 'interval']);
            $table->unique(['provider', 'provider_price_id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("alter table billing_provider_prices add constraint provider_price_currency_check check ((currency = 'INR' and provider = 'razorpay') or (currency = 'USD' and provider = 'stripe'))");
            DB::statement("alter table billing_provider_prices add constraint provider_price_interval_check check (interval in ('monthly', 'annual'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_provider_prices');
    }
};
