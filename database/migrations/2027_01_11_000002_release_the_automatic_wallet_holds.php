<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Wallets opened with the automatic hold of ₹2,000 get it back to spend. Any other amount was set by hand and stays. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('wallet_accounts')->where('security_fee_minor', 200000)->update(['security_fee_minor' => 0, 'updated_at' => now()]);
    }

    /** Which wallets had the hold is not known any more, and money people may have spent cannot be held again. */
    public function down(): void {}
};
