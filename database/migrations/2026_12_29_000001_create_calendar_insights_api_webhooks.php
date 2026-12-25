<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per visitor per day per page or meeting type. The visitor is a daily hash, never an address.
        Schema::create('cal_page_views', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('booking_page_id')->nullable()->constrained('cal_booking_pages')->cascadeOnDelete();
            $t->foreignId('event_type_id')->nullable()->constrained('cal_event_types')->cascadeOnDelete();
            $t->string('target', 40);
            $t->date('day');
            $t->string('visitor', 64);
            $t->timestamp('created_at');
            $t->unique(['target', 'day', 'visitor']);
            $t->index(['workspace_id', 'day']);
        });

        Schema::create('cal_webhook_endpoints', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->string('url', 500);
            $t->text('secret');
            $t->json('events');
            $t->boolean('active')->default(true);
            $t->timestamp('disabled_at')->nullable();
            $t->string('disabled_reason', 300)->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'active']);
        });

        // Written in the same transaction as the booking change; a worker sends it.
        Schema::create('cal_outgoing_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('uid')->unique();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->foreignId('endpoint_id')->constrained('cal_webhook_endpoints')->cascadeOnDelete();
            $t->string('event', 40);
            $t->longText('payload');
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('gave_up_at')->nullable();
            $t->unsignedSmallInteger('last_status')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->timestamp('created_at');
            $t->index(['next_attempt_at']);
            $t->index(['endpoint_id', 'id']);
        });

        Schema::create('cal_api_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $t->unsignedBigInteger('created_by');
            $t->string('name', 80);
            $t->string('prefix', 16)->unique();
            $t->string('key_hash', 64);
            $t->json('scopes');
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'revoked_at']);
        });

        // New plan feature, off for existing plans until an admin turns it on.
        if (Schema::hasTable('billing_plans') && Schema::hasTable('billing_plan_features')) {
            foreach (DB::table('billing_plans')->pluck('id') as $plan) {
                DB::table('billing_plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => 'calendar.api', 'enabled' => false, 'limit_quantity' => null]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_api_keys');
        Schema::dropIfExists('cal_outgoing_events');
        Schema::dropIfExists('cal_webhook_endpoints');
        Schema::dropIfExists('cal_page_views');
        if (Schema::hasTable('billing_plan_features')) {
            DB::table('billing_plan_features')->where('feature_key', 'calendar.api')->delete();
        }
    }
};
