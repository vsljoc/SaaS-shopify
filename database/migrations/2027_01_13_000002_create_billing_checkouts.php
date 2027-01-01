<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What was paid for, line by line.
        Schema::table('billing_invoices', function (Blueprint $t) {
            $t->json('lines')->nullable();
        });

        // An order that waits for its payment. The id is also the reference of its invoice, so it is never charged twice.
        Schema::create('billing_checkouts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->json('quote');
            $t->foreignUuid('deposit_id')->constrained('wallet_deposits')->cascadeOnDelete();
            $t->json('payment');
            $t->string('status', 12)->default('open');
            $t->uuid('invoice_id')->nullable();
            $t->string('message', 300)->nullable();
            $t->timestamps();
            $t->index('deposit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_checkouts');
        Schema::table('billing_invoices', fn (Blueprint $t) => $t->dropColumn('lines'));
    }
};
