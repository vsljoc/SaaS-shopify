<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** How many minutes people spent in built-in video meetings, by meeting and month (App\Services\Calendar\Video\VideoMinutes). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_video_usage', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            // Deleting a booking must not give its minutes back.
            $t->foreignId('booking_id')->nullable()->constrained('cal_bookings')->nullOnDelete();
            // The first day of the month.
            $t->date('month');
            $t->unsignedInteger('minutes')->default(0);
            $t->timestamp('counted_at');
            $t->unique(['booking_id', 'month']);
            $t->index(['workspace_id', 'month']);
        });

        // Video was only on or off until now, so a number that was saved with it never meant anything. On stays without a limit.
        DB::table('billing_plan_features')->where('feature_key', 'calendar.video')->where('enabled', true)->update(['limit_quantity' => null]);
        DB::table('billing_admin_overrides')->where('feature_key', 'calendar.video')->where('enabled', true)->update(['limit_quantity' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_video_usage');
    }
};
