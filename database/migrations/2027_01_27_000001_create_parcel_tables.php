<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sellers' own courier accounts, the parcels booked with them, what happened to each, and the fee per order (design/notes/SHIPPING_PLAN.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ship_accounts', function (Blueprint $t): void {
            $t->id();
            $t->string('tenant_id');
            $t->string('courier', 20);
            $t->string('name', 80);
            $t->text('credentials');
            $t->text('access_token')->nullable();
            $t->timestamp('token_expires_at')->nullable();
            $t->json('settings')->nullable();
            $t->string('status', 12)->default('active');
            $t->string('last_error', 300)->nullable();
            $t->string('hook_key', 48)->unique();
            $t->timestamp('checked_at')->nullable();
            $t->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $t->index(['tenant_id', 'removed_at']);
        });

        Schema::create('ship_parcels', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uid')->unique();
            $t->string('tenant_id');
            $t->foreignId('account_id')->constrained('ship_accounts')->cascadeOnDelete();
            $t->string('courier', 20);
            $t->unsignedBigInteger('order_id');
            $t->string('order_number', 60);
            $t->timestamp('order_placed_at');
            // True while this is the parcel of its order, null once it failed or was cancelled: an order has one at a time.
            $t->boolean('live')->nullable()->default(true);
            $t->string('reference', 40);
            $t->string('state', 20)->default('queued');
            $t->string('courier_status', 120)->nullable();
            $t->string('awb', 60)->nullable();
            $t->text('refs')->nullable();
            $t->string('carrier', 80)->nullable();
            $t->string('option', 60)->nullable();
            $t->string('tracking_url', 500)->nullable();
            $t->string('label_url', 1000)->nullable();
            $t->bigInteger('value_minor');
            $t->bigInteger('cod_minor')->default(0);
            $t->unsignedInteger('grams');
            $t->unsignedSmallInteger('length_cm');
            $t->unsignedSmallInteger('width_cm');
            $t->unsignedSmallInteger('height_cm');
            $t->string('city', 120)->nullable();
            $t->string('pincode', 6);
            // Who pays the platform's fee, how much, and whether it was given back.
            $t->foreignId('payer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->bigInteger('fee_minor')->default(0);
            $t->string('fee_state', 10)->default('none');
            $t->string('last_error', 300)->nullable();
            $t->unsignedSmallInteger('tries')->default(0);
            $t->timestamp('busy_until')->nullable();
            $t->timestamp('next_at')->nullable();
            $t->timestamp('asked_at')->nullable();
            $t->unsignedSmallInteger('failures')->default(0);
            $t->date('expected_on')->nullable();
            $t->timestamp('booked_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $t->unique(['tenant_id', 'order_id', 'live']);
            $t->unique(['tenant_id', 'reference']);
            $t->index(['tenant_id', 'state']);
            $t->index(['account_id', 'awb']);
            $t->index(['state', 'next_at']);
            $t->index('created_at');
        });

        Schema::create('ship_events', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('parcel_id')->constrained('ship_parcels')->cascadeOnDelete();
            // When the order was placed: shown for 60 days from then, deleted after 90 (App\Services\Shipping\ParcelLog).
            $t->timestamp('order_placed_at');
            $t->timestamp('at');
            $t->string('kind', 10);
            $t->string('level', 6)->default('info');
            $t->string('title', 160);
            $t->string('detail', 400)->nullable();
            $t->string('place', 160)->nullable();
            $t->string('who', 120)->nullable();
            // Names one scan of the courier, so asking again adds nothing twice.
            $t->string('mark', 40)->nullable();
            $t->unique(['parcel_id', 'mark']);
            $t->index(['parcel_id', 'at']);
            $t->index('order_placed_at');
        });

        Schema::create('ship_terms', function (Blueprint $t): void {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->bigInteger('prepaid_minor')->nullable();
            $t->bigInteger('cod_minor')->nullable();
            $t->bigInteger('credit_minor')->default(0);
            $t->boolean('blocked')->default(false);
            $t->string('note', 300)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ship_terms');
        Schema::dropIfExists('ship_events');
        Schema::dropIfExists('ship_parcels');
        Schema::dropIfExists('ship_accounts');
    }
};
