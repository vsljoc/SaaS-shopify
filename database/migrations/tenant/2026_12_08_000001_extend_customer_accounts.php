<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shopper account settings (design/notes/ACCOUNT.md §1): who each saved address is for, the
 * store news opt-in, and when an account was deleted (its personal details are then removed and
 * the orders stay with the store).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->string('name', 120)->nullable();
            $table->string('phone', 20)->nullable();
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('marketing_opt_in')->default(false);
            $table->timestamp('deleted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['marketing_opt_in', 'deleted_at']));
        Schema::table('customer_addresses', fn (Blueprint $table) => $table->dropColumn(['name', 'phone']));
    }
};
