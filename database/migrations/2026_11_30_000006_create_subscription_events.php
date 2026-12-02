<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('subscription_id')->constrained('billing_subscriptions')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_key', 40);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->text('reason');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_subscription_events');
    }
};
