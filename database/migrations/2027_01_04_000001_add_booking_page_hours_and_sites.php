<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cal_booking_pages', function (Blueprint $t) {
            // The hours this page takes bookings in; empty = the hours of each meeting type or host.
            $t->foreignId('schedule_id')->nullable()->constrained('cal_schedules')->nullOnDelete();
        });

        // Which booking pages a site shows. A site has its own workspace, so the two sides may differ.
        // Always read through the sites table, so a row of a removed site is never used.
        Schema::create('cal_booking_page_sites', function (Blueprint $t) {
            $t->string('tenant_id');
            $t->foreignId('booking_page_id')->constrained('cal_booking_pages')->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
            // The floating "Book a time" button: at most one page per site has it.
            $t->boolean('show_button')->default(false);
            $t->string('button_label', 40);
            $t->string('button_side', 5)->default('left');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->primary(['tenant_id', 'booking_page_id']);
            $t->index('booking_page_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_booking_page_sites');
        Schema::table('cal_booking_pages', fn (Blueprint $t) => $t->dropConstrainedForeignId('schedule_id'));
    }
};
