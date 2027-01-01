<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A plan belongs to a person, not to a kind of site: there can be plans for chatbots, for bookings and for everything. */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow(['all', 'ecommerce', 'dynamic_website', 'chatbot', 'booking']);
    }

    public function down(): void
    {
        $this->allow(['ecommerce', 'dynamic_website']);
    }

    /** @param list<string> $kinds */
    private function allow(array $kinds): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('alter table billing_plans drop constraint if exists billing_plan_category_check');
        DB::statement("alter table billing_plans add constraint billing_plan_category_check check (category in ('".implode("', '", $kinds)."'))");
    }
};
