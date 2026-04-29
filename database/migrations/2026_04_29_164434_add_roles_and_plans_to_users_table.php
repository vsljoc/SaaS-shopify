<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    // database/migrations/xxxx_add_roles_and_plans_to_users_table.php
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Roles: super_admin, admin, guest
            $table->string('role')->default('guest')->after('email');
            // Plans for admins (e.g., basic, pro, ecom)
            $table->string('plan')->nullable()->after('role');
            // Addons stored as JSON for flexibility
            $table->json('addons')->nullable()->after('plan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            //
        });
    }
};
