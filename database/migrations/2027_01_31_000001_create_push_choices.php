<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What somebody does not want to be notified about, and what of their Home list they were already told. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_choices', function (Blueprint $t): void {
            $t->unsignedBigInteger('user_id')->primary();
            $t->text('off');
            $t->text('seen')->nullable();
            $t->timestamp('seen_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_choices');
    }
};
