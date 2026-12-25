<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two-way sync with a host's Google or Outlook calendar.
 * Out: each booking becomes one event there (moved, not copied; removed on cancel).
 * In: the host's other events block time, keeping only start, end and the provider's id, never titles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('provider', 16);
            $t->string('account_email', 255)->nullable();
            // Encrypted by the model; never shown, logged or returned in JSON.
            $t->text('access_token')->nullable();
            $t->text('refresh_token')->nullable();
            $t->timestamp('token_expires_at')->nullable();
            $t->string('status', 20)->default('active');
            $t->boolean('check_busy')->default(true);
            $t->boolean('add_bookings')->default(true);
            // Google syncToken or Microsoft deltaLink: "what changed since last time". Encrypted too.
            $t->text('sync_token')->nullable();
            $t->timestamp('full_synced_at')->nullable();
            $t->timestamp('last_synced_at')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id', 'provider']);
            $t->index(['status', 'last_synced_at']);
        });

        Schema::create('cal_busy_times', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connection_id')->constrained('cal_connections')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('external_id', 255);
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->unique(['connection_id', 'external_id']);
            $t->index(['user_id', 'starts_at']);
        });

        // Which event in which calendar stands for which booking. Checked before creating, so retries never add a copy.
        Schema::create('cal_booking_external_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained('cal_bookings')->cascadeOnDelete();
            $t->foreignId('connection_id')->constrained('cal_connections')->cascadeOnDelete();
            $t->string('external_id', 255);
            $t->unsignedInteger('synced_sequence')->default(0);
            $t->timestamps();
            $t->unique(['booking_id', 'connection_id']);
            $t->index(['connection_id', 'external_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE cal_connections ADD CONSTRAINT cal_connection_provider_check CHECK (provider IN ('google', 'microsoft'))");
            DB::statement("ALTER TABLE cal_connections ADD CONSTRAINT cal_connection_status_check CHECK (status IN ('active', 'needs_reconnect'))");
            DB::statement('ALTER TABLE cal_busy_times ADD CONSTRAINT cal_busy_period_check CHECK (ends_at > starts_at)');
        }

        // Existing plans keep their behaviour: sync is off until an admin turns it on.
        foreach (DB::table('billing_plans')->pluck('id') as $id) {
            DB::table('billing_plan_features')->insertOrIgnore(['plan_id' => $id, 'feature_key' => 'calendar.sync', 'enabled' => false, 'limit_quantity' => null]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_booking_external_events');
        Schema::dropIfExists('cal_busy_times');
        Schema::dropIfExists('cal_connections');
        DB::table('billing_plan_features')->where('feature_key', 'calendar.sync')->delete();
    }
};
