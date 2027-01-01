<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The chatbot visitors of this booking page can ask. Empty = none, or the one of the site they came from.
        Schema::table('cal_booking_pages', fn (Blueprint $t) => $t->foreignUuid('chat_deployment_id')->nullable()->constrained('ai_deployments')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('cal_booking_pages', fn (Blueprint $t) => $t->dropConstrainedForeignId('chat_deployment_id'));
    }
};
