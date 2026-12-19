<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 110)->unique();
            $table->string('city', 100);
            $table->string('address', 250)->default('');
            $table->text('description')->default('');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('hotel_room_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_location_id')->constrained('hotel_locations')->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('description')->default('');
            $table->unsignedSmallInteger('capacity');
            $table->unsignedSmallInteger('units');
            $table->unsignedInteger('nightly_rate_minor');
            $table->jsonb('amenities')->default('[]');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['hotel_location_id', 'active']);
        });
        Schema::create('hotel_inventory_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_room_type_id')->constrained('hotel_room_types')->cascadeOnDelete();
            $table->date('stay_date');
            $table->unsignedSmallInteger('available_units');
            $table->unsignedInteger('nightly_rate_minor')->nullable();
            $table->unique(['hotel_room_type_id', 'stay_date']);
        });
        Schema::create('hotel_bookings', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->foreignId('hotel_room_type_id')->constrained('hotel_room_types')->restrictOnDelete();
            $table->date('check_in');
            $table->date('check_out');
            $table->unsignedSmallInteger('guests');
            $table->string('guest_name', 120);
            $table->string('guest_email', 255);
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('total_minor')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('decision_notified_at')->nullable();
            $table->timestamps();
            $table->index(['hotel_room_type_id', 'status', 'check_in', 'check_out'], 'hotel_booking_availability');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_bookings');
        Schema::dropIfExists('hotel_inventory_days');
        Schema::dropIfExists('hotel_room_types');
        Schema::dropIfExists('hotel_locations');
    }
};
