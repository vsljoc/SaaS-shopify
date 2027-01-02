<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SitePosts;
use App\Support\ImageProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Writing the blog of a site. */
final class SitePostController extends Controller
{
    public function __construct(private readonly SitePosts $posts) {}

    public function index(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        $search = mb_substr(trim($request->string('q')->toString()), 0, 100);
        $state = in_array($request->query('state'), ['live', 'waiting', 'draft'], true) ? $request->query('state') : '';

        return view('sites.posts', ['site' => $site, 'search' => $search, 'state' => $state, 'posts' => $this->posts->list($request->user(), $site, $search, $state)]);
    }

    public function create(Request $request, string $tenantId): View
    {
        $site = Tenant::query()->findOrFail($tenantId);
        Gate::authorize('manage', $site);

        return view('sites.post-form', ['site' => $site, 'post' => null, 'writer' => $request->user()->name]);
    }

    public function edit(Request $request, string $tenantId, int $post): View
    {
        $site = Tenant::query()->findOrFail($tenantId);

        return view('sites.post-form', ['site' => $site, 'post' => $this->posts->find($request->user(), $site, $post), 'writer' => '']);
    }

    public function store(Request $request, string $tenantId, ImageProcessor $images): RedirectResponse
    {
        return $this->save($request, $tenantId, null, $images);
    }

    public function update(Request $request, string $tenantId, int $post, ImageProcessor $images): RedirectResponse
    {
        return $this->save($request, $tenantId, $post, $images);
    }

    public function destroy(Request $request, string $tenantId, int $post): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $title = $this->posts->delete($request->user(), $site, $post);

        return redirect()->route('sites.posts', $site->id)->with('status', $title.' is deleted.');
    }

    private function save(Request $request, string $tenantId, ?int $id, ImageProcessor $images): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        Gate::authorize('manage', $site);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'summary' => ['nullable', 'string', 'max:360'], 'body' => ['required', 'string', 'max:60000'], 'author' => ['nullable', 'string', 'max:120'],
            'status' => ['required', 'in:draft,published'], 'when' => ['nullable', 'date_format:Y-m-d\TH:i'], 'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], ['title.required' => 'Give the post a title.', 'body.required' => 'Write the post.', 'when.*' => 'Choose a day and a time.', 'image.*' => 'Choose a JPG, PNG or WebP picture of up to 5 MB.']);
        if ($request->hasFile('image')) {
            $data['image_path'] = $images->store($request->file('image'), 'sites/'.$site->id.'/posts', 2000, 1400);
        }
        $post = $this->posts->save($request->user(), $site, $id, $data);
        $said = ['draft' => 'Saved as a draft.', 'waiting' => 'Saved. It comes out on '.$post->published_at?->clone()->local()->format('j M Y, H:i').'.', 'live' => 'Saved. Everybody can read it now.'][$post->state()];

        return redirect()->route('sites.posts.edit', [$site->id, $post->id])->with('status', $said);
    }
}
