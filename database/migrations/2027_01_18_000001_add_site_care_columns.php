<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sites: their time zone, and who suspended them when and why. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t): void {
            $t->string('timezone', 64)->nullable();
            $t->timestamp('suspended_at')->nullable();
            $t->string('suspended_reason', 300)->nullable();
            // Deleted by its owner: offline at once, gone for good after SiteLifecycle::KEEP_DAYS.
            $t->timestamp('closed_at')->nullable();
            // Publish the saved changes at this moment, for this person.
            $t->timestamp('publish_at')->nullable()->index();
            $t->unsignedBigInteger('publish_by')->nullable();
            // The address of their own the site is known by; its first address keeps working.
            $t->string('main_domain')->nullable();
        });
        Schema::table('users', function (Blueprint $t): void {
            $t->timestamp('suspended_at')->nullable();
            $t->string('suspended_reason', 300)->nullable();
        });
        // A name somebody wants for a site. It moves to `domains`, where sites are found by, only once they proved it is theirs.
        Schema::create('site_domains', function (Blueprint $t): void {
            $t->id();
            $t->string('tenant_id')->index();
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $t->string('domain', 253)->index();
            $t->string('token', 64);
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('points_at')->nullable();
            $t->timestamp('secure_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'domain']);
        });
        Schema::create('site_handovers', function (Blueprint $t): void {
            $t->id();
            $t->string('tenant_id')->index();
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('from_user_id');
            $t->string('email');
            $t->boolean('stays');
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_handovers');
        Schema::dropIfExists('site_domains');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['suspended_at', 'suspended_reason']));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['timezone', 'suspended_at', 'suspended_reason', 'closed_at', 'publish_at', 'publish_by', 'main_domain']));
    }
};
