<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_email_settings', function (Blueprint $table): void {
            $table->string('tenant_id')->primary();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->string('mailer', 16)->default('platform');
            $table->string('from_name', 120)->nullable();
            $table->string('from_address', 255)->nullable();
            $table->string('smtp_host', 255)->nullable();
            $table->unsignedSmallInteger('smtp_port')->nullable();
            $table->string('smtp_scheme', 8)->nullable();
            $table->string('smtp_username', 255)->nullable();
            $table->text('encrypted_smtp_password')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_email_settings');
    }
};
