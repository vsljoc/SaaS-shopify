<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_deployments', function (Blueprint $t) {
            // After this many AI replies a chat goes to the team.
            $t->unsignedSmallInteger('chat_ai_replies')->default(30);
            // AI replies one visitor can get in an hour, across all their chats.
            $t->unsignedSmallInteger('visitor_hourly_replies')->default(20);
            // The month ("2027-01") the owner was warned about 80% and about the budget running out.
            $t->string('budget_warned_for', 7)->nullable();
            $t->string('budget_out_for', 7)->nullable();
        });

        Schema::table('ai_chats', function (Blueprint $t) {
            // A keyed hash of the visitor's address, rotating daily. Never the address itself.
            $t->char('visitor_hash', 64)->nullable();
            $t->index(['deployment_id', 'visitor_hash']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_chats', function (Blueprint $t) {
            $t->dropIndex(['deployment_id', 'visitor_hash']);
            $t->dropColumn('visitor_hash');
        });
        Schema::table('ai_deployments', fn (Blueprint $t) => $t->dropColumn(['chat_ai_replies', 'visitor_hourly_replies', 'budget_warned_for', 'budget_out_for']));
    }
};
