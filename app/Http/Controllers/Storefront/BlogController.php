<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\SitePost;
use App\Services\StorefrontContext;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

/** The blog visitors read. */
final class BlogController extends Controller
{
    public function __construct(private readonly StorefrontContext $storefront) {}

    public function index(): Response
    {
        $this->open();
        $posts = SitePost::query()->live()->orderByDesc('published_at')->orderByDesc('id')->paginate(12);
        abort_if($posts->isEmpty(), 404);

        return response()->view('sites.blog', $this->storefront->branding() + ['posts' => $posts]);
    }

    public function show(string $slug): Response
    {
        $this->open();
        $post = SitePost::query()->live()->where('slug', $slug)->firstOrFail();

        return response()->view('sites.blog-post', $this->storefront->branding() + ['post' => $post,
            'more' => SitePost::query()->live()->whereKeyNot($post->id)->orderByDesc('published_at')->limit(3)->get()]);
    }

    private function open(): void
    {
        abort_unless($this->storefront->isPublished() && Schema::connection('tenant')->hasTable('site_posts'), 404);
    }
}
