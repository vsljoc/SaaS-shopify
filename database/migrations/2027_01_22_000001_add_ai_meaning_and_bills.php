<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Search by meaning, and what the AI providers say they counted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_passages', function (Blueprint $t): void {
            $t->id();
            $t->foreignUuid('version_id')->constrained('ai_knowledge_versions')->cascadeOnDelete();
            $t->string('model', 100);
            $t->unsignedInteger('part');
            $t->text('body');
            // The numbers as text: packed 32-bit floats, base64.
            $t->text('vector');
            $t->unique(['version_id', 'model', 'part']);
        });
        Schema::create('ai_embedding_use', function (Blueprint $t): void {
            $t->date('day');
            $t->string('model', 100);
            $t->unsignedInteger('requests')->default(0);
            $t->unsignedBigInteger('tokens')->default(0);
            $t->primary(['day', 'model']);
        });
        Schema::create('ai_bills', function (Blueprint $t): void {
            $t->id();
            $t->string('month', 7);
            $t->string('provider', 20);
            $t->string('model', 100);
            $t->unsignedBigInteger('input_tokens');
            $t->unsignedBigInteger('output_tokens');
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
            $t->unique(['month', 'provider', 'model']);
        });
    }

    public function down(): void
    {
        foreach (['ai_bills', 'ai_embedding_use', 'ai_passages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
