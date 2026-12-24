<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Built-in video (LiveKit): a random room and host key per booking, a random join key per attendee,
 * attendance from webhooks, and a log of webhook ids so a repeated event is ignored.
 */
return new class extends Migration
{
    public function up(): void
    {
        $pgsql = DB::getDriverName() === 'pgsql';

        Schema::table('cal_bookings', function (Blueprint $t) {
            $t->string('room_name', 64)->nullable()->unique();
            $t->string('host_join_key', 64)->nullable()->unique();
            $t->timestamp('host_joined_at')->nullable();
            $t->timestamp('room_closed_at')->nullable();
        });
        Schema::table('cal_booking_attendees', function (Blueprint $t) {
            $t->string('join_key', 64)->nullable()->unique();
            $t->timestamp('joined_at')->nullable();
            $t->timestamp('last_joined_at')->nullable();
            $t->timestamp('left_at')->nullable();
            $t->unsignedInteger('seconds_in_meeting')->default(0);
            // A host removed this person: their link stops giving passes.
            $t->timestamp('removed_at')->nullable();
        });
        Schema::create('cal_video_events', function (Blueprint $t) {
            $t->id();
            $t->string('event_id', 100)->unique();
            $t->string('event', 40);
            $t->string('room_name', 64)->nullable()->index();
            $t->timestamp('created_at');
        });

        if ($pgsql) {
            DB::statement('ALTER TABLE cal_event_types DROP CONSTRAINT IF EXISTS cal_event_type_location_check');
            DB::statement("ALTER TABLE cal_event_types ADD CONSTRAINT cal_event_type_location_check CHECK (location IN ('custom_url', 'phone', 'in_person', 'built_in_video'))");
        }

        // Existing plans keep their behaviour: video stays off until an admin enables it.
        foreach (DB::table('billing_plans')->pluck('id') as $id) {
            DB::table('billing_plan_features')->insertOrIgnore(['plan_id' => $id, 'feature_key' => 'calendar.video', 'enabled' => false, 'limit_quantity' => 0]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("UPDATE cal_event_types SET location = 'custom_url' WHERE location = 'built_in_video'");
            DB::statement('ALTER TABLE cal_event_types DROP CONSTRAINT IF EXISTS cal_event_type_location_check');
            DB::statement("ALTER TABLE cal_event_types ADD CONSTRAINT cal_event_type_location_check CHECK (location IN ('custom_url', 'phone', 'in_person'))");
        }
        Schema::dropIfExists('cal_video_events');
        Schema::table('cal_booking_attendees', function (Blueprint $t) {
            $t->dropUnique(['join_key']);
            $t->dropColumn(['join_key', 'joined_at', 'last_joined_at', 'left_at', 'seconds_in_meeting', 'removed_at']);
        });
        Schema::table('cal_bookings', function (Blueprint $t) {
            $t->dropUnique(['room_name']);
            $t->dropUnique(['host_join_key']);
            $t->dropColumn(['room_name', 'host_join_key', 'host_joined_at', 'room_closed_at']);
        });
        DB::table('billing_plan_features')->where('feature_key', 'calendar.video')->delete();
    }
};
