<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The platform's own payment accounts, entered in the console, and which of them took a deposit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_gateways', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30)->unique();
            $table->boolean('is_active')->default(false);
            $table->boolean('is_test_mode')->default(true);
            $table->text('api_key')->nullable();
            $table->text('api_secret')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->json('extra')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('wallet_deposits', function (Blueprint $table): void {
            $table->string('provider', 30)->default('razorpay');
            $table->string('mode', 10)->default('live');
            // How the buyer goes on to pay: a page to open or a form to post.
            $table->text('go')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_deposits', fn (Blueprint $table) => $table->dropColumn(['provider', 'mode', 'go']));
        Schema::dropIfExists('platform_gateways');
    }
};
