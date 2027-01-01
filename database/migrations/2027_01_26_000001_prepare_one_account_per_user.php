<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What App\Services\AccountMerge needs to bring the old workspaces of a person together, and to take it back. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('workspaces', 'merged_into')) {
            Schema::table('workspaces', fn (Blueprint $t) => $t->uuid('merged_into')->nullable()->index());
        }
        Schema::create('account_merges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->uuid('from_workspace');
            $t->uuid('into_workspace');
            $t->json('notes')->nullable();
            $t->timestamp('undone_at')->nullable();
            $t->timestamps();
        });
        // Every value that was changed, in order. Undoing goes through them backwards.
        Schema::create('account_merge_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merge_id')->constrained('account_merges')->cascadeOnDelete();
            $t->string('table_name', 64);
            $t->string('key_column', 64);
            $t->string('row_key', 64);
            $t->string('column_name', 64);
            $t->text('old_value')->nullable();
            $t->text('new_value')->nullable();
        });
        // Booking addresses that changed their last part: the old one still leads to the same meeting type.
        Schema::create('cal_old_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_page_id')->constrained('cal_booking_pages')->cascadeOnDelete();
            $t->string('slug', 120);
            $t->foreignId('event_type_id')->constrained('cal_event_types')->cascadeOnDelete();
            $t->unique(['booking_page_id', 'slug']);
        });
        // A meeting type keeps paying into the account it always paid into, when a person has more than one.
        Schema::table('cal_event_types', fn (Blueprint $t) => $t->uuid('payment_account_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('cal_event_types', fn (Blueprint $t) => $t->dropColumn('payment_account_id'));
        Schema::dropIfExists('cal_old_links');
        Schema::dropIfExists('account_merge_rows');
        Schema::dropIfExists('account_merges');
        Schema::table('workspaces', fn (Blueprint $t) => $t->dropColumn('merged_into'));
    }
};
