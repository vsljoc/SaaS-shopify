<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** For every kind of site: its blog, old addresses that lead somewhere new, and how many people came. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_posts', function (Blueprint $t): void {
            $t->id();
            $t->string('slug', 100)->unique();
            $t->string('title', 160);
            $t->string('summary', 360)->default('');
            $t->text('body');
            $t->string('author', 120)->default('');
            $t->string('image_path')->nullable();
            $t->string('status', 20)->default('draft');
            // A moment that has not come yet: the post shows itself then.
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'published_at']);
        });
        Schema::create('site_redirects', function (Blueprint $t): void {
            $t->id();
            $t->string('from_path', 300)->unique();
            $t->string('to_url', 500);
            $t->unsignedInteger('used')->default(0);
            $t->timestamps();
        });
        // Sums by day. Nothing about a single visitor is stored.
        Schema::create('site_visits', function (Blueprint $t): void {
            $t->date('day');
            $t->string('kind', 10);
            $t->string('name', 200)->default('');
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('visitors')->default(0);
            $t->primary(['day', 'kind', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
        Schema::dropIfExists('site_redirects');
        Schema::dropIfExists('site_posts');
    }
};
