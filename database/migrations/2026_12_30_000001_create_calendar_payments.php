<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The workspace's own Stripe or Razorpay account. Money goes straight to it; keys are encrypted.
        Schema::create('cal_payment_accounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->unique()->constrained('workspaces')->cascadeOnDelete();
            $t->string('provider', 16);
            $t->text('credentials');
            $t->boolean('live')->default(false);
            $t->string('account_label', 120)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamp('last_event_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::table('cal_event_types', function (Blueprint $t) {
            $t->unsignedInteger('price_minor')->nullable();
            $t->char('currency', 3)->nullable();
            $t->boolean('refund_on_cancel')->default(true);
        });

        Schema::create('cal_booking_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('booking_id')->constrained('cal_bookings')->cascadeOnDelete();
            $t->foreignId('attendee_id')->nullable()->constrained('cal_booking_attendees')->nullOnDelete();
            $t->uuid('account_id');
            $t->string('provider', 16);
            $t->string('checkout_ref', 120)->nullable()->unique();
            $t->string('checkout_url', 1000)->nullable();
            $t->string('payment_ref', 120)->nullable()->unique();
            $t->unsignedInteger('amount_minor');
            $t->char('currency', 3);
            $t->string('status', 20);
            $t->timestamp('expires_at');
            $t->timestamp('paid_at')->nullable();
            $t->string('refund_ref', 120)->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->string('refund_error', 300)->nullable();
            $t->timestamps();
            $t->index(['status', 'expires_at']);
            $t->index(['workspace_id', 'status', 'paid_at']);
        });

        // Each provider event is handled once.
        Schema::create('cal_payment_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('account_id');
            $t->string('event_id', 120);
            $t->string('type', 80);
            $t->timestamp('created_at');
            $t->unique(['account_id', 'event_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cal_bookings DROP CONSTRAINT IF EXISTS cal_booking_status_check');
            DB::statement("ALTER TABLE cal_bookings ADD CONSTRAINT cal_booking_status_check CHECK (status IN ('awaiting_payment', 'pending', 'confirmed', 'cancelled', 'expired', 'completed', 'no_show'))");
            // A time held for payment blocks the host like any other booking.
            DB::statement('ALTER TABLE cal_bookings DROP CONSTRAINT IF EXISTS cal_no_double_booking');
            DB::statement("ALTER TABLE cal_bookings ADD CONSTRAINT cal_no_double_booking EXCLUDE USING gist (host_id WITH =, tsrange(starts_at, ends_at) WITH &&) WHERE (host_id IS NOT NULL AND status IN ('awaiting_payment', 'pending', 'confirmed'))");
            DB::statement("ALTER TABLE cal_payment_accounts ADD CONSTRAINT cal_payment_account_provider_check CHECK (provider IN ('stripe', 'razorpay'))");
            DB::statement("ALTER TABLE cal_booking_payments ADD CONSTRAINT cal_booking_payment_status_check CHECK (status IN ('open', 'paid', 'expired', 'refunding', 'refunded', 'refund_failed'))");
            DB::statement('ALTER TABLE cal_event_types ADD CONSTRAINT cal_event_type_price_check CHECK ((price_minor IS NULL AND currency IS NULL) OR (price_minor > 0 AND currency IS NOT NULL))');
        }

        if (Schema::hasTable('billing_plans') && Schema::hasTable('billing_plan_features')) {
            foreach (DB::table('billing_plans')->pluck('id') as $plan) {
                DB::table('billing_plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => 'calendar.payments', 'enabled' => false, 'limit_quantity' => null]);
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cal_event_types DROP CONSTRAINT IF EXISTS cal_event_type_price_check');
            DB::statement('ALTER TABLE cal_bookings DROP CONSTRAINT IF EXISTS cal_no_double_booking');
            DB::statement("ALTER TABLE cal_bookings ADD CONSTRAINT cal_no_double_booking EXCLUDE USING gist (host_id WITH =, tsrange(starts_at, ends_at) WITH &&) WHERE (host_id IS NOT NULL AND status IN ('pending', 'confirmed'))");
            DB::statement('ALTER TABLE cal_bookings DROP CONSTRAINT IF EXISTS cal_booking_status_check');
            DB::statement("ALTER TABLE cal_bookings ADD CONSTRAINT cal_booking_status_check CHECK (status IN ('pending', 'confirmed', 'cancelled', 'completed', 'no_show'))");
        }
        Schema::dropIfExists('cal_payment_events');
        Schema::dropIfExists('cal_booking_payments');
        Schema::table('cal_event_types', fn (Blueprint $t) => $t->dropColumn(['price_minor', 'currency', 'refund_on_cancel']));
        Schema::dropIfExists('cal_payment_accounts');
        if (Schema::hasTable('billing_plan_features')) {
            DB::table('billing_plan_features')->where('feature_key', 'calendar.payments')->delete();
        }
    }
};
