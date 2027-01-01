<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('two_step_secret')->nullable();
            $t->text('two_step_codes')->nullable();
            $t->timestamp('two_step_on_at')->nullable();
            // The last time slot a code was used in, so nobody can use the same code twice.
            $t->unsignedBigInteger('two_step_slot')->nullable();
        });
        // Who did what. Names are copied, and nothing points at a site or a person: a line outlives both.
        Schema::create('audit_log', function (Blueprint $t) {
            $t->id();
            $t->timestamp('at')->index();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->string('who', 255)->nullable();
            $t->string('tenant_id')->nullable();
            $t->string('site', 255)->nullable();
            $t->string('action', 100);
            $t->string('summary', 500);
            $t->string('ip', 45)->nullable();
            $t->index(['tenant_id', 'at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['two_step_secret', 'two_step_codes', 'two_step_on_at', 'two_step_slot']));
    }
};
