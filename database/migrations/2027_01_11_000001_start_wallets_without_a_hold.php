<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A new wallet has no security hold, so the first rupee can already pay for a plan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_accounts', fn (Blueprint $t) => $t->unsignedBigInteger('security_fee_minor')->default(0)->change());
    }

    public function down(): void
    {
        Schema::table('wallet_accounts', fn (Blueprint $t) => $t->unsignedBigInteger('security_fee_minor')->default(200000)->change());
    }
};
