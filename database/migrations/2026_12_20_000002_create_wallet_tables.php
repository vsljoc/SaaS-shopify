<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_accounts', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->restrictOnDelete();
            $table->char('currency', 3)->default('INR');
            $table->unsignedBigInteger('balance_minor')->default(0);
            $table->unsignedBigInteger('security_fee_minor')->default(200000);
            $table->timestamps();
        });
        Schema::create('wallet_deposits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 20)->default('pending');
            $table->string('provider_order_id')->nullable()->unique();
            $table->string('provider_payment_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
        Schema::create('wallet_withdrawals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('kind', 20)->default('ordinary');
            $table->string('status', 20)->default('requested');
            $table->text('payout_details_encrypted');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
        Schema::create('wallet_ledger', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->bigInteger('delta_minor');
            $table->unsignedBigInteger('balance_after_minor');
            $table->string('source_type', 24);
            $table->uuid('source_id');
            $table->timestamp('created_at');
            $table->unique(['source_type', 'source_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_ledger');
        Schema::dropIfExists('wallet_withdrawals');
        Schema::dropIfExists('wallet_deposits');
        Schema::dropIfExists('wallet_accounts');
    }
};
