<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: reminder emails per meeting type (sent once, logged before sending),
 * and a private calendar feed per host so bookings appear in Google, Outlook or Apple Calendar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cal_event_types', function (Blueprint $t) {
            // Minutes before the start, e.g. [1440, 60]. Empty = no reminders.
            $t->json('reminders')->nullable();
            // A thank-you email an hour after the end, only when the meeting took place.
            $t->boolean('follow_up')->default(true);
        });
        // A good start for every existing type: 24 hours and 1 hour before.
        DB::table('cal_event_types')->update(['reminders' => json_encode([1440, 60])]);

        Schema::table('cal_bookings', function (Blueprint $t) {
            // When the current time was set (booked or moved). A reminder already due by then is skipped.
            $t->timestamp('times_set_at')->nullable();
        });
        DB::table('cal_bookings')->update(['times_set_at' => DB::raw('created_at')]);

        // One row per reminder sent. Written before sending; the unique rule stops doubles.
        // The sequence is part of the key, so a moved meeting gets its reminders again.
        Schema::create('cal_reminder_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained('cal_bookings')->cascadeOnDelete();
            $t->foreignId('attendee_id')->constrained('cal_booking_attendees')->cascadeOnDelete();
            $t->string('kind', 16);
            $t->unsignedInteger('sequence');
            $t->timestamp('created_at');
            $t->unique(['booking_id', 'attendee_id', 'kind', 'sequence'], 'cal_reminder_once');
        });

        // The secret in the feed link is the only credential; making a new one ends the old link.
        Schema::create('cal_calendar_feeds', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('feed_key', 64)->unique();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_calendar_feeds');
        Schema::dropIfExists('cal_reminder_log');
        Schema::table('cal_bookings', fn (Blueprint $t) => $t->dropColumn('times_set_at'));
        Schema::table('cal_event_types', fn (Blueprint $t) => $t->dropColumn(['reminders', 'follow_up']));
    }
};
