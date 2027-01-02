<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who had their free trial (once for a person), and every reminder that was sent (once for each occasion). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_trials', function (Blueprint $t) {
            $t->id();
            // Without a foreign key: who deletes their account and comes back does not get a second trial.
            $t->unsignedBigInteger('user_id')->unique();
            $t->char('email_hash', 64)->unique();
            $t->uuid('workspace_id');
            $t->uuid('plan_id');
            $t->uuid('subscription_id')->index();
            $t->timestamp('ends_at')->index();
            $t->timestamps();
        });
        Schema::create('platform_mails', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('email');
            $t->string('rule', 40);
            $t->string('mark', 120);
            $t->string('subject');
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('created_at')->index();
            $t->unique(['user_id', 'rule', 'mark']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_mails');
        Schema::dropIfExists('billing_trials');
    }
};
