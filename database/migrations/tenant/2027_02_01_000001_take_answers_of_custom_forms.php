<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Custom forms (design/notes/LEADS.md): a fourth kind of message, and `fields` as json instead of
 * jsonb, because jsonb sorts its keys and the owner should read the answers in the form's order.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('alter table site_leads drop constraint if exists site_leads_kind_check, drop constraint if exists site_leads_fields_check');
        DB::statement("alter table site_leads alter column fields drop default, alter column fields type json using fields::json, alter column fields set default '{}'::json");
        DB::statement("alter table site_leads add constraint site_leads_kind_check check (kind in ('contact', 'signup', 'enquiry', 'form')), add constraint site_leads_fields_check check (json_typeof(fields) = 'object')");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('alter table site_leads drop constraint if exists site_leads_kind_check, drop constraint if exists site_leads_fields_check');
        DB::statement("update site_leads set kind = 'contact' where kind = 'form'");
        DB::statement("alter table site_leads alter column fields drop default, alter column fields type jsonb using fields::jsonb, alter column fields set default '{}'::jsonb");
        DB::statement("alter table site_leads add constraint site_leads_kind_check check (kind in ('contact', 'signup', 'enquiry')), add constraint site_leads_fields_check check (jsonb_typeof(fields) = 'object')");
    }
};
