<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_deployments', function (Blueprint $t) {
            // Where "Book a time" goes: a booking page, or one meeting type on it.
            $t->unsignedBigInteger('booking_page_id')->nullable();
            $t->unsignedBigInteger('booking_event_type_id')->nullable();
        });

        Schema::table('ai_chat_messages', function (Blueprint $t) {
            // A button under the message, such as "booking".
            $t->string('action', 20)->nullable();
        });

        // Carries a visitor's name and email from the chat to the booking form. Short-lived and used once;
        // only the random id travels in the link, never the details.
        Schema::create('ai_chat_handoffs', function (Blueprint $t) {
            $t->char('token_hash', 64)->primary();
            $t->uuid('chat_id')->index();
            $t->unsignedBigInteger('booking_page_id');
            $t->unsignedBigInteger('event_type_id')->nullable();
            $t->string('name', 120)->nullable();
            $t->string('email', 190)->nullable();
            $t->timestamp('expires_at')->index();
            $t->timestamp('used_at')->nullable();
            $t->timestamp('created_at');
        });

        // Who has a chat open in the inbox right now, and whether they are writing.
        Schema::create('ai_chat_viewers', function (Blueprint $t) {
            $t->uuid('chat_id');
            $t->unsignedBigInteger('user_id');
            $t->timestamp('seen_at');
            $t->timestamp('typing_at')->nullable();
            $t->primary(['chat_id', 'user_id']);
            $t->index('seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chat_viewers');
        Schema::dropIfExists('ai_chat_handoffs');
        Schema::table('ai_chat_messages', fn (Blueprint $t) => $t->dropColumn('action'));
        Schema::table('ai_deployments', fn (Blueprint $t) => $t->dropColumn(['booking_page_id', 'booking_event_type_id']));
    }
};
