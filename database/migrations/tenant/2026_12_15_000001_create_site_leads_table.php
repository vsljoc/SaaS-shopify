<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messages visitors send through a site's forms (Contact, Sign-up, Stay enquiry): see
 * design/notes/LEADS.md. Both kinds of site have it. `fields` holds what a form adds to the
 * usual name, email, phone and message (a stay enquiry's place, dates and guests). `ip_hash`
 * is a keyed hash for rate limits and spam checks; the visitor's IP itself is never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_leads', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);
            $table->unsignedBigInteger('page_id')->nullable();
            $table->string('section_id', 40);
            $table->string('form_title', 120)->default('');
            $table->string('name', 120)->default('');
            $table->string('email', 254)->default('');
            $table->string('phone', 40)->default('');
            $table->text('message')->nullable();
            $table->jsonb('fields')->default('{}');
            $table->string('source_url', 500)->default('');
            $table->string('status', 10)->default('new');
            $table->string('ip_hash', 64)->default('');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['kind', 'created_at']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("alter table site_leads add constraint site_leads_kind_check check (kind in ('contact', 'signup', 'enquiry'))");
            DB::statement("alter table site_leads add constraint site_leads_status_check check (status in ('new', 'read', 'archived'))");
            DB::statement("alter table site_leads add constraint site_leads_fields_check check (jsonb_typeof(fields) = 'object')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_leads');
    }
};
