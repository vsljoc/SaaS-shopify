<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A domain proved once for an account, and its addresses, each of which opens a site or a booking page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_domains', function (Blueprint $t): void {
            $t->id();
            $t->uuid('workspace_id');
            $t->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $t->string('domain', 253)->index();
            $t->string('token', 64);
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'domain']);
        });
        Schema::table('site_domains', function (Blueprint $t): void {
            // An address opens a site or a booking page, never both.
            $t->string('tenant_id')->nullable()->change();
            $t->foreignId('booking_page_id')->nullable()->index()->constrained('cal_booking_pages')->cascadeOnDelete();
            // Empty: an address that was proved by itself, before a whole domain could be.
            $t->foreignId('workspace_domain_id')->nullable()->index()->constrained('workspace_domains')->nullOnDelete();
        });
        // Many may type a name in; only one can have proved it.
        DB::statement('create unique index workspace_domains_proved on workspace_domains (domain) where verified_at is not null');
        DB::statement('create unique index site_domains_proved on site_domains (domain) where verified_at is not null');
        // The address of its own a booking page is known by; its first address keeps working.
        Schema::table('cal_booking_pages', fn (Blueprint $t) => $t->string('main_domain')->nullable());
    }

    public function down(): void
    {
        DB::table('site_domains')->whereNull('tenant_id')->delete();
        DB::statement('drop index if exists site_domains_proved');
        Schema::table('cal_booking_pages', fn (Blueprint $t) => $t->dropColumn('main_domain'));
        Schema::table('site_domains', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('booking_page_id');
            $t->dropConstrainedForeignId('workspace_domain_id');
            $t->string('tenant_id')->nullable(false)->change();
        });
        Schema::dropIfExists('workspace_domains');
    }
};
