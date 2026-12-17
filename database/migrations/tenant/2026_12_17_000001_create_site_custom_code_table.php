<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('site_custom_code', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_key', 40)->unique();
            $table->foreignId('page_id')->nullable()->constrained('site_pages')->cascadeOnDelete();
            foreach (['html', 'css', 'js'] as $kind) {
                $table->text('draft_'.$kind)->default('');
                $table->text('published_'.$kind)->default('');
            }
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_custom_code');
    }
};
