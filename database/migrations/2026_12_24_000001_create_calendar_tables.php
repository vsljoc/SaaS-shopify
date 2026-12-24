<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $pgsql = DB::getDriverName() === 'pgsql';
        if ($pgsql) {
            DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        }

        Schema::create('cal_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->string('name', 80);
            $t->string('timezone', 64);
            $t->json('weekly');
            $t->json('overrides');
            $t->boolean('is_default')->default(false);
            $t->timestamps();
            $t->index(['workspace_id', 'user_id']);
        });

        Schema::create('cal_holidays', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->date('day');
            $t->string('name', 80);
            $t->boolean('is_enabled')->default(true);
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id', 'day']);
        });

        Schema::create('cal_event_types', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->string('slug', 60);
            $t->string('title', 120);
            $t->text('description')->nullable();
            $t->string('color', 7)->nullable();
            $t->string('kind', 16);
            $t->json('durations');
            $t->unsignedSmallInteger('slot_interval')->nullable();
            $t->foreignId('schedule_id')->nullable()->constrained('cal_schedules')->nullOnDelete();
            $t->string('location', 16);
            $t->string('location_details', 500)->nullable();
            $t->unsignedInteger('min_notice_minutes')->default(240);
            $t->unsignedSmallInteger('max_advance_days')->default(60);
            $t->unsignedSmallInteger('buffer_before')->default(0);
            $t->unsignedSmallInteger('buffer_after')->default(0);
            $t->unsignedSmallInteger('max_per_day')->nullable();
            $t->unsignedSmallInteger('max_per_week')->nullable();
            $t->unsignedInteger('seats')->default(1);
            $t->unsignedSmallInteger('max_reschedules')->default(3);
            $t->boolean('requires_approval')->default(false);
            $t->json('questions');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_hidden')->default(false);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['workspace_id', 'slug']);
        });

        Schema::create('cal_event_type_hosts', function (Blueprint $t) {
            $t->foreignId('event_type_id')->constrained('cal_event_types')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->unsignedSmallInteger('weight')->default(1);
            $t->boolean('is_active')->default(true);
            $t->primary(['event_type_id', 'user_id']);
        });

        Schema::create('cal_booking_pages', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->string('slug', 60)->unique();
            $t->string('title', 120);
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('cal_booking_page_event_types', function (Blueprint $t) {
            $t->foreignId('booking_page_id')->constrained('cal_booking_pages')->cascadeOnDelete();
            $t->foreignId('event_type_id')->constrained('cal_event_types')->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
            $t->primary(['booking_page_id', 'event_type_id']);
        });

        Schema::create('cal_contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->string('email', 255);
            $t->string('name', 120)->nullable();
            $t->string('phone', 32)->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'email']);
        });

        // One row per meeting; the people who booked it are in cal_booking_attendees.
        Schema::create('cal_bookings', function (Blueprint $t) {
            $t->id();
            $t->uuid('uid')->unique();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->foreignId('event_type_id')->constrained('cal_event_types')->restrictOnDelete();
            $t->foreignId('booking_page_id')->nullable()->constrained('cal_booking_pages')->nullOnDelete();
            $t->foreignId('host_id')->nullable()->constrained('users')->restrictOnDelete();
            // Plain timestamps holding UTC, like the rest of the schema: a timestamptz column would be read
            // in the connection's session zone, which is not the application's.
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('status', 20);
            $t->unsignedInteger('sequence')->default(0);
            $t->unsignedSmallInteger('reschedule_count')->default(0);
            // Copied from the event type, so later edits never change a meeting already booked.
            $t->string('title', 120);
            $t->string('location', 16);
            $t->string('location_details', 500)->nullable();
            $t->unsignedSmallInteger('buffer_before')->default(0);
            $t->unsignedSmallInteger('buffer_after')->default(0);
            $t->string('source', 20)->default('booking_page');
            $t->string('cancelled_by', 16)->nullable();
            $t->string('cancel_reason', 500)->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'status', 'starts_at']);
            $t->index(['host_id', 'starts_at']);
            $t->index(['event_type_id', 'starts_at']);
        });

        Schema::create('cal_booking_attendees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained('cal_bookings')->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained('cal_contacts')->nullOnDelete();
            $t->unsignedInteger('seat')->default(1);
            $t->string('name', 120);
            $t->string('email', 255);
            $t->string('phone', 32)->nullable();
            $t->string('timezone', 64);
            $t->json('answers')->nullable();
            $t->string('status', 16);
            $t->string('manage_key', 64)->unique();
            $t->uuid('idempotency_key')->nullable()->unique();
            $t->timestamps();
        });
        // A seat is taken once, and one person cannot book the same session twice.
        DB::statement("CREATE UNIQUE INDEX cal_one_person_per_seat ON cal_booking_attendees (booking_id, seat) WHERE status <> 'cancelled'");
        DB::statement("CREATE UNIQUE INDEX cal_one_booking_per_person ON cal_booking_attendees (booking_id, email) WHERE status <> 'cancelled'");

        Schema::create('cal_booking_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained('cal_bookings')->cascadeOnDelete();
            $t->string('action', 32);
            $t->string('actor', 40);
            $t->json('details')->nullable();
            $t->timestamp('created_at');
            $t->index(['booking_id', 'id']);
        });

        if ($pgsql) {
            DB::statement("ALTER TABLE cal_event_types ADD CONSTRAINT cal_event_type_kind_check CHECK (kind IN ('one_on_one', 'round_robin', 'group'))");
            DB::statement("ALTER TABLE cal_event_types ADD CONSTRAINT cal_event_type_location_check CHECK (location IN ('custom_url', 'phone', 'in_person'))");
            DB::statement('ALTER TABLE cal_event_types ADD CONSTRAINT cal_event_type_seats_check CHECK (seats > 0)');
            DB::statement("ALTER TABLE cal_bookings ADD CONSTRAINT cal_booking_status_check CHECK (status IN ('pending', 'confirmed', 'cancelled', 'completed', 'no_show'))");
            DB::statement('ALTER TABLE cal_bookings ADD CONSTRAINT cal_booking_period_check CHECK (ends_at > starts_at)');
            DB::statement("ALTER TABLE cal_booking_attendees ADD CONSTRAINT cal_attendee_status_check CHECK (status IN ('confirmed', 'cancelled'))");
            DB::statement('ALTER TABLE cal_booking_attendees ADD CONSTRAINT cal_attendee_email_check CHECK (email = lower(email))');
            // Last line of defence: one host can never hold two overlapping live meetings, even under races.
            DB::statement("ALTER TABLE cal_bookings ADD CONSTRAINT cal_no_double_booking EXCLUDE USING gist (host_id WITH =, tsrange(starts_at, ends_at) WITH &&) WHERE (host_id IS NOT NULL AND status IN ('pending', 'confirmed'))");
        }

        // Existing plans keep their behaviour; booking stays off until an admin publishes a plan version with it.
        foreach (DB::table('billing_plans')->pluck('id') as $id) {
            DB::table('billing_plan_features')->insertOrIgnore(['plan_id' => $id, 'feature_key' => 'calendar.event_types', 'enabled' => false, 'limit_quantity' => 0]);
        }
    }

    public function down(): void
    {
        foreach (['cal_booking_history', 'cal_booking_attendees', 'cal_bookings', 'cal_contacts', 'cal_booking_page_event_types', 'cal_booking_pages', 'cal_event_type_hosts', 'cal_event_types', 'cal_holidays', 'cal_schedules'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('billing_plan_features')->where('feature_key', 'calendar.event_types')->delete();
    }
};
