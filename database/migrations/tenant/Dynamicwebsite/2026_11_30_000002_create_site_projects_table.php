<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_projects', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('title', 160);
            $table->string('summary', 360);
            $table->text('body');
            $table->string('status', 16)->default('draft');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("alter table site_projects add constraint site_project_status_check check (status in ('draft','published'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_projects');
    }
};
