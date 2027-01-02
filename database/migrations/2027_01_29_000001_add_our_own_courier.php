<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What parcels with the platform's own courier (BharatShip) need: our cost, the price agreed to, money held for a return, and cash collected. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ship_parcels', function (Blueprint $t): void {
            // What the courier charges the platform. Never shown to the seller.
            $t->bigInteger('cost_minor')->nullable();
            // The price the seller saw: the booking is refused when it costs more by then.
            $t->bigInteger('agreed_minor')->nullable();
            $t->bigInteger('hold_minor')->default(0);
            $t->string('hold_state', 10)->default('none');
            $t->bigInteger('fixed_minor')->default(0);
            $t->string('cash_state', 10)->default('none');
            $t->timestamp('cash_paid_at')->nullable();
            $t->index(['cash_state', 'closed_at']);
        });
        Schema::table('ship_terms', function (Blueprint $t): void {
            $t->unsignedInteger('ours_percent')->nullable();
            $t->bigInteger('ours_fixed_minor')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ship_terms', fn (Blueprint $t) => $t->dropColumn(['ours_percent', 'ours_fixed_minor']));
        Schema::table('ship_parcels', function (Blueprint $t): void {
            $t->dropIndex(['cash_state', 'closed_at']);
            $t->dropColumn(['cost_minor', 'agreed_minor', 'hold_minor', 'hold_state', 'fixed_minor', 'cash_state', 'cash_paid_at']);
        });
    }
};
