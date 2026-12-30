<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cal_booking_pages', function (Blueprint $t) {
            $t->string('accent', 7)->nullable();
            $t->string('logo_path')->nullable();
        });
        // A type people have booked cannot be deleted without losing its meetings; it is put away instead.
        Schema::table('cal_event_types', fn (Blueprint $t) => $t->timestamp('archived_at')->nullable());
        Schema::table('cal_contacts', fn (Blueprint $t) => $t->text('notes')->nullable());
        // "All meetings of this person" on the contacts screen.
        Schema::table('cal_booking_attendees', fn (Blueprint $t) => $t->index(['contact_id', 'booking_id']));
    }

    public function down(): void
    {
        Schema::table('cal_booking_attendees', fn (Blueprint $t) => $t->dropIndex(['contact_id', 'booking_id']));
        Schema::table('cal_contacts', fn (Blueprint $t) => $t->dropColumn('notes'));
        Schema::table('cal_event_types', fn (Blueprint $t) => $t->dropColumn('archived_at'));
        Schema::table('cal_booking_pages', fn (Blueprint $t) => $t->dropColumn(['accent', 'logo_path']));
    }
};
