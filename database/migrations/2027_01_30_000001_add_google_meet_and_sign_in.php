<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Google Meet as a place for meetings, and the Google account somebody signs in with. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('google_id', 64)->nullable()->unique());
        $this->places("'custom_url', 'phone', 'in_person', 'built_in_video', 'google_meet'");
    }

    public function down(): void
    {
        // Meet needs the code that goes away with this; the meeting types stay, without a link.
        DB::table('cal_event_types')->where('location', 'google_meet')->update(['location' => 'phone', 'is_active' => false]);
        $this->places("'custom_url', 'phone', 'in_person', 'built_in_video'");
        Schema::table('users', function (Blueprint $t): void {
            $t->dropUnique(['google_id']);
            $t->dropColumn('google_id');
        });
    }

    private function places(string $list): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cal_event_types DROP CONSTRAINT IF EXISTS cal_event_type_location_check');
            DB::statement("ALTER TABLE cal_event_types ADD CONSTRAINT cal_event_type_location_check CHECK (location IN ({$list}))");
        }
    }
};
